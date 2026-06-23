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
use Tobento\App\ImportExport\Registry\JsonFileUploadReader;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Reader\JsonStream;
use Tobento\Service\ReadWrite\Reader\NdJsonStream;

class JsonFileUploadReaderTest extends \Tobento\App\Testing\TestCase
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

        $reader = new JsonFileUploadReader();
        $fields = Field\Fields::fromIterable($reader->configureFields($action));

        $this->assertSame(
            ['reader.file.src', 'reader.file.storage', 'reader.file.folder'],
            $fields->getNames()
        );
    }

    public function testJsonReaderCreatesJsonStream()
    {
        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write(
            path: 'imports/test.json',
            content: '{"a":1,"b":2}'
        );

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/test.json',
                    'storage' => 'uploads-private',
                ],
            ],
        ]);

        $reader = new JsonFileUploadReader();
        $json = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(JsonStream::class, $json);
    }

    public function testJsonReaderCreatesNdJsonStream()
    {
        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write(
            path: 'imports/test.ndjson',
            content: "{\"a\":1}\n{\"b\":2}\n"
        );

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/test.ndjson',
                    'storage' => 'uploads-private',
                ],
            ],
        ]);

        $reader = new JsonFileUploadReader();
        $ndjson = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(NdJsonStream::class, $ndjson);
    }

    public function testJsonReaderThrowsForUnsupportedExtension()
    {
        $this->expectException(ReaderCreateException::class);

        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write(
            path: 'imports/test.txt',
            content: "not json"
        );

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/test.txt',
                    'storage' => 'uploads-private',
                ],
            ],
        ]);

        $reader = new JsonFileUploadReader();
        $reader->createReader($app->container(), $job);
    }

    public function testJsonReaderThrowsForMissingFile()
    {
        $this->expectException(ReaderCreateException::class);
        $this->expectExceptionMessage('missing.json');

        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/missing.json',
                    'storage' => 'uploads-private',
                ],
            ],
        ]);

        $reader = new JsonFileUploadReader();
        $reader->createReader($app->container(), $job);
    }
}