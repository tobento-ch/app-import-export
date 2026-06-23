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

class ImportExportStatusTest extends \Tobento\App\Crud\Testing\AbstractCrudTestCase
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

    public function testIndexActionUnconfiguredShowsOnlyEditAndDeleteButtons()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory(['status' => 'unconfigured'])->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1)
            ->assertCrudIndexButtonsExists(buttons: ['edit', 'delete'], group: 'entity')
            ->assertCrudIndexButtonsMissing(buttons: ['run'], group: 'entity');
    }
    
    public function testIndexActionReadyShowsEditDeleteAndRunButtons()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory(['status' => 'ready'])->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1)
            ->assertCrudIndexButtonsExists(buttons: ['edit', 'delete', 'run'], group: 'entity');
    }
    
    public function testIndexActionQueuedShowsNoButtons()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory(['status' => 'queued'])->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1)
            ->assertCrudIndexButtonsMissing(buttons: ['edit', 'delete', 'run'], group: 'entity');
    }
    
    public function testIndexActionProcessingShowsNoButtons()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory(['status' => 'processing'])->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1)
            ->assertCrudIndexButtonsMissing(buttons: ['edit', 'delete', 'run'], group: 'entity');
    }
    
    public function testIndexActionCompletedShowsOnlyEditDeleteAndRunButtons()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory(['status' => 'completed'])->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1)
            ->assertCrudIndexButtonsExists(buttons: ['edit', 'delete', 'run'], group: 'entity');
    }
    
    public function testStoreActionSetsUnconfigured()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateCreateUri());
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([
            'name' => 'Foo',
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'writer' => [
                'filename' => 'Filename',
                'file_extension' => 'json',
            ],
            'reader' => [
                'file' => [
                    'src' => $http->getFileFactory()->createFileWithContent(
                        filename: 'file.json',
                        content: '[]',
                        mimeType: 'application/json',
                    )
                ]
            ],
        ]);
        
        $http->followRedirects()->assertStatus(200);
        
        $job = $this->getCrudRepository()->findById(1);
        
        $this->assertSame('unconfigured', $job->status());
    }
    
    public function testEditActionFailsWhenQueued()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));

        $this->getSeedFactory([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'writer' => [
                'filename' => 'Filename',
            ],
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->create();

        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[]');
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You cannot edit or delete resources while they are queued or processing.');
    }
    
    public function testEditActionFailsWhenProcessing()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));

        $this->getSeedFactory([
            'status' => 'processing',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->create();

        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[]');

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You cannot edit or delete resources while they are queued or processing.');
    }

    public function testUpdateActionSetsReady()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'name' => 'Foo New',
            'mapping' => [
                'writers' => ['desc'],
                'readers' => ['desc' => 'desc'],
            ],
            'writer' => [
                'filename' => 'Filename',
                'file_extension' => 'json',
                'language_mode' => 'raw',
                'languages' => ['en'],
            ],
        ]);
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileA.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/fileA.json', content: '[{"desc": "lorem"}]');
        
        $http->followRedirects()->assertStatus(200);
        
        $job = $this->getCrudRepository()->findById(1);
        $this->assertSame('ready', $job->status());
    }
    
    public function testUpdateActionKeepsFinalStatuses()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'name' => 'Foo New',
            'mapping' => [
                'writers' => ['desc'],
                'readers' => ['desc' => 'desc'],
            ],
            'writer' => [
                'filename' => 'Filename',
                'file_extension' => 'json',
                'language_mode' => 'raw',
                'languages' => ['en'],
            ],
        ]);
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'completed',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileM.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/fileM.json', content: '[{"desc": "lorem"}]');
        
        $http->followRedirects()->assertStatus(200);
        
        $job = $this->getCrudRepository()->findById(1);
        $this->assertSame('completed', $job->status());
    }
    
    public function testUpdateActionFailsWhenQueued()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateEditUri(id: 1));
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'name' => 'Foo New',
        ]);
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'writer' => [
                'filename' => 'Filename',
            ],
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileR.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/fileR.json', content: '[]');

        $http->followRedirects()
            ->assertStatus(403)
            ->assertBodyContains('You cannot edit or delete resources while they are queued or processing.');
        
        $this->assertSame('Foo', $this->getCrudRepository()->findById(1)->name());
    }
    
    public function testUpdateActionFailsWhenProcessing()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateEditUri(id: 1));
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'name' => 'Foo New',
        ]);
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'processing',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'writer' => [
                'filename' => 'Filename',
            ],
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileT.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/fileT.json', content: '[]');

        $http->followRedirects()
            ->assertStatus(403)
            ->assertBodyContains('You cannot edit or delete resources while they are queued or processing.');
        
        $this->assertSame('Foo', $this->getCrudRepository()->findById(1)->name());
    }
    
    public function testDeleteActionFailsWhenQueued()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'DELETE', uri: $this->generateDeleteUri(id: 1));

        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'writer' => [
                'filename' => 'Filename',
            ],
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You cannot edit or delete resources while they are queued or processing.');

        $this->assertSame(1, $this->getCrudRepository()->count());
    }
    
    public function testDeleteActionFailsWhenProcessing()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'DELETE', uri: $this->generateDeleteUri(id: 1));

        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'processing',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'writer' => [
                'filename' => 'Filename',
            ],
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You cannot edit or delete resources while they are queued or processing.');

        $this->assertSame(1, $this->getCrudRepository()->count());
    }
}