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
use Tobento\App\ImportExport\Feature\JobResults;
use Tobento\App\ImportExport\Queue\TimeBudgetJobHandler;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\Queue\JobInterface;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\Row\SkipRow;
use Tobento\Service\ReadWrite\Writer\NullWriter;

class JobResultsTest extends \Tobento\App\Crud\Testing\AbstractCrudTestCase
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
        return \Tobento\App\ImportExport\Controller\JobResultCrudController::class;
    }
    
    public function testIndexAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory()->times(2)->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Job Results')
            ->assertCrudIndexHeaderColumnsExists(columns: [
                'job_id', 'status', 'reason', 'actions',
            ])
            ->assertCrudIndexEntityCount(2);
    }
    
    public function testIndexActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.results" permission.');
    }
    
    public function testCreateActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCreateUri());
        
        $http->response()->assertStatus(403);
    }
    
    public function testStoreActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateStoreUri())->body([]);

        $http->response()->assertStatus(403);
    }

    public function testEditAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));
        
        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row_key' => '1',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
                // added for casting for Field\Text->defaultValue()
                'number' => 2.33,
                'boolean' => true,
            ],
        ])->times(1)->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Edit Job Result')
            ->assertCrudFormFieldExists(field: 'job_id')
            ->assertCrudFormFieldExists(field: 'status')
            ->assertCrudFormFieldExists(field: 'reason')
            ->assertCrudFormFieldExists(field: 'created_at')
            ->assertCrudFormFieldExists(field: 'result')
            ->assertCrudFormFieldExists(field: 'row.title')
            ->assertCrudFormFieldExists(field: 'row_edited.title')
            ->assertCrudFormFieldExists(field: 'row.desc')
            ->assertCrudFormFieldExists(field: 'row_edited.desc');
    }
    
    public function testEditActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateEditUri(id: 1));
        
        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row_key' => '1',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
        ])->times(1)->create();
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.results" permission.');
    }
    
    public function testUpdateAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'row_edited' => [
                'title' => 'Bar',
                'desc' => 'Baz',
            ],
        ]);
        
        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row_key' => '1',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
        ])->times(1)->create();
        
        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()
            ->assertStatus(200);
        
        $job = $this->getCrudRepository()->findById(1);
        $this->assertSame(['title' => 'Title', 'desc' => 'Desc'], $job->get('row'));
        $this->assertSame(['title' => 'Bar', 'desc' => 'Baz'], $job->get('row_edited'));
    }
    
    public function testUpdateActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(method: 'PATCH', uri: $this->generateUpdateUri(id: 1))->body([
            'row_edited' => [
                'title' => 'Bar',
                'desc' => 'Baz',
            ],
        ]);
        
        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row_key' => '1',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
        ])->times(1)->create();
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.results" permission.');
    }
    
    public function testShowAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateShowUri(id: 1));
        
        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row_key' => '1',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
        ])->times(1)->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Job Result')
            ->assertCrudFormFieldExists(field: 'job_id')
            ->assertCrudFormFieldExists(field: 'status')
            ->assertCrudFormFieldExists(field: 'reason')
            ->assertCrudFormFieldExists(field: 'created_at')
            ->assertCrudFormFieldExists(field: 'result')
            ->assertCrudFormFieldExists(field: 'row');
    }
    
    public function testShowActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateShowUri(id: 1));
        
        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row_key' => '1',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
        ])->times(1)->create();
        
        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.results" permission.');
    }
    
    public function testCopyActionIsDisabled()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateCopyUri(id: 1));
        
        $this->getSeedFactory()->times(1)->create();
        
        $http->response()->assertStatus(404);
    }
    
    public function testDeleteAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'DELETE', uri: $this->generateDeleteUri(id: 1));

        $this->getSeedFactory()->times(2)->create();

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

        $this->getSeedFactory()->times(2)->create();

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.results" permission.');
    }
    
    public function testBulkEditAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'edit-row-data'))->body([
            'ids' => [2, 3],
            'changes' => [
                1 => [
                    'field' => 'row_edited.title',
                    'value' => 'Bar',
                ],
            ],
        ]);

        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
            'row_edited' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
        ])->times(5)->create();

        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());

        $http->followRedirects()
            ->assertStatus(200)
            ->assertCrudIndexEntityCount(5);

        $this->assertNotSame(['title' => 'Bar', 'desc' => 'Desc'], $this->getCrudRepository()->findById(1)->get('row_edited'));
        $this->assertSame(['title' => 'Bar', 'desc' => 'Desc'], $this->getCrudRepository()->findById(2)->get('row_edited'));
        $this->assertSame(['title' => 'Bar', 'desc' => 'Desc'], $this->getCrudRepository()->findById(3)->get('row_edited'));
    }
    
    public function testBulkEditActionFailsWithoutPermission()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'edit-row-data'))->body([
            'ids' => [2, 3],
            'changes' => [
                1 => [
                    'field' => 'row_edited.title',
                    'value' => 'Bar',
                ],
            ],
        ]);

        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
            'row_edited' => [
                'title' => 'Title',
                'desc' => 'Desc',
            ],
        ])->times(5)->create();

        $http->response()
            ->assertStatus(403)
            ->assertBodyContains('You don\'t have a required "import-export.results" permission.');
    }
    
    public function testBulkExportActionMode()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);

        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'export'))->body([
            'ids' => [1, 2, 3, 4, 5],
            'export_options' => [
                'mode' => 'mapped',
            ],
            
            'ids' => ['1', '2', '12'],
            'export_name' => 'Export Name',
            'export_writer_id' => 'json.file.storage.writer',
            'export_writer' => [
                'filename' => 'FileName',
                'file_extension' => 'json',
            ],
            'export_mapping' => [
                'writers' => ['email', 'firstname'],
                'readers' => ['email' => 'email', 'firstname' => 'firstname'],
            ],
            'export_options' => [
                'mode' => 'edited',
            ],
            'export_selection_mode' => 'ids',
        ]);
        
        $app = $this->bootingApp();
        $this->getSeedFactory([
            'job_id' => '1',
            'status' => 'success',
            'reason' => '',
            'row' => ['title' => 'Original', 'desc' => 'Desc'],
            'row_edited' => ['title' => 'Edited', 'desc' => 'Desc'],
        ])->times(5)->create();
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The export job');

        // Assert job stored correct mode
        $job = $app->get(JobRepositoryInterface::class)->findById(1);

        $this->assertSame('edited', $job->get('options.mode'));
    }
    
    public function testBulkExportActionOriginalModifiers()
    {
        $app = $this->bootingApp();
        
        $controller = $app->get($this->getCrudController());
        
        $exportAction = $controller->getConfiguredActions()->get('export');
        
        $modifiers = $exportAction->createModifiers(
            container: $app->container(),
            jobEntity: new JobEntity([
                'options' => ['mode' => 'original'],
            ]),
        );
        
        $modified = $modifiers->modify(
            row: new Row(key: 1, attributes: [
                'row' => ['title' => 'B', 'desc' => 'Y'],
                'row_edited' => ['title' => 'B2', 'desc' => 'Y'],
            ]),
            reader: new IterableReader([]),
            writer: new NullWriter(),
        );
        
        $this->assertSame(['title' => 'B', 'desc' => 'Y'], $modified->all());
    }
    
    public function testBulkExportActionEditedModifiers()
    {
        $app = $this->bootingApp();
        
        $controller = $app->get($this->getCrudController());
        
        $exportAction = $controller->getConfiguredActions()->get('export');
        
        $modifiers = $exportAction->createModifiers(
            container: $app->container(),
            jobEntity: new JobEntity([
                'options' => ['mode' => 'edited'],
            ]),
        );
        
        $modified = $modifiers->modify(
            row: new Row(key: 1, attributes: [
                'row' => ['title' => 'B', 'desc' => 'Y'],
                'row_edited' => ['title' => 'B2', 'desc' => 'Y'],
            ]),
            reader: new IterableReader([]),
            writer: new NullWriter(),
        );
        
        $this->assertSame(['title' => 'B2', 'desc' => 'Y'], $modified->all());
    }
    
    public function testBulkExportActionEditedModifiersSkipRow()
    {
        $app = $this->bootingApp();
        $controller = $app->get($this->getCrudController());
        $exportAction = $controller->getConfiguredActions()->get('export');

        $modifiers = $exportAction->createModifiers(
            container: $app->container(),
            jobEntity: new JobEntity([
                'options' => ['mode' => 'edited'],
            ]),
        );

        // unchanged row, should produce SkipRow
        $row = new Row(key: 1, attributes: [
            'row' => ['title' => 'Same', 'desc' => 'X'],
            'row_edited' => ['title' => 'Same', 'desc' => 'X'],
        ]);

        $modified = $modifiers->modify(
            row: $row,
            reader: new IterableReader([]),
            writer: new NullWriter(),
        );

        $this->assertInstanceOf(SkipRow::class, $modified);
        $this->assertSame(1, $modified->key());
        $this->assertSame(['title' => 'Same', 'desc' => 'X'], $modified->all());
        $this->assertSame('No attributes edited', $modified->reason());
    }
    
    public function testBulkExportActionMappedModifiers()
    {
        $app = $this->bootingApp();
        $controller = $app->get($this->getCrudController());
        $exportAction = $controller->getConfiguredActions()->get('export');

        $modifiers = $exportAction->createModifiers(
            container: $app->container(),
            jobEntity: new JobEntity([
                'options' => ['mode' => 'mapped'],
                'mapping' => [
                    'writers' => ['title', 'desc'],
                    'readers' => ['title' => 'title', 'desc' => 'desc'],
                ]
            ]),
        );

        $modified = $modifiers->modify(
            row: new Row(key: 1, attributes: [
                'title' => 'B',
                'desc' => 'Y',
            ]),
            reader: new IterableReader([]),
            writer: new NullWriter(),
        );

        $this->assertSame(['title' => 'B', 'desc' => 'Y'], $modified->all());
    }
    
    public function testBulkDeleteAction()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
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
    
    public function testReprocessBulkActionModalIsRendered()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());
        
        $this->getSeedFactory()->times(2)->create();
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Reprocess')
            ->assertBodyContains('Rows to Reprocess');
    }
    
    public function testReprocessBulkActionCreatesAndQueuesJobsBySelectionModeIds()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $fileStorage = $this->fakeFileStorage();
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'reprocess'))->body([
            'ids' => [1, 2],
            'reprocess_selection_mode' => 'ids',
        ]);
        
        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);
        
        // seed job for reprocessing as it must exist
        $jobRepository->create([
            'id' => 10,
            'name' => 'Foo',
            'status' => 'completed',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/result-file1.json'],
            ],
            'mapping' => [
                'writers' => ['title'],
                'readers' => ['title' => 'title'],
            ],
        ]);
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/result-file1.json', content: '[]');
        
        // seed job results
        $this->getSeedFactory([
            'job_id' => 10,
            'status' => 'success',
            'reason' => '',
            'row' => ['title' => 'Original', 'desc' => 'Desc'],
            'row_edited' => ['title' => 'Edited', 'desc' => 'Desc'],
        ])->times(3)->create();

        $this->getSeedFactory([
            'job_id' => 15,
            'status' => 'success',
            'reason' => '',
            'row' => ['title' => 'Original', 'desc' => 'Desc'],
            'row_edited' => ['title' => 'Edited', 'desc' => 'Desc'],
        ])->times(2)->create();

        $http->response()
            ->assertStatus(302)
            ->assertLocation($this->generateIndexUri());
        
        $http->followRedirects()
            ->assertBodyContains('1 reprocess job(s) have been created');

        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 11;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);
        
        // assert new job exists
        $this->assertSame(2, $jobRepository->count());
        
        $job = $jobRepository->findById(11);
        $this->assertSame('queued', $job->status());
        $this->assertSame('Reprocess of Job ID #10', $job->name());
        $this->assertSame('reprocess.reader', $job->readerId());
        $this->assertSame('json.file.storage.writer', $job->writerId());
        $this->assertSame([], $job->get('writer'));
        $this->assertSame(['title'], $job->get('mapping.writers'));
        $this->assertSame(['title' => 'title'], $job->get('mapping.readers'));
        $this->assertSame([], $job->get('options'));
        $this->assertSame([
            'action_name' => 'reprocess',
            'controller_parameters' => [],
            'original_job_id' => '10',
            'selection_mode' => 'ids',
            'ids' => [1, 2],
            'filters' => [
                'where' => [],
                'orderBy' => [],
                'limit' => [],
            ],
        ], $job->get('meta'));
    }
    
    public function testReprocessBulkActionFilteredMode()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);

        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'reprocess'))->body([
            'reprocess_selection_mode' => 'filtered',
            'filter' => [
                'field' => ['status' => 'failed'],
            ],
        ]);

        // Seed two jobs with results
        $app = $this->bootingApp();
        
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $jobRepo->create(['id' => 10, 'name' => 'A', 'status' => 'completed']);
        $jobRepo->create(['id' => 11, 'name' => 'B', 'status' => 'completed']);

        $this->getSeedFactory(['job_id' => 10, 'status' => 'success'])->times(3)->create();
        $this->getSeedFactory(['job_id' => 11, 'status' => 'failed'])->times(2)->create();

        $http->response()->assertStatus(302);

        // Expect one new job, job id 11 filtered out.
        $fakeQueue->queue('database')->assertPushedTimes(TimeBudgetJobHandler::class, 1);
        
        $job = $jobRepo->findById(12);
        $this->assertSame([
            'action_name' => 'reprocess',
            'controller_parameters' => [],
            'original_job_id' => '11',
            'selection_mode' => 'filtered',
            'ids' => [],
            'filters' => [
                'where' => ['status' => ['=' =>'failed']],
                'orderBy' => ['created_at' => 'desc'],
                'limit' => [100, 0],
            ],
        ], $job->get('meta'));
    }
    
    public function testReprocessCreatesOneJobPerDistinctJobId()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);

        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'reprocess'))->body([
            'reprocess_selection_mode' => 'filtered',
        ]);

        // Seed two jobs with results
        $app = $this->bootingApp();
        
        $jobRepo = $app->get(JobRepositoryInterface::class);
        $jobRepo->create(['id' => 10, 'name' => 'A', 'status' => 'completed']);
        $jobRepo->create(['id' => 11, 'name' => 'B', 'status' => 'completed']);

        $this->getSeedFactory(['job_id' => 10, 'status' => 'success'])->times(3)->create();
        $this->getSeedFactory(['job_id' => 11, 'status' => 'failed'])->times(2)->create();

        $http->followRedirects()
            ->assertBodyContains('2 reprocess job(s) have been created');
        // Expect two new jobs (one for job_id 10, one for job_id 11)
        $fakeQueue->queue('database')->assertPushedTimes(TimeBudgetJobHandler::class, 2);
    }
    
    public function testReprocessSkipsMissingOriginalJob()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'reprocess'))->body([
            'ids' => [1, 2],
        ]);

        // Seed job results referencing a non-existing job
        $this->getSeedFactory(['job_id' => 999])->times(3)->create();

        $http->response()->assertStatus(302);

        $http->followRedirects()
            ->assertBodyContains('The original job (ID 999) no longer exists and was skipped.');
    }
    
    public function testReprocessBulkActionKeepsControllerParametersOfOriginalJob()
    {
        $this->fakeConfig()->with('import-export.features', [
            new JobResults(withAcl: false),
        ]);
        
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(method: 'POST', uri: $this->generateBulkUri(action: 'reprocess'))->body([
            'ids' => [1],
            'reprocess_selection_mode' => 'ids',
        ]);
        
        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);
        $jobRepository->create([
            'id' => 10,
            'name' => 'Foo',
            'status' => 'completed',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'crud_import_writer:import:crudController',
            'meta' => [
                'action_name' => 'import',
                'controller_parameters' => ['resource_key' => 'users'],
            ],
        ]);
        
        $this->getSeedFactory([
            'job_id' => 10,
            'status' => 'failed',
            'reason' => '',
            'row' => ['title' => 'Original'],
            'row_edited' => ['title' => 'Edited'],
        ])->times(1)->create();
        
        $http->followRedirects()->assertBodyContains('1 reprocess job(s) have been created');
        
        $job = $jobRepository->findById(11);
        $this->assertSame('crud_import_writer:import:crudController', $job->writerId());
        $this->assertSame(['resource_key' => 'users'], $job->get('meta.controller_parameters'));
    }
}