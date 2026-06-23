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
use Tobento\App\ImportExport\Registry\StorageReader;
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\Service\ReadWrite\Reader\StorageReader as RWStorageReader;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\Storage\InMemoryStorage;
use Tobento\Service\Storage\StorageInterface;
use Tobento\Service\Storage\Tables\Tables;
use Tobento\App\Testing\TestCase;
use InvalidArgumentException;

class StorageReaderTest extends TestCase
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

    public function testConstructorThrowsForInvalidCallable()
    {
        $this->expectException(InvalidArgumentException::class);

        $app = $this->bootingApp();

        new StorageReader(
            storage: InMemoryStorage::class,
            table: 'products',
            query: 'not-callable'
        );
    }

    public function testNameReturnsTableIfNameIsNull()
    {
        $app = $this->bootingApp();

        $reader = new StorageReader(
            storage: InMemoryStorage::class,
            table: 'products'
        );

        $this->assertSame('products', $reader->name());
    }

    public function testCreateReaderThrowsIfStorageIsInvalid()
    {
        $this->expectException(ReaderCreateException::class);
        
        $app = $this->bootingApp();

        $app->container()->set('invalid.storage', new \stdClass());

        $reader = new StorageReader(
            storage: 'invalid.storage',
            table: 'products'
        );

        $reader->createReader($app->container(), new JobEntity());
    }

    public function testCreateReaderReturnsStorageReader()
    {
        $app = $this->bootingApp();

        $app->container()->set(InMemoryStorage::class, $this->createStorage());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'storage.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $reader = new StorageReader(
            storage: InMemoryStorage::class,
            table: 'products'
        );

        $rwReader = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(RWStorageReader::class, $rwReader);
    }

    public function testPreviewRowsIsApplied()
    {
        $app = $this->bootingApp();

        $app->container()->set(InMemoryStorage::class, $this->createStorage());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'storage.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $reader = new StorageReader(
            storage: InMemoryStorage::class,
            table: 'products',
            previewRows: 10
        );

        $rwReader = $reader->createReader($app->container(), $job);

        $this->assertSame(10, $rwReader->previewRows());
    }

    public function testQueryCallableIsApplied()
    {
        $app = $this->bootingApp();

        $storage = $this->createStorage()->table('products');
        $storage->insert(['id' => 1, 'price' => 5]);
        $storage->insert(['id' => 2, 'price' => 20]);

        $app->container()->set(InMemoryStorage::class, $storage);

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'storage.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $reader = new StorageReader(
            storage: InMemoryStorage::class,
            table: 'products',
            query: function (StorageInterface $t): void {
                $t->where('price', '>', 10);
            }
        );

        $rwReader = $reader->createReader($app->container(), $job);

        $rows = iterator_to_array($rwReader->read());

        $this->assertCount(1, $rows);
        $this->assertSame(20, $rows[0]['price']);
    }

    public function testCreateModifiersReturnsModifiers()
    {
        $app = $this->bootingApp();

        $reader = new StorageReader(
            storage: InMemoryStorage::class,
            table: 'products'
        );

        $modifiers = $reader->createModifiers($app->container(), new JobEntity());

        $this->assertInstanceOf(Modifiers::class, $modifiers);
    }
}