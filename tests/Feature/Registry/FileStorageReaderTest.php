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
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\Registry\FileStorageReader;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\Reader\JsonStream;
use Tobento\Service\ReadWrite\Reader\NdJsonStream;
use Tobento\Service\ReadWrite\Reader\CsvStream;
use Tobento\App\Testing\TestCase;

class FileStorageReaderTest extends TestCase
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

        $reader = new FileStorageReader(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $fields = Field\Fields::fromIterable(
            $reader->configureFields($action)
        );

        $this->assertSame(['reader.file'], $fields->getNames());
    }

    public function testConfigureFieldsMethodWhenStorageMissing()
    {
        $app = $this->bootingApp();

        $action = new Action\Create();
        $action->setContainer($app->container());

        $reader = new FileStorageReader(
            storageName: 'non-existing-storage',
            storageFolder: 'exports'
        );

        $fields = Field\Fields::fromIterable(
            $reader->configureFields($action)
        );

        $this->assertSame(['reader.file'], $fields->getNames());
    }

    public function testJsonReaderCreatesJsonStream()
    {
        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write('exports/test.json', '{"a":1}');

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'file.storage.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => 'exports/test.json',
            ],
        ]);

        $reader = new FileStorageReader(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $result = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(JsonStream::class, $result);
    }

    public function testNdJsonReaderCreatesNdJsonStream()
    {
        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write('exports/test.ndjson', "{\"a\":1}\n{\"b\":2}\n");

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'file.storage.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => 'exports/test.ndjson',
            ],
        ]);

        $reader = new FileStorageReader(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $result = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(NdJsonStream::class, $result);
    }

    public function testCsvReaderCreatesCsvStream()
    {
        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write('exports/test.csv', "a,b,c\n1,2,3\n");

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'file.storage.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => 'exports/test.csv',
            ],
        ]);

        $reader = new FileStorageReader(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $result = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(CsvStream::class, $result);
    }

    public function testReaderThrowsForUnsupportedExtension()
    {
        $this->expectException(ReaderCreateException::class);

        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write('exports/test.txt', "not supported");

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'file.storage.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => 'exports/test.txt',
            ],
        ]);

        $reader = new FileStorageReader(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $reader->createReader($app->container(), $job);
    }

    public function testReaderThrowsForMissingFile()
    {
        $this->expectException(ReaderCreateException::class);
        $this->expectExceptionMessage('missing.json');

        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'file.storage.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => 'exports/missing.json',
            ],
        ]);

        $reader = new FileStorageReader(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $reader->createReader($app->container(), $job);
    }

    public function testCreateModifiersReturnsEmptyModifiers()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'file.storage.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $reader = new FileStorageReader(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $modifiers = $reader->createModifiers($app->container(), $job);

        $this->assertInstanceOf(Modifier\Modifiers::class, $modifiers);
        $this->assertSame([], $modifiers->all());
    }
}