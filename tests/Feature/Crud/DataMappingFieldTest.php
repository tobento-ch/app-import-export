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
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Input\Input;
use Tobento\App\ImportExport\Crud\DataMappingField;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Registry;
use Tobento\App\ImportExport\Test\Support\NullWriterRegistry;
use Tobento\App\ImportExport\Test\Support\IterableReaderRegistry;
use Tobento\Service\View\ViewInterface;

class DataMappingFieldTest extends \Tobento\App\Testing\TestCase
{
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        return $app;
    }

    public function testSavesMappingCorrectly(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $input = new Input([
            'mapping' => [
                'writers' => ['image'],
                'readers' => ['image' => 'image.src'],
            ],
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add(
            id: 'iterable.reader',
            registry: new IterableReaderRegistry([
                ['image.src' => 'foo', 'image.alt' => 'bar', 'sku' => '123'],
            ]),
        );

        $field->setEntity($entity);
        
        $field->processSave(
            field: $field,
            input: $input,
            registries: $registries,
            container: $app->container(),
        );

        $this->assertSame([
            'writers' => ['image'],
            'readers' => ['image' => 'image.src'],
            'modes' => [],
        ], $input->get('mapping'));
    }
    
    public function testSaveDoesNothingWhenFieldMissing(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([]); // no mapping key

        $registries = $app->get(RegistriesInterface::class);

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertFalse($input->has('mapping'));
    }
    
    public function testSaveDeletesMappingWhenReaderRegistryMissing(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'missing.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['image'], 'readers' => ['image' => 'image.src']]
        ]);

        $registries = $app->get(RegistriesInterface::class);

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertFalse($input->has('mapping'));
    }
    
    public function testSaveDeletesMappingWhenWriterRegistryMissing(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'missing.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['image'], 'readers' => ['image' => 'image.src']]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertFalse($input->has('mapping'));
    }
    
    public function testSaveUsesWriterColumnsWhenAvailable(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['image'], 'readers' => ['image' => 'image.src']]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['image'], $input->get('mapping.writers'));
    }
    
    public function testSaveFallsBackToReaderColumnsWhenWriterColumnsEmpty(): void
    {
        $app = $this->bootingApp();

        // Fake writer registry with empty columns
        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo', 'sku' => '123']
        ]));

        $registries->add('null.writer', new NullWriterRegistry());

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'null.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['image.src'], 'readers' => ['image.src' => 'image.src']]
        ]);

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['image.src'], $input->get('mapping.writers'));
    }
    
    public function testSaveKeepsValidWriterKeys(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['image'], 'readers' => []]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['image'], $input->get('mapping.writers'));
    }
    
    public function testSaveRemovesInvalidWriterKeys(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['invalid'], 'readers' => []]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame([], $input->get('mapping.writers'));
    }
    
    public function testSaveKeepsValidReaderKeys(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['image'], 'readers' => ['image' => 'image.src']]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['image' => 'image.src'], $input->get('mapping.readers'));
    }
    
    public function testSaveRemovesInvalidReaderKeys(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['image'], 'readers' => ['image' => 'invalid']]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame([], $input->get('mapping.readers'));
    }
    
    public function testSaveRemovesReaderMappingWhenWriterKeyInvalid(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => ['invalid'], 'readers' => ['invalid' => 'image.src']]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame([], $input->get('mapping.readers'));
    }
    
    public function testSaveKeepsValidModes(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => [
                'writers' => ['image'],
                'readers' => ['image' => 'image.src'],
                'modes' => ['image' => 'raw']
            ]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['image' => 'raw'], $input->get('mapping.modes'));
    }
    
    public function testSaveRemovesInvalidModes(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => [
                'writers' => ['image'],
                'readers' => ['image' => 'image.src'],
                'modes' => ['image' => 'invalid']
            ]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame([], $input->get('mapping.modes'));
    }
    
    public function testSaveIgnoresModesForImportJobs(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'jobs',
        ]);

        $field->setEntity($entity);

        $input = new Input([
            'mapping' => [
                'writers' => ['name'],
                'readers' => ['name' => 'title'],
                'modes'   => ['name' => 'raw'], // should be ignored
            ],
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('jobs', new Registry\RepositoryWriter(
            repository: \Tobento\App\ImportExport\Repo\JobRepositoryInterface::class,
            idName: 'id',
            withFields: ['name'],
        ));

        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['title' => 'foo'],
            ])
        );

        $field->processSave(
            field: $field,
            input: $input,
            registries: $registries,
            container: $app->container(),
        );

        $this->assertSame([
            'writers' => ['name'],
            'readers' => ['name' => 'title'],
            'modes'   => [], // modes removed
        ], $input->get('mapping'));
    }
    
    public function testSaveAlwaysOutputsWritersReadersModesKeys(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input(['mapping' => []]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['writers' => [], 'readers' => [], 'modes' => []], $input->get('mapping'));
    }
    
    public function testSaveProducesEmptyArraysWhenInputEmpty(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => ['writers' => [], 'readers' => [], 'modes' => []]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['writers' => [], 'readers' => [], 'modes' => []], $input->get('mapping'));
    }
    
    public function testSaveStoresFullValidMapping(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => [
                'writers' => ['image'],
                'readers' => ['image' => 'image.src'],
                'modes' => ['image' => 'raw']
            ]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame([
            'writers' => ['image'],
            'readers' => ['image' => 'image.src'],
            'modes' => ['image' => 'raw'],
        ], $input->get('mapping'));
    }
    
    public function testSaveRemovesEverythingWhenAllInvalid(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();
        $entity = new Entity(['reader_id' => 'iterable.reader', 'writer_id' => 'json.file.storage.writer']);
        $field->setEntity($entity);

        $input = new Input([
            'mapping' => [
                'writers' => ['invalid'],
                'readers' => ['invalid' => 'invalid'],
                'modes' => ['invalid' => 'invalid']
            ]
        ]);

        $registries = $app->get(RegistriesInterface::class);
        $registries->add('iterable.reader', new IterableReaderRegistry([
            ['image.src' => 'foo']
        ]));

        $field->processSave($field, $input, $registries, $app->container());

        $this->assertSame(['writers' => [], 'readers' => [], 'modes' => []], $input->get('mapping'));
    }
    
    public function testRenderDoesNothingWhenReaderRegistryMissing(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'missing.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        // Only writer registry exists
        $registries->add(
            'json.file.storage.writer',
            new NullWriterRegistry()
        );

        // Run render
        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        // No HTML should be added
        $this->assertSame('', $field->render());
    }
    
    public function testRenderDoesNothingWhenWriterRegistryMissing(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'missing.writer',
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        // Only reader registry exists
        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['title' => 'foo'],
            ])
        );

        // Run render
        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        // No HTML should be added
        $this->assertSame('', $field->render());
    }
    
    public function testRenderBuildsTableForExportWriter(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'export.writer',
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        // Reader registry
        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['title' => 'Foo'],
            ])
        );

        // Export writer registry
        $registries->add(
            'export.writer',
            new NullWriterRegistry()
        );

        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        $this->assertStringContainsString('data-mapping-table', $html);
        $this->assertStringContainsString('name', $html);
        $this->assertStringContainsString('Mode', $html); // export only
    }

    public function testRenderBuildsTableForImportWriter(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'jobs',
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        // Reader registry
        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['title' => 'Foo'],
            ])
        );

        // Import writer registry
        $registries->add('jobs', new Registry\RepositoryWriter(
            repository: \Tobento\App\ImportExport\Repo\JobRepositoryInterface::class,
            idName: 'id',
            withFields: ['name'],
        ));

        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        $this->assertStringContainsString('data-mapping-table', $html);
        $this->assertStringContainsString('name', $html);
        $this->assertStringNotContainsString('Mode', $html); // import → no mode column
    }
    
    public function testRenderUsesCollapsedReaderColumnsForImport(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'jobs',
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['image.src' => 'foo', 'image.alt' => 'bar'],
            ])
        );

        $registries->add('jobs', new Registry\RepositoryWriter(
            repository: \Tobento\App\ImportExport\Repo\JobRepositoryInterface::class,
            idName: 'id',
            withFields: ['name'],
        ));

        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        // collapsed key appears
        $this->assertStringContainsString('image -', $html);
    }
    
    public function testRenderUsesPreviewLabels(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'export.writer',
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['title' => 'Foo'],
            ])
        );

        $registries->add(
            'export.writer',
            new NullWriterRegistry()
        );

        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        $this->assertStringContainsString('title - Foo', $html);
    }
    
    public function testRenderSelectsStoredMappings(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'json.file.storage.writer',
            'mapping' => [
                'writers' => ['title'],
                'readers' => ['title' => 'title'],
                'modes'   => ['title' => 'raw'],
            ],
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        // Reader registry
        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['title' => 'Foo'],
            ])
        );

        $field->processRender(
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
    
    public function testRenderCollapsesReaderColumnsForImport(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'jobs', // import writer
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        // Reader with dotted keys
        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['image.src' => 'foo', 'image.alt' => 'bar'],
            ])
        );

        // Writer registry (import type)
        $registries->add('jobs', new Registry\RepositoryWriter(
            repository: \Tobento\App\ImportExport\Repo\JobRepositoryInterface::class,
            idName: 'id',
            withFields: ['name'],
        ));

        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        // Collapsed key appears
        $this->assertStringContainsString('image - {', $html);

        // JSON preview appears
        $this->assertStringContainsString('&quot;src&quot;:&quot;foo&quot;', $html);
        $this->assertStringContainsString('&quot;alt&quot;:&quot;bar&quot;', $html);

        // Original dotted keys must NOT appear
        $this->assertStringNotContainsString('image.src', $html);
        $this->assertStringNotContainsString('image.alt', $html);
    }
    
    public function testRenderDoesNotCollapseReaderColumnsForExport(): void
    {
        $app = $this->bootingApp();

        $field = new DataMappingField();

        $entity = new Entity([
            'reader_id' => 'iterable.reader',
            'writer_id' => 'json.file.storage.writer', // export writer
        ]);

        $field->setEntity($entity);

        $registries = $app->get(RegistriesInterface::class);

        // Reader with dotted keys
        $registries->add(
            'iterable.reader',
            new IterableReaderRegistry([
                ['image.src' => 'foo', 'image.alt' => 'bar'],
            ])
        );

        $field->processRender(
            field: $field,
            view: $app->get(ViewInterface::class),
            registries: $registries,
            container: $app->container(),
        );

        $html = $field->render();

        // Dotted keys MUST appear (no collapsing)
        $this->assertStringContainsString('image.src', $html);
        $this->assertStringContainsString('image.alt', $html);

        // Collapsed key MUST NOT appear
        $this->assertStringNotContainsString('image - {', $html);
        $this->assertStringNotContainsString('image">', $html); // no collapsed option

        // Preview values appear normally
        $this->assertStringContainsString('image.src - foo', $html);
        $this->assertStringContainsString('image.alt - bar', $html);
    }    
}