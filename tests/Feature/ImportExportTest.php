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

class ImportExportTest extends \Tobento\App\Crud\Testing\AbstractCrudTestCase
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
    
    public function testIndexAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory()->times(2)->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains(value: 'Import & Export Jobs', escape: true)
            ->assertCrudIndexHeaderColumnsExists(columns: ['name', 'status', 'actions'])
            ->assertCrudIndexEntityCount(2);
    }
    
    public function testIndexActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export" permission.');
    }
    
    public function testCreateAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCreateUri());
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('New Job')
            ->assertCrudFormFieldExists(field: 'name')
            ->assertCrudFormFieldExists(field: 'reader_id')
            ->assertCrudFormFieldExists(field: 'writer_id');
    }
    
    public function testCreateActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCreateUri());
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.create" permission.');
    }

    public function testStoreAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateCreateUri());
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([
            'name' => 'Foo',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => $http->getFileFactory()->createFileWithContent(
                        filename: 'file.json',
                        content: '[]',
                        mimeType: 'application/json',
                    )
                ]
            ],
            'writer' => [
                'filename' => 'Filename',
                'file_extension' => 'json',
            ],
            'mapping' => [
                'writers' => ['email', 'firstname'],
                'readers' => ['email' => 'email', 'firstname' => 'firstname'],
                'modes' => [
                    'email' => 'raw',
                    'firstname' => 'raw',
                ],
            ],
        ]);
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1);
        
        $fileStorage->storage(name: 'uploads-private')->assertCreated('imports/file.json');
        
        $this->assertSame(1, $this->getCrudRepository()->count());
        
        $job = $this->getCrudRepository()->findById(1);
        
        $this->assertSame('Foo', $job->name());
        $this->assertSame('json.file.reader', $job->readerId());
        $this->assertSame('json.file.storage.writer', $job->writerId());
        $this->assertSame('imports/file.json', $job->get('reader.file.src', ''));
    }
    
    public function testStoreActionFailsIfReaderNotExists()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->previousUri($this->generateCreateUri());
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([
            'name' => 'Foo',
            'reader_id' => 'unknown',
            'writer_id' => 'json.file.storage.writer',
        ]);
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('Registry ID unknown not found.');
    }
    
    public function testStoreActionFailsIfWriterNotExists()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->previousUri($this->generateCreateUri());
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([
            'name' => 'Foo',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'unknown',
        ]);
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('Registry ID unknown not found.');
    }
    
    public function testStoreActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->previousUri($this->generateCreateUri());
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([
            'name' => 'Foo',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.create" permission.');
    }

    public function testEditAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));
        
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
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[]');
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Edit Job')
            ->assertCrudFormFieldExists(field: 'name')
            ->assertCrudFormFieldExists(field: 'status')
            ->assertCrudFormFieldExists(field: 'writer_id')
            ->assertCrudFormFieldExists(field: 'reader_id')
            ->assertCrudFormFieldExists(field: 'mapping')
            ->assertCrudFormFieldExists(field: 'options.hooks.0');
        
        $job = $this->getCrudRepository()->findById(1);
        
        $this->assertSame('Foo', $job->name());
        $this->assertSame('json.file.reader', $job->readerId());
        $this->assertSame('json.file.storage.writer', $job->writerId());
        $this->assertSame('unconfigured', $job->status());
    }
    
    public function testEditActionFailsWithoutPermission()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));
        
        $this->getSeedFactory([
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file-a.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file-a.json', content: '[]');
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.edit" permission.');
    }

    public function testUpdateAction()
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
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()
            ->assertStatus(200);
        
        $job = $this->getCrudRepository()->findById(1);
        $this->assertSame('Foo New', $job->name());
        $this->assertSame(['desc' => 'desc'], $job->columnMap());
    }
    
    public function testUpdateActionFailsWithoutMapping()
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
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileB.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/fileB.json', content: '[]');

        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The Data Mapping is required.');
        
        $this->assertSame('Foo', $this->getCrudRepository()->findById(1)->name());
    }
    
    public function testUpdateActionFailsWithoutPermission()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'name' => 'Foo New',
            'mapping' => [
                'writers' => ['desc'],
                'readers' => ['desc' => 'desc'],
            ],
        ]);
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileC.json'],
            ],
        ])->times(1)->create();
        
        $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/fileC.json', content: '[]');
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.edit" permission.');
    }
    
    public function testShowActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateShowUri(id: 1));
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileC.json'],
            ],
        ])->times(1)->create();
        
        $http->response()->assertStatus(404);
    }
    
    public function testCopyActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCopyUri(id: 1));
        
        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileC.json'],
            ],
        ])->times(1)->create();
        
        $http->response()->assertStatus(404);
    }
    
    public function testDeleteAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'DELETE', uri: $this->generateDeleteUri(id: 1));

        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileD.json'],
            ],
        ])->times(2)->create();

        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());

        $http->followRedirects()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1);

        $this->assertSame(1, $this->getCrudRepository()->count());
    }
    
    public function testDeleteActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'DELETE', uri: $this->generateDeleteUri(id: 1));

        $this->getSeedFactory([
            'name' => 'Foo',
            'status' => 'ready',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
        ])->times(1)->create();

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.delete" permission.');
    }
    
    public function testBulkDeleteAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ImportExport(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'bulk-delete'))->body([
            'ids' => [2, 3],
        ]);

        $this->getSeedFactory()->times(5)->create();
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(3);

        $this->assertNotNull($this->getCrudRepository()->findById(1));
        $this->assertNull($this->getCrudRepository()->findById(2));
        $this->assertNull($this->getCrudRepository()->findById(3));
    }
}