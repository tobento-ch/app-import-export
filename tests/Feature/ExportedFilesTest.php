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
use Tobento\App\ImportExport\Feature\ExportedFiles;

class ExportedFilesTest extends \Tobento\App\Crud\Testing\AbstractCrudTestCase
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
        return \Tobento\App\ImportExport\Controller\ExportedFilesCrudController::class;
    }
    
    public function testIndexAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $app = $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-file.json', content: '[]');
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Exported Files')
            ->assertCrudIndexHeaderColumnsExists(columns: ['name', 'size', 'created_at', 'actions'])
            ->assertCrudIndexEntityCount(1);
    }
    
    public function testIndexActionRendersDisplayAndDownloadEntityButtons()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $app = $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-file1.json', content: '[]');
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Display')
            ->assertBodyContains('data-button="display"')
            ->assertBodyContains('/media/s/file/uploads-private/exports/exp-file1.json/')
            ->assertBodyContains('Download')
            ->assertBodyContains('data-button="download"')
            ->assertBodyContains('/media/s/download/uploads-private/exports/exp-file1.json/')
            ->assertBodyContains('exp-file1.json')
            ->assertCrudIndexEntityCount(1);
    }
    
    public function testIndexActionDoesNotRenderDisplayAndDownloadEntityButtonsIfDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false, autoRegisterMediaFeatures: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $app = $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-file2.json', content: '[]');
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyNotContains('Display')
            ->assertBodyNotContains('data-button="display"')
            ->assertBodyNotContains('/media/s/file/uploads-private/exports/exp-file2.json/')
            //->assertBodyNotContains('Download') Download Zip!
            ->assertBodyNotContains('data-button="download"')
            ->assertBodyNotContains('/media/s/download/uploads-private/exports/exp-file2.json/')
            ->assertBodyContains('exp-file2.json')
            ->assertCrudIndexEntityCount(1);
    }
    
    public function testIndexActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.exported-files" permission.');
    }
    
    public function testCreateActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);

        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCreateUri());
        
        $http->response()->assertStatus(404);
    }

    public function testStoreActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);

        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([]);

        $http->response()->assertStatus(404);
    }

    public function testEditActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);

        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));
        
        $http->response()->assertStatus(404);
    }

    public function testUpdateActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([]);
        
        $http->response()->assertStatus(404);
    }
    
    public function testShowActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateShowUri(id: 1));
        
        $http->response()->assertStatus(404);
    }
    
    public function testCopyActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCopyUri(id: 1));
        
        $http->response()->assertStatus(404);
    }
    
    public function testDeleteAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'DELETE', uri: $this->generateDeleteUri(id: 'exp-del-file2.json'));

        $app = $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-del-file1.json', content: '[]');
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-del-file2.json', content: '[]');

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
        $http->request(method: 'DELETE', uri: $this->generateDeleteUri(id: 'file.json'));

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.exported-files" permission.');
    }
    
    public function testBulkDeleteAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'bulk-delete'))->body([
            'ids' => ['exp-bdel-file1.json', 'exp-bdel-file3.json'],
        ]);

        $app = $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-bdel-file1.json', content: '[]');
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-bdel-file2.json', content: '[]');
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-bdel-file3.json', content: '[]');
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(1);

        $this->assertNull($this->getCrudRepository()->findById('exp-bdel-file1.json'));
        $this->assertNotNull($this->getCrudRepository()->findById('exp-bdel-file2.json'));
        $this->assertNull($this->getCrudRepository()->findById('exp-bdel-file3.json'));
    }
    
    public function testBulkDownloadZipAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new ExportedFiles(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'download-zip'))->body([
            'ids' => ['exp-zip-file1.json'],
            'download-zip_name' => 'Foo',
        ]);

        $app = $this->bootingApp();
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-zip-file1.json', content: '[]');
        $fileStorage->storage(name: 'uploads-private')->write(path: 'exports/exp-zip-file2.json', content: '[]');
        
        $response = $http->response()
            ->assertStatus(200)
            ->assertHasHeader('Content-Type', 'application/zip');
    }
}