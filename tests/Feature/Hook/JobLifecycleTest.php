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
use Tobento\App\ImportExport\Hook\JobLifecycle;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Result;
use Tobento\Service\ReadWrite\Writer\NullWriter;

class JobLifecycleTest extends \Tobento\App\Testing\TestCase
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
        $app = $this->bootingApp();
        
        $this->assertSame('Lifecycle', new JobLifecycle('Lifecycle')->name());
    }
    
    public function testGroupMethod()
    {
        $app = $this->bootingApp();
        
        $this->assertSame('Lifecycle', new JobLifecycle('foo')->group());
        $this->assertSame('bar', new JobLifecycle(name: 'foo', group: 'bar')->group());
    }
    
    public function testDefaultSelectedMethod()
    {
        $app = $this->bootingApp();
        
        $this->assertFalse(new JobLifecycle('foo')->defaultSelected());
    }
    
    public function testProcessStartedUpdatesJob()
    {
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);
        
        $hook = new JobLifecycle('Lifecycle')->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 0,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([['id' => 1], ['id' => 2]]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processStarted($result);

        $updated = $repo->findById($job->id());

        $this->assertSame('processing', $updated->status());
        $this->assertSame(2, $updated->rows()['total']);
    }
    
    public function testPartialProcessUpdatesJob()
    {
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'processing',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'rows' => [
                'total' => 10,
                'processed' => 3,
                'successful' => 2,
                'failed' => 1,
                'skipped' => 0,
            ],
        ]);

        $hook = new JobLifecycle('Lifecycle')->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 1,
            failedRows: 1,
            skippedRows: 0,
            reader: new IterableReader([['id' => 1], ['id' => 2]]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->partialProcess($result);

        $updated = $repo->findById($job->id());
        
        $this->assertSame(10, $updated->rows()['total']);
        $this->assertSame(2, $updated->rows()['processed']);
        $this->assertSame(1, $updated->rows()['successful']);
        $this->assertSame(1, $updated->rows()['failed']);
    }
    
    public function testProcessCompletedUpdatesJob()
    {
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'processing',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'rows' => ['total' => 2],
        ]);

        $hook = new JobLifecycle('Lifecycle')->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 2,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([['id' => 1], ['id' => 2]]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable('-5 seconds'),
        );

        $hook->processCompleted($result);

        $updated = $repo->findById($job->id());

        $this->assertSame('completed', $updated->status());
        $this->assertSame(2, $updated->rows()['total']);
        $this->assertSame(2, $updated->rows()['processed']);
        $this->assertSame(2, $updated->rows()['successful']);
        $this->assertSame(0, $updated->rows()['failed']);
        $this->assertEquals(5, $updated->get('runtime_seconds'));
    }
    
    public function testProcessFailedUpdatesJob()
    {
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'processing',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'rows' => ['total' => 3],
        ]);

        $hook = new JobLifecycle('Lifecycle')->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 1,
            failedRows: 2,
            skippedRows: 0,
            reader: new IterableReader([['id' => 1], ['id' => 2], ['id' => 3]]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processFailed($result, new \Exception('fail'));

        $updated = $repo->findById($job->id());

        $this->assertSame('failed', $updated->status());
        $this->assertSame(3, $updated->rows()['processed']);
        $this->assertSame(1, $updated->rows()['successful']);
        $this->assertSame(2, $updated->rows()['failed']);
    }
}