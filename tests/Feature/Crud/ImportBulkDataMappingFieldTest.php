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

namespace Tobento\App\ImportExport\Test\Feature\Crud;

use Tobento\App\AppInterface;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Input\Input;
use Tobento\App\ImportExport\Crud\ImportBulkDataMappingField;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Test\Support\IterableReaderRegistry;
use Tobento\Service\ReadWrite\Writer\RepositoryWriter;
use Tobento\Service\Repository\NullRepository;
use Tobento\Service\View\ViewInterface;

class ImportBulkDataMappingFieldTest extends \Tobento\App\Testing\TestCase
{
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        return $app;
    }
    
    public function testRenderCollapsesReaderColumns(): void
    {
        $app = $this->bootingApp();

        $writer = new RepositoryWriter(
            repository: new NullRepository(),
            idName: 'id',
            columns: ['id', 'image.src', 'image.alt'],
        );

        $field = new ImportBulkDataMappingField(
            name: 'mapping',
            writer: $writer,
        );

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'mapping' => [],
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add(
            id: 'iterable.reader',
            registry: new IterableReaderRegistry([
                ['image.src' => 'foo', 'image.alt' => 'bar', 'sku' => '123'],
            ]),
        );

        $field->processRender(
            action: new Action\Create(),
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        // Collapsed key MUST appear
        $this->assertStringContainsString('image - {&quot;src&quot;:&quot;foo&quot;,&quot;alt&quot;:&quot;bar&quot;}', $html);

        // sku remains unchanged
        $this->assertStringContainsString('sku - 123', $html);

        // Dotted keys MUST NOT appear
        $this->assertStringNotContainsString('image.src - foo', $html);
        $this->assertStringNotContainsString('image.alt - bar', $html);
    }
    
    public function testRenderSelectsStoredMappings(): void
    {
        $app = $this->bootingApp();

        $writer = new RepositoryWriter(
            repository: new NullRepository(),
            idName: 'id',
            columns: ['id', 'title'],
        );

        $field = new ImportBulkDataMappingField(
            name: 'mapping',
            writer: $writer,
        );

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'mapping' => [
                'writers' => ['title'],
                'readers' => ['title' => 'title'],
            ],
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add(
            id: 'iterable.reader',
            registry: new IterableReaderRegistry([
                ['title' => 'Foo'],
            ]),
        );

        $field->processRender(
            action: new Action\Edit(),
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        $this->assertStringContainsString('value="title" checked', $html);
        $this->assertStringContainsString('value="title" selected', $html);
    }
    
    public function testSaveRemovesInvalidWriterKeys(): void
    {
        $app = $this->bootingApp();

        $writer = new RepositoryWriter(
            repository: new NullRepository(),
            idName: 'id',
            columns: ['id', 'title'],
        );

        $field = new ImportBulkDataMappingField(
            name: 'mapping',
            writer: $writer,
        );

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
        ]);
        
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => [
                'writers' => ['invalid', 'title'],
                'readers' => ['title' => 'title'],
            ],
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add(
            id: 'iterable.reader',
            registry: new IterableReaderRegistry([
                ['title' => 'Foo'],
            ]),
        );

        $field->processSave(
            action: new Action\Store(),
            field: $field,
            input: $input,
            registries: $registries,
            container: $app->container(),
        );

        $mapping = $input->get('mapping');

        $this->assertSame(['title'], $mapping['writers']);
    }
    
    public function testSaveRemovesInvalidReaderKeys(): void
    {
        $app = $this->bootingApp();

        $writer = new RepositoryWriter(
            repository: new NullRepository(),
            idName: 'id',
            columns: ['id', 'title'],
        );

        $field = new ImportBulkDataMappingField(
            name: 'mapping',
            writer: $writer,
        );

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
        ]);
        
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => [
                'writers' => ['title'],
                'readers' => ['title' => 'invalid'],
            ],
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add(
            id: 'iterable.reader',
            registry: new IterableReaderRegistry([
                ['title' => 'Foo'],
            ]),
        );

        $field->processSave(
            action: new Action\Store(),
            field: $field,
            input: $input,
            registries: $registries,
            container: $app->container(),
        );

        $mapping = $input->get('mapping');

        $this->assertSame([], $mapping['readers']);
    }
}