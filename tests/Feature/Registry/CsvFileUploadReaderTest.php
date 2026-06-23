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
use Tobento\App\ImportExport\Registry\CsvFileUploadReader;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Reader\CsvStream;

class CsvFileUploadReaderTest extends \Tobento\App\Testing\TestCase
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
        
        $reader = new CsvFileUploadReader();
        $fields = $reader->configureFields($action);
        
        $fields = Field\Fields::fromIterable($fields);
        
        $this->assertSame(
            ['reader.file.src', 'reader.file.storage', 'reader.file.folder'],
            $fields->getNames()
        );
    }
    
    public function testCsvReaderCreatesCsvStreamWithDefaults()
    {
        $fileStorage = $this->fakeFileStorage();
        $app = $this->bootingApp();
        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        // Store a simple CSV file
        $storage->write(
            path: 'imports/test.csv',
            content: "a,b,c\n1,2,3\n"
        );

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'csv.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/test.csv',
                    'storage' => 'uploads-private',
                ],
                'csv' => [
                    'delimiter' => 'auto',
                    'enclosure' => '"',
                    'escape' => '\\',
                ],
            ],
        ]);

        $reader = new CsvFileUploadReader();
        $csv = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(CsvStream::class, $csv);
        $this->assertSame(',', $csv->delimiter());
        $this->assertSame('"', $csv->enclosure());
        $this->assertSame('\\', $csv->escape());
    }

    public function testCsvReaderNormalizesTabDelimiter()
    {
        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write(
            path: 'imports/test.csv',
            content: "a\tb\tc\n"
        );

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'csv.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/test.csv',
                    'storage' => 'uploads-private',
                    'folder' => 'imports',
                ],
                'csv' => [
                    'delimiter' => '\\t', // stored escaped
                    'enclosure' => '"',
                    'escape' => '\\',
                ],
            ],
        ]);

        $reader = new CsvFileUploadReader();
        $csv = $reader->createReader($app->container(), $job);

        $this->assertSame("\t", $csv->delimiter());
    }

    public function testCsvReaderThrowsForNonCsvFile()
    {
        $this->expectException(ReaderCreateException::class);

        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);
        $storage = $storages->get('uploads-private');

        $storage->write(
            path: 'imports/test.txt',
            content: "not csv"
        );

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'csv.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/test.txt',
                    'storage' => 'uploads-private',
                    'folder' => 'imports',
                ],
                'csv' => [
                    'delimiter' => ',',
                    'enclosure' => '"',
                    'escape' => '\\',
                ],
            ],
        ]);

        $reader = new CsvFileUploadReader();
        $reader->createReader($app->container(), $job);
    }
    
    public function testCsvReaderThrowsForMissingFile()
    {
        $this->expectException(ReaderCreateException::class);
        $this->expectExceptionMessage('missing.csv');

        $app = $this->bootingApp();

        // No file is written to storage here - that's the point.

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'csv.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'reader' => [
                'file' => [
                    'src' => 'imports/missing.csv',   // File does NOT exist
                    'storage' => 'uploads-private',
                    'folder' => 'imports',
                ],
                'csv' => [
                    'delimiter' => ',',
                    'enclosure' => '"',
                    'escape' => '\\',
                ],
            ],
        ]);

        $reader = new CsvFileUploadReader();
        $reader->createReader($app->container(), $job);
    }
}