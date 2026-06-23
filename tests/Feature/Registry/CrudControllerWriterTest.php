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

namespace Tobento\App\ImportExport\Test\Feature\Registry;

use Tobento\App\AppInterface;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\CrudWriteRepository;
use Tobento\App\ImportExport\Controller\ImportedFilesCrudController;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Modifier\DotNotationToArrayModifier;
use Tobento\App\ImportExport\Modifier\UploadedFileModifier;
use Tobento\App\ImportExport\Registry\CrudControllerWriter;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\ReadWrite\Writer\RepositoryWriter;
use Tobento\Service\Repository\NullRepository;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\App\Testing\TestCase;

class CrudControllerWriterTest extends TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');

        // Boot ImportExport so controllers & processors exist
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);

        return $app;
    }

    public function testConfigureFieldsMethod()
    {
        $app = $this->bootingApp();

        $action = new Action\Create();
        $action->setContainer($app->container());

        $writer = new CrudControllerWriter(
            controller: ImportedFilesCrudController::class,
            withFields: ['name']
        );

        $fields = \Tobento\App\Crud\Field\Fields::fromIterable(
            $writer->configureFields($action)
        );

        $this->assertSame(['writer.dry_run'], $fields->getNames());
    }

    public function testCreateWriterReturnsRepositoryWriter()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'crud.controller.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'dry_run' => '0',
            ],
        ]);

        $writer = new CrudControllerWriter(
            controller: ImportedFilesCrudController::class,
            withFields: ['name']
        );

        $result = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(RepositoryWriter::class, $result);
    }

    public function testCreateWriterUsesNullRepositoryOnDryRun()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'crud.controller.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'dry_run' => '1',
            ],
        ]);

        $writer = new CrudControllerWriter(
            controller: ImportedFilesCrudController::class,
            withFields: ['name']
        );

        $result = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(RepositoryWriter::class, $result);

        // Extract repository from RepositoryWriter
        $repository = $result->repository();

        // Ensure NullRepository is used
        $this->assertInstanceOf(NullRepository::class, $repository->controller()->repository());
    }

    public function testCreateWriterThrowsIfControllerNotFound()
    {
        $this->expectException(\Tobento\Service\Container\NotFoundException::class);

        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'crud.controller.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'dry_run' => '0',
            ],
        ]);

        $writer = new CrudControllerWriter(
            controller: 'NonExistingControllerClass',
            withFields: ['name']
        );

        $writer->createWriter($app->container(), $job);
    }

    public function testCreateModifiersReturnsModifiersInCorrectOrder()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'crud.controller.writer',
            'reader_id' => 'csv.file.reader',
            'mapping' => [
                'writers' => ['email'],
                'readers' => ['email' => 'email'],
            ],
        ]);

        $writer = new CrudControllerWriter(
            controller: ImportedFilesCrudController::class,
            withFields: ['name']
        );

        $modifiers = $writer->createModifiers($app->container(), $job);

        $this->assertInstanceOf(Modifier\Modifiers::class, $modifiers);
        
        $all = $modifiers->all();

        $this->assertNotEmpty($all);
        $this->assertInstanceOf(DotNotationToArrayModifier::class, $all[0]);
        $this->assertInstanceOf(Modifier\ColumnMap::class, $all[1]);
        $this->assertInstanceOf(UploadedFileModifier::class, $all[2]);
    }
}