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
use Tobento\App\Crud\Field;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Registry\CsvFileStorageWriter;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Writer\CsvResource;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\App\Testing\TestCase;

class CsvFileStorageWriterTest extends TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;
    use \Tobento\App\Testing\FileStorage\RefreshFileStorages;

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);
        return $app;
    }

    public function testConfigureFieldsMethod()
    {
        $app = $this->bootingApp();

        $action = new Action\Create();
        $action->setContainer($app->container());

        $writer = new CsvFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports',
        );

        $fields = Field\Fields::fromIterable(
            $writer->configureFields($action)
        );

        $this->assertSame(
            [
                'writer.filename',
                'writer.delimiter',
                'writer.enclosure',
                'writer.escape',
                'writer.write_bom',
                'writer.file_output_mode',
                'writer.signed_url_expires_in',
                'writer.language_mode',
                'writer.languages',
            ],
            $fields->getNames()
        );
    }

    public function testCreateWriterCreatesCsvResource()
    {
        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'csv.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'filename' => 'items',
                'delimiter' => ',',
                'enclosure' => '"',
                'escape' => '\\',
                'write_bom' => '1',
            ],
        ]);

        $writer = new CsvFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports',
        );

        $result = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(CsvResource::class, $result);
    }

    public function testCreateWriterThrowsIfStorageMissing()
    {
        $this->expectException(WriterCreateException::class);

        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'csv.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'filename' => 'items',
            ],
        ]);

        $writer = new CsvFileStorageWriter(
            storageName: 'non-existing-storage',
            storageFolder: 'exports',
        );

        $writer->createWriter($app->container(), $job);
    }

    public function testCreateWriterUsesCorrectOptions()
    {
        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'csv.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'filename' => 'products',
                'delimiter' => ';',
                'enclosure' => "'",
                'escape' => '"',
                'write_bom' => '0',
            ],
        ]);

        $writer = new CsvFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports',
        );

        /** @var CsvResource $resource */
        $resource = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(CsvResource::class, $resource);

        // Validate internal configuration
        $this->assertSame(';', $resource->delimiter());
        $this->assertSame("'", $resource->enclosure());
        $this->assertSame('"', $resource->escape());
        $this->assertFalse($resource->writeBom());
    }

    public function testCreateModifiersReturnsColumnMapAndLanguageModifiers()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'csv.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'mapping' => [
                'writers' => ['name'],
                'readers' => ['name' => 'name'],
            ],
            'writer' => [
                'language' => 'en',
            ],
        ]);

        $writer = new CsvFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports',
        );

        $modifiers = $writer->createModifiers($app->container(), $job);

        $this->assertInstanceOf(Modifier\Modifiers::class, $modifiers);

        $all = $modifiers->all();
        $this->assertNotEmpty($all);
        $this->assertInstanceOf(Modifier\ColumnMap::class, $all[0]);
    }
}