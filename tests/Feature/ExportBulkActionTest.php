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
use Tobento\App\ImportExport\Crud\ExportBulkAction;
use Tobento\App\ImportExport\Queue\TimeBudgetJobHandler;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Test\App\Field\TagsField;
use Tobento\Service\Queue\JobInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader\RepositoryReader;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\Repository\RepositoryInterface;
use Tobento\Service\Repository\Storage\Column;
use Tobento\Service\Storage\StorageInterface;

class ExportBulkActionTest extends \Tobento\App\Crud\Test\Feature\TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;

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
                new ExportBulkAction(
                    name: 'export',
                    title: 'Export',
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
                new ExportBulkAction(
                    name: 'export_custom_fields',
                    title: 'Export',
                )
                    ->modifyFields(function (
                        ActionInterface $action,
                        FieldsInterface $fields,
                        ExportBulkAction $export
                    ): iterable|FieldsInterface {
                        // Convert to array for modification
                        $all = $fields->all();

                        // Add a custom import mode selector
                        $all[$export->fieldName('options.mode')] = new Field\Select(
                            name: $export->fieldName('options.mode'),
                            label: 'Export Mode',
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
                                    field: 'firstname',
                                    formatter: function ($value, RowInterface $row) {
                                        return strtoupper(trim((string)$value));
                                    }
                                ),
                            );            
                        }

                        return new Modifier\Modifiers();
                    }),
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
            ->assertBodyContains('<form action="http://localhost/users/bulk/export" name="export" method="POST">')
            ->assertBodyContains('Job')
            ->assertBodyContains('Export Name')
            ->assertBodyContains('Rows to Export')
            ->assertBodyContains('Writer')
            ->assertBodyContains('Data Mapping')
            ->assertBodyContains('Hooks');
    }
    
    public function testCreatesAndQueuesJob()
    {
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'export'),
            body: [
                'ids' => ['1', '2', '12'],
                'export_name' => 'Export Name',
                'export_writer_id' => 'json.file.storage.writer',
                'export_writer' => [
                    'filename' => 'Filename',
                    'file_extension' => 'json',
                ],
                'export_mapping' => [
                    'writers' => ['email', 'firstname'],
                    'readers' => ['email' => 'email', 'firstname' => 'firstname'],
                    'modes' => [
                        'email' => 'raw',
                        'firstname' => 'raw',
                    ],
                ],
                'export_options' => [],
                'export_selection_mode' => 'ids',
            ],
        );
        
        $app = $this->bootingApp();
        $this->getSeedFactory(['email' => 'tom@example.com', 'status' => 'active'])->times(2)->create();
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The export job "Export Name" has been created', true)
            ->assertCrudIndexEntityCount(2);
        
        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 1;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);
        
        $jobRepository = $app->get(JobRepositoryInterface::class);
        $job = $jobRepository->findById(1);
        
        $this->assertSame('queued', $job->status());
        $this->assertSame('Export Name', $job->name());
        $this->assertStringContainsString('crud_export_reader:export:Tobento\App\Crud\AbstractCrudController', $job->readerId());
        $this->assertSame('json.file.storage.writer', $job->writerId());
        $this->assertSame(['filename' => 'Filename', 'file_extension' => 'json'], $job->get('writer'));
        $this->assertSame(['email', 'firstname'], $job->get('mapping.writers'));
        $this->assertSame(['email' => 'email', 'firstname' => 'firstname'], $job->get('mapping.readers'));
        $this->assertSame(['email' => 'raw', 'firstname' => 'raw'], $job->get('mapping.modes'));
        $this->assertSame([], $job->get('options'));
        $this->assertSame([
            'action_name' => 'export',
            'controller_parameters' => [],
            'selection_mode' => 'ids',
            'ids' => ['1', '2', '12'],
            'filters' => [
                'where' => [],
                'orderBy' => [],
                'limit' => [],
            ],
        ], $job->get('meta'));
    }
    
    public function testFailsWhenValidationError()
    {
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'export'),
            body: [
                'ids' => ['1', '2', '12'],
                'export_name' => 'Export Name<p>', // htmlclean
                'export_writer_id' => 'json.file.storage.writer',
                'export_writer' => [
                    'filename' => 'Filename',
                    'file_extension' => 'json',
                ],
                'export_mapping' => [
                    'writers' => ['email', 'firstname'],
                    'readers' => ['email' => 'email', 'firstname' => 'firstname'],
                ],
                'export_options' => [],
                'export_selection_mode' => 'ids',
            ],
        );
        
        $this->getSeedFactory(['email' => 'tom@example.com'])->times(1)->create();
        $app = $this->bootingApp();
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The Export Name contains forbidden HTML code.');
        
        $jobRepository = $app->get(JobRepositoryInterface::class);
        
        $this->assertSame(null, $jobRepository->findById(1));
    }
    
    public function testFailsWhenInvalidWriter()
    {
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'export'),
            body: [
                'ids' => ['1', '2', '12'],
                'export_name' => 'Export Name',
                'export_writer_id' => 'invalid',
                'export_writer' => [
                    'filename' => 'Filename',
                    'file_extension' => 'json',
                ],
                'export_mapping' => [
                    'writers' => ['email', 'firstname'],
                    'readers' => ['email' => 'email', 'firstname' => 'firstname'],
                ],
                'export_options' => [],
                'export_selection_mode' => 'ids',
            ],
        );
        
        $this->getSeedFactory(['email' => 'tom@example.com'])->times(1)->create();
        $app = $this->bootingApp();
        
        $http->response()
            ->assertStatus(400)
            ->assertBodyContains('Registry "invalid" not found');
        
        $jobRepository = $app->get(JobRepositoryInterface::class);
        
        $this->assertSame(null, $jobRepository->findById(1));
    }
    
    public function testFailsWithoutDataMapping()
    {
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'export'),
            body: [
                'ids' => ['1', '2', '12'],
                'export_name' => 'Export Name',
                'export_writer_id' => 'json.file.storage.writer',
                'export_writer' => [
                    'filename' => 'Filename',
                    'file_extension' => 'json',
                ],
                'export_options' => [],
                'export_selection_mode' => 'ids',
            ],
        );
        
        $this->getSeedFactory(['email' => 'tom@example.com'])->times(1)->create();
        $app = $this->bootingApp();
        
        $http->followRedirects()
            ->assertStatus(200)
            ->assertBodyContains('The Data Mapping is required.');
        
        $jobRepository = $app->get(JobRepositoryInterface::class);
        
        $this->assertSame(null, $jobRepository->findById(1));
    }
    
    public function testInvalidDataMappingIsRemoved()
    {
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'export'),
            body: [
                'ids' => ['1', '2', '12'],
                'export_name' => 'Export Name',
                'export_writer_id' => 'json.file.storage.writer',
                'export_writer' => [
                    'filename' => 'Filename',
                    'file_extension' => 'json',
                ],
                'export_mapping' => [
                    'writers' => ['email', 'foo'],
                    'readers' => ['email' => 'email', 'foo' => 'foo'],
                ],
                'export_options' => [],
                'export_selection_mode' => 'ids',
            ],
        );
        
        $this->getSeedFactory(['email' => 'tom@example.com'])->times(1)->create();
        $app = $this->bootingApp();
        
        $http->followRedirects()->assertStatus(200);
        
        $jobRepository = $app->get(JobRepositoryInterface::class);
        
        $job = $jobRepository->findById(1);
        $this->assertSame(['email'], $job->get('mapping.writers'));
        $this->assertSame(['email' => 'email'], $job->get('mapping.readers'));
    }
    
    public function testCustomExportActionIsRendered()
    {
        $http = $this->fakeHttp();
        $http->request(method: 'GET', uri: $this->generateIndexUri());

        $this->getSeedFactory()->times(1)->create();

        $http->response()
            ->assertStatus(200)
            // form exists
            ->assertBodyContains('<form action="http://localhost/users/bulk/export_custom_fields" name="export_custom_fields" method="POST">')
            // default fields still present
            ->assertBodyContains('Job')
            ->assertBodyContains('Export Name')
            ->assertBodyContains('Rows to Export')
            ->assertBodyContains('Writer')
            ->assertBodyContains('Data Mapping')
            ->assertBodyContains('Hooks')
            // custom field
            ->assertBodyContains('Export Mode');
    }
    
    public function testCustomExportActionCreatesAndQueuesJob()
    {
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();

        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'export_custom_fields'),
            body: [
                'ids' => ['1', '2'],
                'export_custom_fields_name' => 'Custom Export',
                'export_custom_fields_writer_id' => 'json.file.storage.writer',
                'export_custom_fields_writer' => [
                    'filename' => 'Filename',
                    'file_extension' => 'json',
                ],
                'export_custom_fields_mapping' => [
                    'writers' => ['email', 'firstname'],
                    'readers' => ['email' => 'email', 'firstname' => 'firstname'],
                ],
                'export_custom_fields_options' => [
                    'mode' => 'advanced',
                ],
                'export_custom_fields_selection_mode' => 'ids',
            ],
        );

        $app = $this->bootingApp();
        $this->getSeedFactory(['email' => 'tom@example.com', 'status' => 'active'])->times(2)->create();

        $http->followRedirects()->assertStatus(200)->assertCrudIndexEntityCount(2);

        $fakeQueue->queue(name: 'database')
            ->assertPushed(TimeBudgetJobHandler::class, function (JobInterface $job): bool {
                return $job->getPayload()['job_id'] === 1;
            })
            ->assertPushedTimes(TimeBudgetJobHandler::class, 1);

        $jobRepository = $app->get(JobRepositoryInterface::class);
        $job = $jobRepository->findById(1);

        $this->assertSame('queued', $job->status());
        $this->assertSame('Custom Export', $job->name());
        $this->assertSame('json.file.storage.writer', $job->writerId());
        $this->assertSame(['email', 'firstname'], $job->get('mapping.writers'));
        $this->assertSame(['email' => 'email', 'firstname' => 'firstname'], $job->get('mapping.readers'));

        // custom field
        $this->assertSame('advanced', $job->get('options.mode'));

        // meta
        $this->assertSame([
            'action_name' => 'export_custom_fields',
            'controller_parameters' => [],
            'selection_mode' => 'ids',
            'ids' => ['1', '2'],
            'filters' => [
                'where' => [],
                'orderBy' => [],
                'limit' => [],
            ],
        ], $job->get('meta'));
    }
    
    protected function createTagsCrudController(array $controllerParameters = []): AbstractCrudController
    {
        return Factory::createCrudController(
            repository: Factory::createStorageRepository(
                table: 'users',
                columns: [
                    new Column\Id(),
                    new Column\Text('email'),
                    new Column\Text('tags'),
                ],
            ),
            resourceName: $this->getCrudControllerResourceName(),
            fields: [
                new Field\PrimaryId('id'),
                new Field\Text('email')->validate('string|email'),
                new TagsField('tags'),
            ],
            actions: [
                new Action\Index('Users'),
                new ExportBulkAction(name: 'export', title: 'Export')
                    // the container id of the controller set by the test case:
                    ->jobController(static fn (): array => ['crudController', $controllerParameters]),
            ],
        );
    }
    
    protected function createTagsExportJob(AppInterface $app, array $readers): JobEntityInterface
    {
        return $app->get(JobRepositoryInterface::class)->create([
            'name' => 'Export Name',
            'status' => 'queued',
            'reader_id' => 'crud_export_reader:export:crudController',
            'writer_id' => 'json.file.storage.writer',
            'mapping' => [
                'writers' => array_keys($readers),
                'readers' => $readers,
            ],
            'options' => [],
            'meta' => [
                'action_name' => 'export',
                'controller_parameters' => [],
                'selection_mode' => 'filtered',
                'filters' => ['where' => [], 'orderBy' => [], 'limit' => []],
            ],
        ]);
    }
    
    public function testCreatesJobWithJobController()
    {
        $this->withCrudController(fn () => $this->createTagsCrudController(controllerParameters: ['resource_key' => 'users']));
        $fakeQueue = $this->fakeQueue();
        $http = $this->fakeHttp();
        $http->request(
            method: 'POST',
            uri: $this->generateBulkUri(action: 'export'),
            body: [
                'ids' => ['1'],
                'export_name' => 'Export Name',
                'export_writer_id' => 'json.file.storage.writer',
                'export_writer' => [
                    'filename' => 'Filename',
                    'file_extension' => 'json',
                ],
                'export_mapping' => [
                    'writers' => ['email', 'tags'],
                    'readers' => ['email' => 'email', 'tags' => 'tags'],
                ],
                'export_options' => [],
                'export_selection_mode' => 'ids',
            ],
        );
        
        $app = $this->bootingApp();
        
        $http->followRedirects()->assertStatus(200);
        
        $job = $app->get(JobRepositoryInterface::class)->findById(1);
        
        $this->assertSame('crud_export_reader:export:crudController', $job->readerId());
        $this->assertSame(['resource_key' => 'users'], $job->get('meta.controller_parameters'));
    }
    
    public function testJobReadsExportValueOfMappedExportableFields()
    {
        $this->withCrudController(fn () => $this->createTagsCrudController());
        $app = $this->bootingApp();
        $this->getCrudRepository()->create(['email' => 'tom@example.com', 'tags' => 'foo,bar']);
        
        $job = $this->createTagsExportJob($app, readers: ['email' => 'email', 'tags' => 'tags']);
        $reader = $app->get(RegistriesInterface::class)
            ->getReader($job->readerId())
            ->createReader($app->container(), $job);
        
        $rows = iterator_to_array($reader->read(), false);
        
        $this->assertCount(1, $rows);
        $this->assertSame('tom@example.com', $rows[0]->get('email'));
        $this->assertSame(['foo', 'bar'], $rows[0]->get('tags'));
    }
    
    public function testJobDoesNotReadExportValueOfUnmappedExportableFields()
    {
        $this->withCrudController(fn () => $this->createTagsCrudController());
        $app = $this->bootingApp();
        $this->getCrudRepository()->create(['email' => 'tom@example.com', 'tags' => 'foo,bar']);
        
        $job = $this->createTagsExportJob($app, readers: ['email' => 'email']);
        $reader = $app->get(RegistriesInterface::class)
            ->getReader($job->readerId())
            ->createReader($app->container(), $job);
        
        $rows = iterator_to_array($reader->read(), false);
        
        // the stored value only:
        $this->assertSame('foo,bar', $rows[0]->get('tags'));
    }
    
    public function testModalReaderAddsExportableFieldsWithoutValues()
    {
        $this->withCrudController(fn () => $this->createTagsCrudController());
        $app = $this->bootingApp();
        $this->getCrudRepository()->create(['email' => 'tom@example.com', 'tags' => 'foo,bar']);
        
        $controller = $app->get('crudController');
        $action = $controller->getConfiguredActions()->get('export');
        $action->setController($controller);
        $action->setContainer($app->container());
        
        // no job yet, so no column map:
        $rows = iterator_to_array($action->createReader(new JobEntity([]))->read(), false);
        
        $this->assertSame([], $rows[0]->get('tags'));
    }
}