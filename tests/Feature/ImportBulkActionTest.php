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
use Tobento\App\Crud\AbstractCrudController;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Boot\Crud;
use Tobento\App\Crud\Entity\EntityInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\Fields;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Test\Factory;
use Tobento\App\ImportExport\Crud\ImportBulkAction;
use Tobento\App\ImportExport\Queue\TimeBudgetJobHandler;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\Queue\JobInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader\RepositoryReader;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\Repository\RepositoryInterface;
use Tobento\Service\Repository\Storage\Column;
use Tobento\Service\Storage\StorageInterface;

class ImportBulkActionTest extends \Tobento\App\Crud\Test\Feature\TestCase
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
    
    protected function createRepository(AppInterface $app): RepositoryInterface
    {
        return Factory::createStorageRepository(
            table: 'users',
            columns: [
                new Column\Id(),
                new Column\Text('email'),
                new Column\Text('firstname'),
                new Column\Text('status'),
            ],
            storage: $app->get(StorageInterface::class)->new(),
        );
    }
    
    protected function createCrudController(AppInterface $app): AbstractCrudController
    {
        return Factory::createCrudController(
            repository: $this->createRepository($app),
            resourceName: $this->getCrudControllerResourceName(),
            fields: [
                new Field\PrimaryId('id'),
                new Field\Text('email')->validate('string|email'),
                new Field\Text('firstname')->validate('string|htmlclean'),
                new Field\Select('status')
                    ->options(['active' => 'Active', 'inactive' => 'Inactive']),
            ],
            actions: [
                new Action\Index('Users'),
                new ImportBulkAction(
                    name: 'import',
                    title: 'Import',
                    withFields: ['id', 'email', 'firstname', 'status'],
                )
                    ->modifiers(function (ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface {
                        return new Modifier\Modifiers(
                            new Modifier\Format(
                                field: 'firstname',
                                formatter: function ($value, RowInterface $row) {
                                    return strtoupper((string)$value);
                                }
                            ),
                        );
                    }),
                new ImportBulkAction(
                    name: 'import_custom_fields',
                    title: 'Import',
                    withFields: ['id', 'sku', 'title'],
                )
                    ->modifyFields(function (
                        ActionInterface $action,
                        FieldsInterface $fields,
                        ImportBulkAction $import,
                        int $step,
                        null|JobEntityInterface $jobEntity,
                    ): iterable|FieldsInterface {
                        // Only modify fields on step 2 (mapping step)
                        if ($step !== 2) {
                            return $fields;
                        }

                        // Convert to array for modification
                        $all = $fields->all();

                        // Add a custom import mode selector
                        $all[$import->fieldName('options.mode')] = new Field\Select(
                            name: $import->fieldName('options.mode'),
                            label: 'Import Mode',
                        )
                            ->options([
                                'basic' => 'Basic',
                                'advanced' => 'Advanced',
                                'custom' => 'Custom',
                            ]);

                        // Return new Fields instance
                        return Fields::fromIterable($all);
                    })
                    ->modifiers(static function (ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface {
                        // Read the selected mode from job options
                        $mode = $jobEntity->get('options.mode');

                        // Apply conditional modifiers
                        if ($mode === 'advanced') {
                            return new Modifier\Modifiers(
                                new Modifier\Format(
                                    field: 'sku',
                                    formatter: function ($value, RowInterface $row) {
                                        return strtoupper(trim((string)$value));
                                    }
                                ),
                            );            
                        }

                        return new Modifier\Modifiers();
                    }),
                new Action\Create(),
                new Action\Edit(),
                new Action\Update(),
            ],
        );
    }

    public function testIsRendered()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());

        $this->getSeedFactory()->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<form action="http://localhost/users/bulk/import" name="import" method="POST">')
            ->assertBodyContains('Job')
            ->assertBodyContains('Import Name')
            ->assertBodyContains('Reader')
            ->assertBodyContains('Next Step');
    }
    
    public function testIsRenderedStep2()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(
            method: 'GET',
            uri: $this->generateIndexUri(),
            query: ['import_job_id' => '1'],
        );

        $this->getSeedFactory()->times(1)->create();

        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);
        
        $jobRepository->create([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
            'mapping' => [],
            'options' => [],
            'meta' => [],
        ]);
        
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[]');
        
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<form action="http://localhost/users/bulk/import" name="import" method="POST">')
            ->assertBodyContains('Reader')
            ->assertBodyContains('Data Mapping')
            ->assertBodyContains('Mapping this field enables updates. If no matching record exists, the row will fail.')
            ->assertBodyContains('Hooks')
            ->assertBodyContains('Save');
    }
    
    public function testStep2NotRenderedWhenJobDoesNotExist()
    {
        $http = $this->fakeHttp();
        $http->request(
            method: 'GET',
            uri: $this->generateIndexUri(),
            query: ['import_job_id' => '999'], // job does NOT exist
        );

        $this->getSeedFactory()->times(1)->create();

        $http->response()
            ->assertStatus(200)
            // Should fall back to Step 1
            ->assertBodyContains('Import Name')
            ->assertBodyContains('Reader')
            ->assertBodyContains('Next Step')
            // Should NOT show Step 2 elements
            ->assertBodyNotContains('Data Mapping')
            ->assertBodyNotContains('Hooks');
    }

    public function testStep1Action()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import'),
            body: [
                'ids' => ['1'],
                'import_name' => 'Import Name',
                'import_reader_id' => 'json.file.reader',
                'import_reader' => [
                    'file' => [
                        'src' => $http->getFileFactory()->createFileWithContent(
                            filename: 'fileA.json',
                            content: '[]',
                            mimeType: 'application/json',
                        )
                    ],
                ],
            ],
        );
        
        $app = $this->bootingApp();
        $this->getSeedFactory()->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Reader')
            ->assertBodyContains('Data Mapping')
            ->assertBodyContains('Hooks');
        
        $fileStorage->storage(name: 'uploads-private')->assertCreated('imports/fileA.json');
        
        $jobRepository = $app->get(JobRepositoryInterface::class);
        $job = $jobRepository->findById(1);

        $this->assertSame('unconfigured', $job->status());
        $this->assertSame('Import Name', $job->name());
        $this->assertSame('json.file.reader', $job->readerId());
        $this->assertStringContainsString('crud_import_writer:import:Tobento\App\Crud\AbstractCrudController', $job->writerId());        
        $this->assertSame('imports/fileA.json', $job->get('reader.file.src', ''));
        $this->assertSame(['action_name' => 'import'], $job->get('meta', []));
    }
    
    public function testStep1ActionFailsWhenValidationError()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import'),
            body: [
                'ids' => ['1'],
                'import_name' => 'Import Name<p>', // htmlclean
                'import_reader_id' => 'json.file.reader',
                'import_reader' => [
                    'file' => [
                        'src' => $http->getFileFactory()->createFileWithContent(
                            filename: 'fileA.json',
                            content: '[]',
                            mimeType: 'application/json',
                        )
                    ],
                ],
            ],
        );
        
        $app = $this->bootingApp();
        $this->getSeedFactory()->times(1)->create();
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The import_name contains forbidden HTML code.');

        $jobRepository = $app->get(JobRepositoryInterface::class);

        $this->assertSame(null, $jobRepository->findById(1));
    }
    
    public function testStep1ActionFailsWhenInvalidReader()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import'),
            body: [
                'ids' => ['1'],
                'import_name' => 'Import Name',
                'import_reader_id' => 'json.file.reader.invalid',
                'import_reader' => [
                    'file' => [
                        'src' => $http->getFileFactory()->createFileWithContent(
                            filename: 'fileA.json',
                            content: '[]',
                            mimeType: 'application/json',
                        )
                    ],
                ],
            ],
        );
        
        $app = $this->bootingApp();
        $this->getSeedFactory()->times(1)->create();
        
        $http->response()
            ->assertStatus(400)
            ->assertBodyContains('Registry "json.file.reader.invalid" not found');

        $jobRepository = $app->get(JobRepositoryInterface::class);

        $this->assertSame(null, $jobRepository->findById(1));
    }
    
    public function testStep2Action()
    {
        $fakeQueue = $this->fakeQueue();
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import'),
            body: [
                'import_job_id' => '1',
                'import_mapping' => [
                    'writers' => ['email', 'firstname'],
                    'readers' => ['email' => 'desc', 'firstname' => 'firstname'],
                ],
                'import_options' => [],
            ],
        );

        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);

        // Create the job BEFORE assertions but AFTER request is queued
        $jobRepository->create([
            'name' => 'Import Name',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file1.json'],
            ],
            'mapping' => [],
            'options' => [],
            'meta' => ['action_name' => 'import'],
        ]);

        // Ensure file exists for reader
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file1.json', content: '[{"desc": "lorem"}]');

        // Follow redirects
        $http->followRedirects()
            ->assertBodyContains('The import job "Import Name" has been created', true)
            ->assertStatus(200);

        // Assert job was queued
        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 1;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);

        // Assert job updated
        $job = $jobRepository->findById(1);

        $this->assertSame('queued', $job->status());
        $this->assertSame(['email', 'firstname'], $job->get('mapping.writers'));
        $this->assertSame(['email' => 'desc'], $job->get('mapping.readers'));
        $this->assertSame([], $job->get('options'));
        $this->assertSame(['action_name' => 'import'], $job->get('meta'));
    }

    public function testStep2ActionFailsWithoutDataMapping()
    {
        $fakeQueue = $this->fakeQueue();
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->previousUri($this->generateIndexUri());
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import'),
            body: [
                'import_job_id' => '1',
                'import_options' => [],
            ],
        );

        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);

        $jobRepository->create([
            'name' => 'Import Name',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file3.json'],
            ],
            'mapping' => [],
            'options' => [],
            'meta' => ['action_name' => 'import'],
        ]);
        
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file3.json', content: '[{"desc": "lorem"}]');
        
        // Follow redirects
        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The import_mapping is required.');
        
        $fakeQueue->queue(name: 'database')->assertNothingPushed();

        // Assert job updated
        $job = $jobRepository->findById(1);

        $this->assertSame('unconfigured', $job->status());
    }

    public function testStep2ActionInvalidDataMappingIsRemoved()
    {
        $fakeQueue = $this->fakeQueue();
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import'),
            body: [
                'import_job_id' => '1',
                'import_mapping' => [
                    'writers' => ['email', 'foo'],
                    'readers' => ['email' => 'email', 'foo' => 'foo'],
                ],
                'import_options' => [],
            ],
        );

        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);

        $jobRepository->create([
            'name' => 'Import Name',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file4.json'],
            ],
            'mapping' => [],
            'options' => [],
            'meta' => ['action_name' => 'import'],
        ]);

        // Ensure file exists for reader
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file4.json', content: '[{"email": "lorem"}]');

        // Follow redirects
        $http->followRedirects()->assertStatus(200);

        // Assert job updated
        $job = $jobRepository->findById(1);

        $this->assertSame('queued', $job->status());
        $this->assertSame(['email'], $job->get('mapping.writers'));
        $this->assertSame(['email' => 'email'], $job->get('mapping.readers'));
    }
    
    public function testStep2ActionFallsBackToStep1WhenJobDoesNotExist()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();

        // POST with a non-existing job_id
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import'),
            body: [
                'import_job_id' => '999', // job does NOT exist
                'import_name' => 'Import Name',
                'import_reader_id' => 'json.file.reader',
                'import_reader' => [
                    'file' => [
                        'src' => $http->getFileFactory()->createFileWithContent(
                            filename: 'file5.json',
                            content: '[]',
                            mimeType: 'application/json',
                        ),
                    ],
                ],
            ],
        );
                
        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);
        
        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file5.json', content: '[{"email": "lorem"}]');
        
        // File must exist because Step 1 action stores it
        $fileStorage->storage(name: 'uploads-private')->assertCreated('imports/file5.json');

        // Response should show Step 2 UI (because Step 1 action returns Step 2)
        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Reader')
            ->assertBodyContains('Data Mapping')
            ->assertBodyContains('Hooks');

        // A NEW job should have been created (ID = 1)
        $job = $jobRepository->findById(1);

        $this->assertNotNull($job);
        $this->assertSame('unconfigured', $job->status());
        $this->assertSame('Import Name', $job->name());
        $this->assertSame('json.file.reader', $job->readerId());
    }
    
    public function testCustomImportActionIsRendered()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());

        $this->getSeedFactory()->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<form action="http://localhost/users/bulk/import_custom_fields" name="import_custom_fields" method="POST">')
            ->assertBodyContains('Job')
            ->assertBodyContains('Import Name')
            ->assertBodyContains('Reader')
            ->assertBodyContains('Next Step');
    }
    
    public function testCustomImportActionIsRenderedStep2()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();

        $http->request(
            method: 'GET',
            uri: $this->generateIndexUri(),
            query: ['import_custom_fields_job_id' => '1'],
        );

        $this->getSeedFactory()->times(1)->create();

        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);

        $jobRepository->create([
            'name' => 'Foo',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/file.json'],
            ],
            'mapping' => [],
            'options' => [],
            'meta' => [],
        ]);

        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/file.json', content: '[]');

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('<form action="http://localhost/users/bulk/import_custom_fields" name="import_custom_fields" method="POST">')
            ->assertBodyContains('Reader')
            ->assertBodyContains('Data Mapping')
            ->assertBodyContains('Import Mode') // custom field
            ->assertBodyContains('Hooks')
            ->assertBodyContains('Save');
    }
    
    public function testCustomImportActionStep1()
    {
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();

        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import_custom_fields'),
            body: [
                'ids' => ['1'],
                'import_custom_fields_name' => 'Import Name',
                'import_custom_fields_reader_id' => 'json.file.reader',
                'import_custom_fields_reader' => [
                    'file' => [
                        'src' => $http->getFileFactory()->createFileWithContent(
                            filename: 'fileM.json',
                            content: '[]',
                            mimeType: 'application/json',
                        )
                    ],
                ],
            ],
        );

        $app = $this->bootingApp();
        $this->getSeedFactory()->times(1)->create();

        $http->response()
            ->assertStatus(200)
            ->assertBodyContains('Reader')
            ->assertBodyContains('Data Mapping')
            ->assertBodyContains('Import Mode') // custom field appears in step 2
            ->assertBodyContains('Hooks');

        $fileStorage->storage(name: 'uploads-private')->assertCreated('imports/fileM.json');

        $jobRepository = $app->get(JobRepositoryInterface::class);
        $job = $jobRepository->findById(1);

        $this->assertSame('unconfigured', $job->status());
        $this->assertSame('Import Name', $job->name());
        $this->assertSame('json.file.reader', $job->readerId());
        $this->assertStringContainsString('crud_import_writer:import_custom_fields:Tobento\App\Crud\AbstractCrudController', $job->writerId());
        $this->assertSame('imports/fileM.json', $job->get('reader.file.src', ''));
        $this->assertSame(['action_name' => 'import_custom_fields'], $job->get('meta', []));
    }

    public function testCustomImportActionStep2()
    {
        $fakeQueue = $this->fakeQueue();
        $fileStorage = $this->fakeFileStorage();
        $http = $this->fakeHttp();

        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'import_custom_fields'),
            body: [
                'import_custom_fields_job_id' => '1',
                'import_custom_fields_mapping' => [
                    'writers' => ['sku', 'title'],
                    'readers' => ['sku' => 'sku', 'title' => 'title'],
                ],
                'import_custom_fields_options' => [
                    'mode' => 'advanced',
                ],
            ],
        );

        $app = $this->bootingApp();
        $jobRepository = $app->get(JobRepositoryInterface::class);

        $jobRepository->create([
            'name' => 'Import Name',
            'status' => 'unconfigured',
            'reader_id' => 'json.file.reader',
            'reader' => [
                'file' => ['storage' => 'uploads-private', 'src' => 'imports/fileL.json'],
            ],
            'mapping' => [],
            'options' => [],
            'meta' => ['action_name' => 'import_custom_fields'],
        ]);

        $fileStorage->storage(name: 'uploads-private')->write(path: 'imports/fileL.json', content: '[{"sku": "abc", "title": "Lorem"}]');

        $http->followRedirects()->assertStatus(200);

        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 1;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);

        $job = $jobRepository->findById(1);

        $this->assertSame('queued', $job->status());
        $this->assertSame(['sku', 'title'], $job->get('mapping.writers'));
        $this->assertSame(['sku' => 'sku', 'title' => 'title'], $job->get('mapping.readers'));
        $this->assertSame('advanced', $job->get('options.mode'));
        $this->assertSame(['action_name' => 'import_custom_fields'], $job->get('meta'));
    }
}