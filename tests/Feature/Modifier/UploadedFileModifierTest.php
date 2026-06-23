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

namespace Tobento\App\ImportExport\Test\Feature\Modifier;

use Psr\Http\Message\UploadedFileInterface;
use Tobento\App\AppInterface;
use Tobento\App\ImportExport\Modifier\UploadedFileModifier;
use Tobento\App\Testing\TestCase;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Writer\NullWriter;
use Tobento\Service\ReadWrite\Row\Row;

class UploadedFileModifierTest extends TestCase
{
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');

        $app->boot(\Tobento\App\ImportExport\Test\App\Boot\Resources::class);
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);

        return $app;
    }

    private function reader(): IterableReader
    {
        return new IterableReader([]);
    }

    private function writer(): NullWriter
    {
        return new NullWriter();
    }

    /* -------------------------------------------------------------
     * REMOTE URL
     * ------------------------------------------------------------- */

    public function testRemoteUrlIsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['image'], $app->container());

        $row = new Row(1, [
            'image' => 'https://docs.tobento.ch/favicon.ico',
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['image']
        );
    }

    /* -------------------------------------------------------------
     * DATA URI
     * ------------------------------------------------------------- */

    public function testDataUriIsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['image'], $app->container());

        $row = new Row(1, [
            'image' => 'data:text/plain;base64,'.base64_encode('hello'),
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['image']
        );
    }

    /* -------------------------------------------------------------
     * RAW BASE64
     * ------------------------------------------------------------- */

    public function testRawBase64IsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['image'], $app->container());

        $row = new Row(1, [
            'image' => base64_encode('hello'),
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['image']
        );
    }

    /* -------------------------------------------------------------
     * FILE FIELD (['src' => ...])
     * ------------------------------------------------------------- */

    public function testFileArrayIsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['image'], $app->container());

        $row = new Row(1, [
            'image' => ['src' => 'https://docs.tobento.ch/favicon.ico'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['image']['src']
        );
    }

    /* -------------------------------------------------------------
     * TRANSLATABLE FILE FIELD
     * ------------------------------------------------------------- */

    public function testTranslatableFileFieldIsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['image'], $app->container());

        $row = new Row(1, [
            'image' => [
                'src' => [
                    'en' => 'https://docs.tobento.ch/favicon.ico',
                    'de' => 'https://docs.tobento.ch/favicon.ico',
                ],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['image']['src']['en']
        );

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['image']['src']['de']
        );
    }

    /* -------------------------------------------------------------
     * FILES FIELD (ARRAY OF FILE ENTRIES)
     * ------------------------------------------------------------- */

    public function testFilesArrayIsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['gallery'], $app->container());

        $row = new Row(1, [
            'gallery' => [
                ['src' => 'https://docs.tobento.ch/favicon.ico'],
                ['src' => 'https://docs.tobento.ch/favicon.ico'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['gallery'][0]['src']
        );

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['gallery'][1]['src']
        );
    }

    /* -------------------------------------------------------------
     * MULTILINGUAL MAP
     * ------------------------------------------------------------- */

    public function testMultilingualMapIsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['manual'], $app->container());

        $row = new Row(1, [
            'manual' => [
                'en' => 'https://docs.tobento.ch/favicon.ico',
                'de' => 'https://docs.tobento.ch/favicon.ico',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['manual']['en']
        );

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['manual']['de']
        );
    }

    /* -------------------------------------------------------------
     * DOT-NOTATION
     * ------------------------------------------------------------- */

    public function testDotNotationFieldIsConverted(): void
    {
        $app = $this->bootingApp();

        $modifier = new UploadedFileModifier(['meta.image'], $app->container());

        $row = new Row(1, [
            'meta' => [
                'image' => 'https://docs.tobento.ch/favicon.ico',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertInstanceOf(
            UploadedFileInterface::class,
            $modified->all()['meta']['image']
        );
    }
}