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
use Tobento\App\ImportExport\Registry\XmlFileStorageWriter;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Writer\XmlResource;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\App\Testing\TestCase;

class XmlFileStorageWriterTest extends TestCase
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

        $writer = new XmlFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports',
        );

        $fields = Field\Fields::fromIterable(
            $writer->configureFields($action)
        );

        $this->assertSame(
            [
                'writer.filename',
                'writer.root_element',
                'writer.row_element',
                'writer.row_wrapper',
                'writer.root_attributes',
                'writer.xml_version',
                'writer.encoding',
                'writer.file_output_mode',
                'writer.signed_url_expires_in',
                'writer.language_mode',
                'writer.languages',
            ],
            $fields->getNames()
        );
    }

    public function testCreateWriterCreatesXmlResource()
    {
        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'xml.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'filename' => 'items',
                'root_element' => 'items',
                'row_element' => 'item',
                'xml_version' => '1.0',
                'encoding' => 'UTF-8',
            ],
        ]);

        $writer = new XmlFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports',
        );

        $result = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(XmlResource::class, $result);
    }

    public function testCreateWriterThrowsIfStorageMissing()
    {
        $this->expectException(WriterCreateException::class);

        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'xml.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'filename' => 'items',
            ],
        ]);

        $writer = new XmlFileStorageWriter(
            storageName: 'non-existing-storage',
            storageFolder: 'exports',
        );

        $writer->createWriter($app->container(), $job);
    }

    public function testCreateModifiersReturnsColumnMapAndLanguageModifiers()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'xml.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'mapping' => [
                'writers' => ['name'],
                'readers' => ['name' => 'name'],
            ],
            'writer' => [
                'language' => 'en',
            ],
        ]);

        $writer = new XmlFileStorageWriter(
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