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

namespace Tobento\App\ImportExport\Test\Feature\Hook;

use DateTimeImmutable;
use Tobento\App\AppInterface;
use Tobento\App\ImportExport\Hook\SaveJobResult;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\App\Testing\TestCase;
use Tobento\Service\Message\Messages;
use Tobento\Service\ReadWrite\Exception\ModifyErrorsException;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\Row\SkipRow;

class SaveJobResultTest extends TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);
        return $app;
    }

    public function testNameMethod()
    {
        $this->bootingApp();

        $this->assertSame('My Hook', new SaveJobResult('My Hook', 'successful')->name());
    }

    public function testGroupMethod()
    {
        $this->bootingApp();

        $this->assertSame('Row', new SaveJobResult('foo', 'successful')->group());
        $this->assertSame('Custom', new SaveJobResult(name: 'foo', mode: 'successful', group: 'Custom')->group());
    }
    
    public function testDefaultSelectedMethod()
    {
        $app = $this->bootingApp();
        
        $this->assertFalse(new SaveJobResult('foo', 'successful')->defaultSelected());
        $this->assertFalse(new SaveJobResult(name: 'foo', mode: 'successful', defaultSelected: false)->defaultSelected());
        $this->assertTrue(new SaveJobResult(name: 'foo', mode: 'successful', defaultSelected: true)->defaultSelected());
    }

    public function testHandleRowSuccessCreatesResultWhenModeSuccessful()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save successful', 'successful')->createHookHandler($job, $app->container());

        $row = new Row(key: 1, attributes: ['id' => 1, 'name' => 'Foo']);

        $hook->handleRowSuccess($row);

        $results = $resultRepo->findAll()->all();
        $this->assertCount(1, $results);
        $this->assertEquals($job->id(), $results[1]->get('job_id'));
        $this->assertSame('successful', $results[1]->get('status'));
        $this->assertEquals(1, $results[1]->get('row_key'));
        $this->assertSame(['id' => 1, 'name' => 'Foo'], $results[1]->get('row'));
    }

    public function testHandleRowSuccessDoesNothingWhenModeNotSuccessful()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save skipped', 'skipped')->createHookHandler($job, $app->container());

        $row = new Row(key: 1, attributes: ['id' => 1]);

        $hook->handleRowSuccess($row);

        $this->assertCount(0, $resultRepo->findAll());
    }

    public function testHandleRowSkipCreatesResultWhenModeSkipped()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save skipped', 'skipped')->createHookHandler($job, $app->container());

        $row = new SkipRow(
            key: 'row-1',
            attributes: ['id' => 1, 'name' => 'Bar'],
            reason: 'Invalid data',
        );

        $hook->handleRowSkip($row);

        $results = $resultRepo->findAll()->all();
        $this->assertCount(1, $results);
        $this->assertEquals($job->id(), $results[1]->get('job_id'));
        $this->assertSame('skipped', $results[1]->get('status'));
        $this->assertEquals('row-1', $results[1]->get('row_key'));
        $this->assertSame(['id' => 1, 'name' => 'Bar'], $results[1]->get('row'));
        $this->assertSame('Invalid data', $results[1]->get('reason'));
    }

    public function testHandleRowSkipDoesNothingWhenModeNotSkipped()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save failed', 'failed')->createHookHandler($job, $app->container());

        $row = new SkipRow(
            key: 'row-1',
            attributes: ['id' => 1],
            reason: 'Some reason',
        );

        $hook->handleRowSkip($row);

        $this->assertCount(0, $resultRepo->findAll());
    }

    public function testHandleRowFailureCreatesResultWhenModeFailed()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save failed', 'failed')->createHookHandler($job, $app->container());

        $row = new Row(key: 42, attributes: ['id' => 42, 'name' => 'Baz']);
        $exception = new \RuntimeException('Something went wrong');

        $hook->handleRowFailure($row, $exception);

        $results = $resultRepo->findAll()->all();
        $this->assertCount(1, $results);
        $this->assertEquals($job->id(), $results[1]->get('job_id'));
        $this->assertSame('failed', $results[1]->get('status'));
        $this->assertEquals('42', $results[1]->get('row_key'));
        $this->assertSame(['id' => 42, 'name' => 'Baz'], $results[1]->get('row'));
        $this->assertSame([], $results[1]->get('errors'));
        $this->assertSame('Something went wrong', $results[1]->get('reason'));
        $this->assertStringContainsString('Exception:', $results[1]->get('result'));
        $this->assertStringContainsString(\RuntimeException::class, $results[1]->get('result'));
    }
    
    public function testHandleRowFailureCreatesResultWhenModeFailedUsingModifyErrorsException()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save failed', 'failed')->createHookHandler($job, $app->container());

        $row = new Row(key: 42, attributes: ['id' => 42, 'name' => 'Baz']);
        $exception = new ModifyErrorsException(
            row: $row,
            errors: new Messages()
                ->add(level: 'error', message: 'Msg 1', key: 'title')
                ->add(level: 'error', message: 'Msg 2', key: 'title'),
        );

        $hook->handleRowFailure($row, $exception);

        $results = $resultRepo->findAll()->all();
        $this->assertCount(1, $results);
        $this->assertEquals($job->id(), $results[1]->get('job_id'));
        $this->assertSame('failed', $results[1]->get('status'));
        $this->assertEquals('42', $results[1]->get('row_key'));
        $this->assertSame(['id' => 42, 'name' => 'Baz'], $results[1]->get('row'));
        $this->assertSame(['title' => ['Msg 1', 'Msg 2']], $results[1]->get('errors'));
        $this->assertStringContainsString('[error] Msg 1 (title)', $results[1]->get('reason'));
        $this->assertStringContainsString('ModifyErrorsException', $results[1]->get('result'));
        $this->assertStringContainsString(ModifyErrorsException::class, $results[1]->get('result'));
    }
    
    public function testHandleRowFailureCreatesResultWhenModeFailedUsingCrudValidationExceptionErrors()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save failed', 'failed')->createHookHandler($job, $app->container());

        $row = new Row(key: 42, attributes: ['id' => 42, 'name' => 'Baz']);
        $exception = new \Exception(
            message: 'Reason',
            previous: new \Tobento\App\Crud\Exception\ValidationException(
                action: new \Tobento\App\Crud\Action\Store(),
                validation: new \Tobento\App\Crud\Validation\ManualValidation(
                    errors: new Messages()
                        ->add(level: 'error', message: 'Msg 1', key: 'title')
                        ->add(level: 'error', message: 'Msg 2', key: 'title'),                
                )
            ),
        );

        $hook->handleRowFailure($row, $exception);

        $results = $resultRepo->findAll()->all();
        $this->assertCount(1, $results);
        $this->assertEquals($job->id(), $results[1]->get('job_id'));
        $this->assertSame('failed', $results[1]->get('status'));
        $this->assertEquals('42', $results[1]->get('row_key'));
        $this->assertSame(['id' => 42, 'name' => 'Baz'], $results[1]->get('row'));
        $this->assertSame(['title' => ['Msg 1', 'Msg 2']], $results[1]->get('errors'));
        $this->assertStringContainsString('Reason', $results[1]->get('reason'));
        $this->assertStringContainsString('Exception', $results[1]->get('result'));
        $this->assertStringContainsString(\Exception::class, $results[1]->get('result'));
    }

    public function testHandleRowFailureDoesNothingWhenModeNotFailed()
    {
        $app = $this->bootingApp();
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $resultRepo = $app->get(JobResultRepositoryInterface::class);

        $job = $jobRepo->create([
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new SaveJobResult('Save successful', 'successful')
            ->createHookHandler($job, $app->container());

        $row = new Row(key: 42, attributes: ['id' => 42]);

        $hook->handleRowFailure($row, new \RuntimeException('fail'));

        $this->assertCount(0, $resultRepo->findAll());
    }
}