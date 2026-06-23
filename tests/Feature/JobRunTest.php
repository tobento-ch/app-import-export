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

namespace Tobento\App\ImportExport\Test\Feature;

use Tobento\App\AppInterface;
use Tobento\App\ImportExport\Feature\ImportExport;
use Tobento\App\ImportExport\Queue\TimeBudgetJobHandler;
use Tobento\Service\Queue\JobInterface;

class JobRunTest extends \Tobento\App\Crud\Testing\AbstractCrudTestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;
    use \Tobento\App\Testing\FileStorage\RefreshFileStorages;
    
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);
        return $app;
    }
    
    protected function getCrudController(): string
    {
        return \Tobento\App\ImportExport\Controller\ImportExportCrudController::class;
    }
    
    public function testJobIsQueuedInReadyStatus()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: 'import-export/1/run');
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[{"desc": "lorem"}]');
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()->assertStatus(200);
        
        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 1
                    && $job->getPayload()['timeBudget'] === 20;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);
        
        $job = $this->getCrudRepository()->findById(1);
        $this->assertSame('queued', $job->status());
    }
    
    public function testJobIsQueuedInCompletedStatus()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: 'import-export/1/run');
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'completed',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[{"desc": "lorem"}]');
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()->assertStatus(200);
        
        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 1
                    && $job->getPayload()['timeBudget'] === 20;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);
        
        $job = $this->getCrudRepository()->findById(1);
        $this->assertSame('queued', $job->status());
    }
    
    public function testJobIsQueuedInFailedStatus()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: 'import-export/1/run');
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'failed',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[{"desc": "lorem"}]');
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()->assertStatus(200);
        
        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 1
                    && $job->getPayload()['timeBudget'] === 20;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);
        
        $job = $this->getCrudRepository()->findById(1);
        $this->assertSame('queued', $job->status());
    }
    
    public function testJobFailsWithoutPermission()
    {
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: 'import-export/1/run');
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[{"desc": "lorem"}]');
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.run" permission.');
        
        $fakeQueue->queue(name: 'database')->assertNothingPushed();
    }
    
    public function testJobFailsWhenQueued()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: 'import-export/1/run');
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[{"desc": "lorem"}]');
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('This job is already queued or processing and cannot be run again.');
        
        $fakeQueue->queue(name: 'database')->assertNothingPushed();
    }
    
    public function testJobFailsWhenProcessing()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: 'import-export/1/run');
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'processing',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[{"desc": "lorem"}]');
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('This job is already queued or processing and cannot be run again.');
        
        $fakeQueue->queue(name: 'database')->assertNothingPushed();
    }
    
    public function testJobFailsWhenInvalidStatus()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: 'import-export/1/run');
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[{"desc": "lorem"}]');
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('This job cannot be run in its current status.');
        
        $fakeQueue->queue(name: 'database')->assertNothingPushed();
    }
}