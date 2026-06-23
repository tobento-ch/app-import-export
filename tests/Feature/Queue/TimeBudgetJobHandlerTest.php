<?php

/**
 * TOBENTO
 *
 * @copyright   Tobias Strub, TOBENTO
 * @license     MIT License, see LICENSE file distributed with this source code.
 * @author      Tobias Strub
 * @link        https://www.tobento.ch
 */

declare(strict_types=1);

namespace Tobento\App\ImportExport\Test\Feature\Queue;

use Psr\Container\ContainerInterface;
use Tobento\App\AppInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\HooksInterface;
use Tobento\App\ImportExport\Queue\TimeBudgetJobHandler;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Registry\RegistryReaderInterface;
use Tobento\App\ImportExport\Registry\RegistryInterface;
use Tobento\App\ImportExport\Registry\RegistryWriterInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\Service\Queue\Job;
use Tobento\Service\Queue\Parameter;
use Tobento\Service\Queue\QueuesInterface;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\ReadWrite\Result;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\Writer\NullWriter;
use Tobento\Service\ReadWrite\WriterInterface;

/**
 * Test-only registry providing array.reader + null.writer
 */
class TestArrayRegistry implements RegistryInterface, RegistryReaderInterface, RegistryWriterInterface
{
    public function name(): string
    {
        return 'array.reader';
    }
    
    public function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        return [];
    }
    
    public function createReader(ContainerInterface $container, JobEntityInterface $jobEntity): ReaderInterface
    {
        return new IterableReader(
            array_map(
                fn ($row, $key) => is_array($row)
                    ? new Row($key, $row)
                    : $row,
                $jobEntity->get('meta')['rows_data'] ?? [],
                array_keys($jobEntity->get('meta')['rows_data'] ?? [])
            )
        );
    }
    
    public function createWriter(ContainerInterface $container, JobEntityInterface $jobEntity): WriterInterface
    {
        return new NullWriter();
    }

    public function createModifiers(ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface
    {
        $throw = $jobEntity->get('meta')['throw'] ?? false;
        
        if ($throw) {
            return new Modifiers(
                new \Tobento\Service\ReadWrite\Modifier\CallableModifier(function ($row) {
                    throw new \RuntimeException('modifier failed');
                })
            );
        }
        
        return new Modifiers(
            new \Tobento\Service\ReadWrite\Modifier\CallableModifier(function ($row) {
                usleep(50000); // 50ms per row 
                return $row;
            }),
        );
    }
}

class TimeBudgetJobHandlerTest extends \Tobento\App\Testing\TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;
    
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);
        
        // Register test array reader registry
        $app->on(RegistriesInterface::class, function ($registries) {
            $registries->add(id: 'array.reader', registry: new TestArrayRegistry());
            $registries->add(id: 'array.writer', registry: new TestArrayRegistry());
            return $registries;
        });
        
        return $app;
    }

    private function createQueueJob(int $jobId, float $timeBudget = 1): Job
    {
        $job = new Job(
            name: TimeBudgetJobHandler::class,
            payload: [
                'job_id' => $jobId,
                'timeBudget' => $timeBudget,
            ],
        );

        $job->parameters()->add(new Parameter\Queue('database'));
        $job->parameters()->add(new Parameter\Data(['offset' => 0]));

        return $job;
    }
    
    public function testThrowsWhenJobNotFound()
    {
        $app = $this->bootingApp();

        $handler = new TimeBudgetJobHandler(
            container: $app->container(),
            registries: $app->get(RegistriesInterface::class),
            hooks: $app->get(HooksInterface::class),
            jobRepository: $app->get(JobRepositoryInterface::class),
            queues: $app->get(QueuesInterface::class),
        );

        $job = new Job(
            name: TimeBudgetJobHandler::class,
            payload: [
                'job_id' => 999, // does not exist
                'timeBudget' => 1,
            ],
        );

        $job->parameters()->add(new Parameter\Queue('database'));
        $job->parameters()->add(new Parameter\Data(['offset' => 0]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Import/Export job with the Id "999" not found.');

        $handler->handleJob($job);
    }
    
    public function testThrowsWhenReaderRegistryMissing()
    {
        $app = $this->bootingApp();

        $jobRepo = $app->get(JobRepositoryInterface::class);

        // Create job with a reader_id that does NOT exist
        $jobEntity = $jobRepo->create([
            'reader_id' => 'missing.reader',
            'meta' => [
                'rows_data' => [
                    ['id' => 1],
                ],
            ],
            'writer_id' => 'array.writer',
        ]);

        $job = $this->createQueueJob($jobEntity->id());

        $handler = new TimeBudgetJobHandler(
            container: $app->container(),
            registries: $app->get(RegistriesInterface::class),
            hooks: $app->get(HooksInterface::class),
            jobRepository: $jobRepo,
            queues: $app->get(QueuesInterface::class),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Import/Export reader registry "missing.reader" for the Id "1" not found.');

        try {
            $handler->handleJob($job);
        } finally {
            $updated = $jobRepo->findById($jobEntity->id());
            $this->assertSame('', $updated->status());
        }
    }
    
    public function testThrowsWhenWriterRegistryMissing()
    {
        $app = $this->bootingApp();

        $jobRepo = $app->get(JobRepositoryInterface::class);

        // Create job with a writer_id that does NOT exist
        $jobEntity = $jobRepo->create([
            'reader_id' => 'array.reader',
            'meta' => [
                'rows_data' => [
                    ['id' => 1],
                ],
            ],
            'writer_id' => 'missing.writer',
        ]);

        $job = $this->createQueueJob($jobEntity->id());

        $handler = new TimeBudgetJobHandler(
            container: $app->container(),
            registries: $app->get(RegistriesInterface::class),
            hooks: $app->get(HooksInterface::class),
            jobRepository: $jobRepo,
            queues: $app->get(QueuesInterface::class),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Import/Export writer registry "missing.writer" for the Id "1" not found.');

        try {
            $handler->handleJob($job);
        } finally {
            $updated = $jobRepo->findById($jobEntity->id());
            $this->assertSame('', $updated->status());
        }
    }
    
    public function testMandatoryAndAddedHooksAreExecuted()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $jobResultRepo = $app->get(JobResultRepositoryInterface::class);

        // Create job with rows
        $jobEntity = $jobRepo->create([
            'reader_id' => 'array.reader',
            'meta' => [
                'rows_data' => [
                    ['id' => 1],
                    ['id' => 2],
                ],
            ],
            'writer_id' => 'array.writer',
            'options' => [
                'hooks' => [['save.result.successful']],
            ],
        ]);

        $job = $this->createQueueJob($jobEntity->id());

        $handler = new TimeBudgetJobHandler(
            container: $app->container(),
            registries: $app->get(RegistriesInterface::class),
            hooks: $app->get(HooksInterface::class),
            jobRepository: $jobRepo,
            queues: $app->get(QueuesInterface::class),
        );

        $handler->handleJob($job);

        // Assert JobLifecycle updated job status
        $updated = $jobRepo->findById($jobEntity->id());
        $this->assertSame('completed', $updated->status());

        // Assert SaveJobResult wrote results
        $results = $jobResultRepo->findAll(where: ['job_id' => $jobEntity->id()]);
        
        $this->assertCount(2, $results);
    }
    
    public function testRequeuesWhenReaderNotFinished()
    {
        $app = $this->bootingApp();

        $jobRepo = $app->get(JobRepositoryInterface::class);
        $queues = $app->get(QueuesInterface::class);

        // Create job with 3 rows
        $jobEntity = $jobRepo->create([
            'reader_id' => 'array.reader',
            'meta' => [
                'rows_data' => [
                    ['id' => 1],
                    ['id' => 2],
                    ['id' => 3],
                ],
            ],
            'writer_id' => 'array.writer',
        ]);

        // Tiny time budget only 1 row processed
        $job = $this->createQueueJob($jobEntity->id(), timeBudget: 0.0001);

        $handler = new TimeBudgetJobHandler(
            container: $app->container(),
            registries: $app->get(RegistriesInterface::class),
            hooks: $app->get(HooksInterface::class),
            jobRepository: $jobRepo,
            queues: $queues,
        );

        $handler->handleJob($job);

        $queue = $queues->queue('database');

        // Should contain exactly one requeued job
        $this->assertSame(1, $queue->size());

        // Pop the job to inspect it
        $requeuedJob = $queue->pop();

        $this->assertInstanceOf(Job::class, $requeuedJob);

        // Assert offset was updated
        $offset = $requeuedJob->parameters()->get(Parameter\Data::class)->get('offset');
        $this->assertGreaterThan(0, $offset);
    }
    
    public function testProcessStartedRunsOnlyOnFirstChunk()
    {
        $app = $this->bootingApp();

        $jobRepo = $app->get(JobRepositoryInterface::class);
        $jobResultRepo = $app->get(JobResultRepositoryInterface::class);
        $queues = $app->get(QueuesInterface::class);

        // Create job with 3 rows
        $jobEntity = $jobRepo->create([
            'reader_id' => 'array.reader',
            'meta' => [
                'rows_data' => [
                    ['id' => 1],
                    ['id' => 2],
                    ['id' => 3],
                ],
            ],
            'writer_id' => 'array.writer',
            'options' => [
                'hooks' => [['save.result.successful']],
            ],
        ]);

        // First run: tiny time budget → requeue
        $job = $this->createQueueJob($jobEntity->id(), timeBudget: 0.0001);

        $handler = new TimeBudgetJobHandler(
            container: $app->container(),
            registries: $app->get(RegistriesInterface::class),
            hooks: $app->get(HooksInterface::class),
            jobRepository: $jobRepo,
            queues: $queues,
        );

        $handler->handleJob($job);

        // Pop requeued job
        $queue = $queues->queue('database');
        $requeuedJob = $queue->pop();

        // Second run: offset > 0 → processStarted MUST NOT run again
        $handler->handleJob($requeuedJob);

        // Assert only 3 results exist (not 4)
        $results = $jobResultRepo->findAll(where: ['job_id' => $jobEntity->id()]);
        $this->assertCount(2, $results);
        
        // Third run
        $thirdJob = $queue->pop();
        $handler->handleJob($thirdJob);

        $results = $jobResultRepo->findAll(where: ['job_id' => $jobEntity->id()]);
        $this->assertCount(3, $results);
    }

    public function testProcessFailedHookIsExecutedOnException()
    {
        $app = $this->bootingApp();

        $jobRepo = $app->get(JobRepositoryInterface::class);

        // Create job with valid registry but failing modifier
        $jobEntity = $jobRepo->create([
            'reader_id' => 'array.reader',
            'meta' => [
                'throw' => true,
                'rows_data' => [
                    ['id' => 1],
                ],
            ],
            'writer_id' => 'array.writer',
            'options' => [
                'hooks' => [['save.result.failed']],
            ],
        ]);

        $job = $this->createQueueJob($jobEntity->id());

        $handler = new TimeBudgetJobHandler(
            container: $app->container(),
            registries: $app->get(RegistriesInterface::class),
            hooks: $app->get(HooksInterface::class),
            jobRepository: $jobRepo,
            queues: $app->get(QueuesInterface::class),
        );

        $this->expectException(\RuntimeException::class);

        try {
            $handler->handleJob($job);
        } finally {
            $updated = $jobRepo->findById($jobEntity->id());
            $this->assertSame('failed', $updated->status());
        }
    }
}