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
use Tobento\App\ImportExport\Registry\StorageWriter;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\Service\ReadWrite\Writer\StorageWriter as RWStorageWriter;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\Storage\InMemoryStorage;
use Tobento\Service\Storage\StorageInterface;
use Tobento\Service\Storage\Tables\Tables;
use Tobento\App\Testing\TestCase;

class StorageWriterTest extends TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;

    protected function createStorage(): InMemoryStorage
    {
        $tables = new Tables();
        $tables->add('products', ['id', 'price'], 'id');
        
        return new InMemoryStorage([], $tables);
    }

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        return $app;
    }

    public function testNameReturnsTableIfNameIsNull()
    {
        $app = $this->bootingApp();

        $writer = new StorageWriter(
            storage: InMemoryStorage::class,
            table: 'products',
            idName: 'id',
            columns: ['id', 'price']
        );

        $this->assertSame('products', $writer->name());
    }

    public function testCreateWriterThrowsIfStorageIsInvalid()
    {
        $app = $this->bootingApp();

        $app->container()->set('invalid.storage', new \stdClass());

        $writer = new StorageWriter(
            storage: 'invalid.storage',
            table: 'products',
            idName: 'id',
            columns: ['id', 'price']
        );

        $this->expectException(WriterCreateException::class);

        $writer->createWriter($app->container(), new JobEntity());
    }

    public function testCreateWriterReturnsStorageWriter()
    {
        $app = $this->bootingApp();

        $app->container()->set(InMemoryStorage::class, $this->createStorage());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'storage.reader',
            'writer_id' => 'storage.writer',
        ]);

        $writer = new StorageWriter(
            storage: InMemoryStorage::class,
            table: 'products',
            idName: 'id',
            columns: ['id', 'price']
        );

        $rwWriter = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(RWStorageWriter::class, $rwWriter);
    }

    public function testDryRunReplacesStorageWithInMemoryStorage()
    {
        $app = $this->bootingApp();

        $app->container()->set(InMemoryStorage::class, $this->createStorage());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'storage.reader',
            'writer_id' => 'storage.writer',
            'writer' => [
                'dry_run' => '1',
            ],
        ]);

        $writer = new StorageWriter(
            storage: InMemoryStorage::class,
            table: 'products',
            idName: 'id',
            columns: ['id', 'price']
        );

        $rwWriter = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(RWStorageWriter::class, $rwWriter);
        $this->assertInstanceOf(InMemoryStorage::class, $rwWriter->storage());
    }

    public function testCreateModifiersReturnsColumnMapModifiers()
    {
        $app = $this->bootingApp();

        $writer = new StorageWriter(
            storage: InMemoryStorage::class,
            table: 'products',
            idName: 'id',
            columns: ['id', 'price']
        );

        $job = new JobEntity([
            'mapping' => [
                'writers' => ['id', 'price'],
                'readers' => ['id' => 'id', 'price' => 'price'],
            ],
        ]);

        $modifiers = $writer->createModifiers($app->container(), $job);

        $this->assertInstanceOf(Modifier\Modifiers::class, $modifiers);

        $all = $modifiers->all();
        $this->assertNotEmpty($all);
        $this->assertInstanceOf(Modifier\ColumnMap::class, $all[0]);
    }
}