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

use Psr\Http\Message\StreamInterface;
use Tobento\App\AppInterface;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\Field;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Registry\PdfFileStorageWriter;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\Pdf\PdfGeneratorInterface;
use Tobento\Service\Pdf\PdfInterface;
use Tobento\Service\ReadWrite\Writer\PdfResource;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\App\Testing\TestCase;

class PdfFileStorageWriterTest extends TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;
    use \Tobento\App\Testing\FileStorage\RefreshFileStorages;

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');

        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);

        // Bind a fake PdfGenerator
        $app->container()->set(PdfGeneratorInterface::class, new class implements PdfGeneratorInterface {
            public function name(): string
            {
                return 'test';
            }
            public function generate(PdfInterface $pdf): string
            {
                return 'PDF-DATA';
            }
            public function stream(PdfInterface $pdf): StreamInterface
            {
                throw new \LogicException('unsupported');
            }
        });

        return $app;
    }

    public function testConfigureFieldsMethod()
    {
        $app = $this->bootingApp();

        $action = new Action\Create();
        $action->setContainer($app->container());

        $writer = new PdfFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $fields = Field\Fields::fromIterable(
            $writer->configureFields($action)
        );

        $this->assertSame([
            'writer.filename',
            'writer.template_name',
            'writer.title',
            'writer.show_title',
            'writer.description',
            'writer.render_images',
            'writer.image_width',
            'writer.image_height',
            'writer.paper',
            'writer.orientation',
            'writer.margin',
            'writer.dpi',
            'writer.pagination_format',
            'writer.compression',
            'writer.password',
            'writer.file_output_mode',
            'writer.signed_url_expires_in',
            'writer.language_mode',
            'writer.languages',
        ], $fields->getNames());
    }

    public function testCreateWriterCreatesPdfResource()
    {
        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);
        $storages->get('uploads-private')->write('exports/dummy.txt', 'x');

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'pdf.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'writer' => [
                'title' => 'My PDF',
                'paper' => 'A4',
                'orientation' => 'portrait',
                'margin' => '10',
                'dpi' => '300',
                'compression' => '6',
                'pagination_format' => 'none',
            ],
        ]);

        $writer = new PdfFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $result = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(PdfResource::class, $result);
    }

    public function testCreateWriterThrowsIfStorageMissing()
    {
        $this->expectException(WriterCreateException::class);

        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'pdf.file.storage.writer',
            'reader_id' => 'csv.file.reader',
        ]);

        $writer = new PdfFileStorageWriter(
            storageName: 'non-existing-storage',
            storageFolder: 'exports'
        );

        $writer->createWriter($app->container(), $job);
    }

    public function testCreateWriterUsesCustomTemplateWhenMapped()
    {
        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);
        $storages->get('uploads-private')->write('exports/dummy.txt', 'x');

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'pdf.file.storage.writer',
            'reader_id' => 'my.custom.reader',
            'writer' => [],
        ]);

        $writer = new PdfFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        )->views([
            'my.custom.reader' => 'custom/template'
        ]);

        $resource = $writer->createWriter($app->container(), $job);

        $this->assertSame('custom/template', $resource->templateName());
    }
    
    public function testCreateWriterUsesSelectedTemplate()
    {
        $app = $this->bootingApp();

        $storages = $app->get(StoragesInterface::class);
        $storages->get('uploads-private')->write('exports/dummy.txt', 'x');

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'pdf.file.storage.writer',
            'reader_id' => 'my.custom.reader',
            'writer' => [
                'template_name' => 'import-export/pdf/export-cards',
            ],
        ]);

        $writer = new PdfFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        )->views([
            'my.custom.reader' => 'custom/template'
        ]);

        $resource = $writer->createWriter($app->container(), $job);

        $this->assertSame('import-export/pdf/export-cards', $resource->templateName());
    }

    public function testCreateModifiersReturnsColumnMap()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'pdf.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'mapping' => [
                'writers' => ['name'],
                'readers' => ['name' => 'name'],
            ],
        ]);

        $writer = new PdfFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $modifiers = $writer->createModifiers($app->container(), $job);

        $this->assertInstanceOf(Modifier\Modifiers::class, $modifiers);

        $all = $modifiers->all();
        $this->assertInstanceOf(Modifier\ColumnMap::class, $all[0]);
    }

    public function testCreateModifiersAddsImageModifierWhenEnabled()
    {
        $app = $this->bootingApp();

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'writer_id' => 'pdf.file.storage.writer',
            'reader_id' => 'csv.file.reader',
            'mapping' => [
                'writers' => ['image'],
                'readers' => ['image' => 'image'],
            ],
            'writer' => [
                'render_images' => '1',
                'image_width' => '100',
                'image_height' => '80',
            ],
        ]);

        $writer = new PdfFileStorageWriter(
            storageName: 'uploads-private',
            storageFolder: 'exports'
        );

        $modifiers = $writer->createModifiers($app->container(), $job);

        $all = $modifiers->all();

        $this->assertInstanceOf(
            \Tobento\App\ImportExport\Modifier\ImageHtmlModifier::class,
            $all[1]
        );
    }
}