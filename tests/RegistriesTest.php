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

namespace Tobento\App\ImportExport\Test;

use PHPUnit\Framework\TestCase;
use Tobento\App\ImportExport\Exception\RegistryNotFoundException;
use Tobento\App\ImportExport\Registries;
use Tobento\App\ImportExport\Registry;
use Tobento\App\ImportExport\Registry\RegistryInterface;
use Tobento\App\ImportExport\Registry\RegistryReaderInterface;
use Tobento\App\ImportExport\Registry\RegistryWriterInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobStorageRepository;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobResultStorageRepository;
use Tobento\Service\Container\Container;
use Tobento\Service\Storage\InMemoryStorage;

require 'function-trans.php';

class RegistriesTest extends TestCase
{
    public function testAddAndGetRegistry(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $reader = new Registry\JsonFileUploadReader(name: 'json');

        $registries->add('reader1', $reader);

        $this->assertTrue($registries->has('reader1'));
        $this->assertSame($reader, $registries->get('reader1'));
    }

    public function testAddRegistryByClassString(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registries->add('r', Registry\JsonFileUploadReader::class);

        $this->assertInstanceOf(Registry\JsonFileUploadReader::class, $registries->get('r'));
    }

    public function testAddRegistryByClassStringThrowsIfInvalid(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $container = new Container();
        $registries = new Registries($container);

        $registries->add('invalid', \stdClass::class);
    }

    public function testIsDynamicReturnsTrueForCrudReader(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertTrue($registries->isDynamic('crud_export_reader:list:App\\Controller\\UserController'));
    }

    public function testIsDynamicReturnsTrueForCrudWriter(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertTrue($registries->isDynamic('crud_import_writer:export:App\\Controller\\OrderController'));
    }

    public function testIsDynamicReturnsTrueForReprocessReader(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertTrue($registries->isDynamic('reprocess.reader'));
    }

    public function testIsDynamicReturnsFalseForStaticRegistry(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertFalse($registries->isDynamic('json.file.storage.writer'));
    }

    public function testIsDynamicReturnsFalseForUnknownPrefix(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertFalse($registries->isDynamic('foo_bar:baz'));
    }

    public function testIsDynamicReturnsFalseForEmptyString(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertFalse($registries->isDynamic(''));
    }

    public function testHasReturnsTrueForCrudReader(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertTrue($registries->has('crud_export_reader:list:SomeController'));
    }

    public function testGetCreatesCrudReaderRegistry(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registry = $registries->get('crud_export_reader:list:SomeController');

        $this->assertInstanceOf(
            Registry\CrudControllerExportReader::class,
            $registry
        );

        // ensure it is cached
        $this->assertSame($registry, $registries->get('crud_export_reader:list:SomeController'));
    }
    
    public function testHasReturnsTrueForCrudWriter(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertTrue($registries->has('crud_import_writer:list:SomeController'));
    }

    public function testGetCreatesCrudWriterRegistry(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registry = $registries->get('crud_import_writer:list:SomeController');

        $this->assertInstanceOf(
            Registry\CrudControllerImportWriter::class,
            $registry
        );

        // ensure it is cached
        $this->assertSame($registry, $registries->get('crud_import_writer:list:SomeController'));
    }
    
    public function testHasReturnsTrueForReprocessReader(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertTrue($registries->has('reprocess.reader'));
    }
    
    public function testGetCreatesReprocessReaderRegistry(): void
    {
        $container = new Container();

        // You must register dependencies for autowiring:
        $container->set(
            JobRepositoryInterface::class,
            new JobStorageRepository(
                storage: new InMemoryStorage([]),
                table: 'jobs',
            )
        );
        
        $container->set(
            JobResultRepositoryInterface::class,
            new JobResultStorageRepository(
                storage: new InMemoryStorage([]),
                table: 'jobs_results',
            )
        );

        $registries = new Registries($container);

        $registry = $registries->get('reprocess.reader');

        $this->assertInstanceOf(
            Registry\ReprocessJobResultsReader::class,
            $registry
        );

        // ensure it is cached
        $this->assertSame($registry, $registries->get('reprocess.reader'));
    }

    public function testGetThrowsIfRegistryNotFound(): void
    {
        $this->expectException(RegistryNotFoundException::class);

        $container = new Container();
        $registries = new Registries($container);

        $registries->get('missing.registry');
    }
    
    public function testGetReaderCreatesCrudReaderRegistry(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registry = $registries->getReader('crud_export_reader:list:SomeController');

        $this->assertInstanceOf(
            Registry\CrudControllerExportReader::class,
            $registry
        );

        // Intersection type checks
        $this->assertInstanceOf(RegistryInterface::class, $registry);
        $this->assertInstanceOf(RegistryReaderInterface::class, $registry);

        // ensure it is cached
        $this->assertSame(
            $registry,
            $registries->getReader('crud_export_reader:list:SomeController')
        );
    }
    
    public function testGetReaderThrowsIfNotReaderRegistry(): void
    {
        $this->expectException(RegistryNotFoundException::class);

        $container = new Container();
        $registries = new Registries($container);

        // Add a writer registry
        $registries->add(
            'crud_import_writer:list:SomeController',
            new Registry\CrudControllerImportWriter(SomeController::class)
        );

        // Should throw because it's not a reader registry
        $registries->getReader('crud_import_writer:list:SomeController');
    }
    
    public function testGetReaderThrowsIfRegistryNotFound(): void
    {
        $this->expectException(RegistryNotFoundException::class);

        $container = new Container();
        $registries = new Registries($container);

        $registries->getReader('missing.reader');
    }

    public function testGetWriterCreatesCrudWriterRegistry(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registry = $registries->getWriter('crud_import_writer:list:SomeController');

        $this->assertInstanceOf(
            Registry\CrudControllerImportWriter::class,
            $registry
        );

        // Intersection type checks
        $this->assertInstanceOf(RegistryInterface::class, $registry);
        $this->assertInstanceOf(RegistryWriterInterface::class, $registry);

        // ensure it is cached
        $this->assertSame(
            $registry,
            $registries->getWriter('crud_import_writer:list:SomeController')
        );
    }
    
    public function testGetWriterThrowsIfNotWriterRegistry(): void
    {
        $this->expectException(RegistryNotFoundException::class);

        $container = new Container();
        $registries = new Registries($container);

        // Add a reader registry
        $registries->add(
            'crud_export_reader:list:SomeController',
            new Registry\CrudControllerExportReader(SomeController::class)
        );

        // Should throw because it's not a writer registry
        $registries->getWriter('crud_export_reader:list:SomeController');
    }
    
    public function testGetWriterThrowsIfRegistryNotFound(): void
    {
        $this->expectException(RegistryNotFoundException::class);

        $container = new Container();
        $registries = new Registries($container);

        $registries->getWriter('missing.writer');
    }

    public function testFirstReturnsRegistry(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $reader = new Registry\JsonFileUploadReader();
        $registries->add('r1', $reader);

        $this->assertSame($reader, $registries->first());
    }

    public function testFirstReturnsNullIfEmpty(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertNull($registries->first());
    }

    public function testFirstIdReturnsNullIfEmpty(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $this->assertNull($registries->firstId());
    }

    public function testFirstIdReturnsFirstKey(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registries->add('a', new Registry\JsonFileUploadReader());
        $registries->add('b', new Registry\JsonFileStorageWriter());

        $this->assertSame('a', $registries->firstId());
    }

    public function testFilter(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registries->add('r1', new Registry\JsonFileUploadReader());
        $registries->add('w1', new Registry\JsonFileStorageWriter());

        $filtered = $registries->filter(
            fn(RegistryInterface $r) => $r instanceof Registry\JsonFileStorageWriter
        );
        
        $this->assertFalse($registries === $filtered);
        $this->assertCount(1, $filtered->all());
        $this->assertArrayHasKey('w1', $filtered->all());
    }

    public function testReaders(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registries->add('r1', new Registry\JsonFileUploadReader());
        $registries->add('w1', new Registry\JsonFileStorageWriter());

        $readers = $registries->readers();
        
        $this->assertFalse($registries === $readers);
        $this->assertCount(1, $readers->all());
        $this->assertArrayHasKey('r1', $readers->all());
    }

    public function testWriters(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registries->add('r1', new Registry\JsonFileUploadReader());
        $registries->add('w1', new Registry\JsonFileStorageWriter());

        $writers = $registries->writers();
        
        $this->assertFalse($registries === $writers);
        $this->assertCount(1, $writers->all());
        $this->assertArrayHasKey('w1', $writers->all());
    }

    public function testNames(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registries->add('r1', new Registry\JsonFileUploadReader(name: 'foo'));
        $registries->add('w1', new Registry\JsonFileStorageWriter(name: 'bar'));

        $names = $registries->names();

        $this->assertSame([
            'r1' => 'foo',
            'w1' => 'bar',
        ], $names);
    }

    public function testAll(): void
    {
        $container = new Container();
        $registries = new Registries($container);

        $registries->add('r1', new Registry\JsonFileUploadReader());
        $registries->add('w1', new Registry\JsonFileStorageWriter());

        $all = $registries->all();

        $this->assertCount(2, $all);
        $this->assertArrayHasKey('r1', $all);
        $this->assertArrayHasKey('w1', $all);
    }
}