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
use Tobento\App\ImportExport\Crud\ExportBulkDataMappingField;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\Service\ReadWrite\Reader\RepositoryReader;
use Tobento\Service\View\ViewInterface;

class ExportBulkDataMappingFieldTest extends \Tobento\App\Testing\TestCase
{
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        return $app;
    }

    private function createRepo(array $items): \Tobento\Service\Repository\ReadRepositoryInterface
    {
        return new class($items) implements \Tobento\Service\Repository\ReadRepositoryInterface {

            public function __construct(private array $items) {}

            public function findById(int|string $id): null|object
            {
                return null;
            }
            
            public function findByIds(int|string ...$ids): iterable
            {
                return [];
            }
            
            public function findOne(array $where = []): null|object
            {
                $key = array_key_first($this->items);
                if (is_null($key)) {
                    return null;
                }
                return (object) $this->items[$key];
            }
            
            public function findAll(array $where = [], array $orderBy = [], null|int|array $limit = null): iterable
            {
                foreach ($this->items as $item) {
                    yield (object) $item;
                }
            }

            public function findColumn(
                string $column,
                null|string $key = null,
                array $where = [],
                array $orderBy = [],
                null|int|array $limit = null
            ): array {
                return null;
            }
            
            public function count(array $where = []): int
            {
                return count($this->items);
            }
        };
    }
    
    public function testRenderDoesNotCollapseReaderColumns(): void
    {
        $app = $this->bootingApp();

        $reader = new RepositoryReader(
            repository: $this->createRepo([
                ['image.src' => 'foo', 'image.alt' => 'bar'],
            ]),
            objectToArray: fn(object $entity): array => (array) $entity,
        );

        $field = new ExportBulkDataMappingField(
            name: 'mapping',
            reader: $reader,
            writerIdName: 'writer_id',
        );

        $entity = new Entity([
            'writer_id' => 'json.file.storage.writer',
            'mapping' => [],
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);
        
        $field->processRender(
            action: new Action\Create(),
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        // Dotted keys MUST appear
        $this->assertStringContainsString('image.src - foo', $html);
        $this->assertStringContainsString('image.alt - bar', $html);

        // Collapsed JSON MUST NOT appear
        $this->assertStringNotContainsString('&quot;src&quot;:&quot;foo&quot;', $html);
    }
    
    public function testRenderAlwaysShowsModeColumn(): void
    {
        $app = $this->bootingApp();

        $reader = new RepositoryReader(
            repository: $this->createRepo([
                ['title' => 'Foo'],
            ]),
            objectToArray: fn(object $entity): array => (array) $entity,
        );

        $field = new ExportBulkDataMappingField(
            name: 'mapping',
            reader: $reader,
            writerIdName: 'writer_id',
        );

        $entity = new Entity([
            'writer_id' => 'json.file.storage.writer',
            'mapping' => [],
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        $field->processRender(
            action: new Action\Create(),
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        $this->assertStringContainsString('Mode', $html);
        $this->assertStringContainsString('data-mode', $html);
    }
    
    public function testRenderSelectsStoredMappings(): void
    {
        $app = $this->bootingApp();

        $reader = new RepositoryReader(
            repository: $this->createRepo([
                ['title' => 'Foo'],
            ]),
            objectToArray: fn(object $entity): array => (array) $entity,
        );

        $field = new ExportBulkDataMappingField(
            name: 'mapping',
            reader: $reader,
            writerIdName: 'writer_id',
        );

        $entity = new Entity([
            'writer_id' => 'json.file.storage.writer',
            'mapping' => [
                'writers' => ['title'],
                'readers' => ['title' => 'title'],
                'modes'   => ['title' => 'raw'],
            ],
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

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
        $this->assertStringContainsString('value="raw" selected', $html);
    }
    
    public function testSaveRemovesInvalidWriterKeys(): void
    {
        $app = $this->bootingApp();

        $reader = new RepositoryReader(
            repository: $this->createRepo([
                ['title' => 'Foo'],
            ]),
            objectToArray: fn(object $entity): array => (array) $entity,
        );

        $field = new ExportBulkDataMappingField(
            name: 'mapping',
            reader: $reader,
            writerIdName: 'writer_id',
        );

        $entity = new Entity([
            'writer_id' => 'json.file.storage.writer',
        ]);

        $input = new Input([
            'mapping' => [
                'writers' => ['invalid', 'title'],
                'readers' => ['title' => 'title'],
                'modes'   => ['title' => 'raw'],
            ],
            'writer_id' => 'json.file.storage.writer',
        ]);

        $registries = $app->get(RegistriesInterface::class);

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

        $reader = new RepositoryReader(
            repository: $this->createRepo([
                ['title' => 'Foo'],
            ]),
            objectToArray: fn(object $entity): array => (array) $entity,
        );

        $field = new ExportBulkDataMappingField(
            name: 'mapping',
            reader: $reader,
            writerIdName: 'writer_id',
        );

        $entity = new Entity([
            'writer_id' => 'json.file.storage.writer',
        ]);

        $input = new Input([
            'mapping' => [
                'writers' => ['title'],
                'readers' => [
                    'title' => 'invalid',
                ],
                'modes' => [],
            ],
            'writer_id' => 'json.file.storage.writer',
        ]);

        $registries = $app->get(RegistriesInterface::class);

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
    
    public function testSaveRemovesInvalidModes(): void
    {
        $app = $this->bootingApp();

        $reader = new RepositoryReader(
            repository: $this->createRepo([
                ['title' => 'Foo'],
            ]),
            objectToArray: fn(object $entity): array => (array) $entity,
        );

        $field = new ExportBulkDataMappingField(
            name: 'mapping',
            reader: $reader,
            writerIdName: 'writer_id',
        );

        $entity = new Entity([
            'writer_id' => 'json.file.storage.writer',
        ]);

        $input = new Input([
            'mapping' => [
                'writers' => ['title'],
                'readers' => ['title' => 'title'],
                'modes'   => ['title' => 'invalid'],
            ],
            'writer_id' => 'json.file.storage.writer',
        ]);

        $registries = $app->get(RegistriesInterface::class);

        $field->processSave(
            action: new Action\Store(),
            field: $field,
            input: $input,
            registries: $registries,
            container: $app->container(),
        );

        $mapping = $input->get('mapping');

        $this->assertSame([], $mapping['modes']);
    }
}