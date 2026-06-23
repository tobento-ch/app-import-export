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

use Tobento\App\AppInterface;
use Tobento\App\ImportExport\Modifier\FileExportModifier;
use Tobento\App\Testing\TestCase;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Writer\NullWriter;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\Routing\RouterInterface;

class FileExportModifierTest extends TestCase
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
     * RAW MODE
     * ------------------------------------------------------------- */

    public function testRawModeReturnsOriginalPath(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);
        
        $app = $this->bootingApp();

        $modifier = new FileExportModifier(
            outputMode: 'raw',
            signedUrlsExpiresInMinutes: 60,
            container: $app->container(),
        );

        $row = new Row(1, [
            'file' => [
                'src' => 'image.jpg',
                'storage' => 'uploads-public',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            'image.jpg',
            $modified->all()['file']['src']
        );
    }

    /* -------------------------------------------------------------
     * URL MODE — PUBLIC STORAGE
     * ------------------------------------------------------------- */

    public function testUrlModeResolvesPublicStorageFile(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);

        $app = $this->bootingApp();

        $modifier = new FileExportModifier(
            outputMode: 'url',
            signedUrlsExpiresInMinutes: 60,
            container: $app->container(),
        );

        $row = new Row(1, [
            'file' => [
                'src' => 'image.jpg',
                'storage' => 'uploads-public',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $url = $modified->all()['file']['src'];

        $this->assertStringContainsString('http://localhost/media/file/uploads-public/image.jpg', $url);
    }

    /* -------------------------------------------------------------
     * URL MODE — PRIVATE STORAGE (SIGNED URL)
     * ------------------------------------------------------------- */

    public function testUrlModeResolvesPrivateStorageSignedUrl(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-private'],
            ),
        ]);

        $app = $this->bootingApp();

        $modifier = new FileExportModifier(
            outputMode: 'url',
            signedUrlsExpiresInMinutes: 60,
            container: $app->container(),
        );

        $row = new Row(1, [
            'file' => [
                'src' => 'image.jpg',
                'storage' => 'uploads-private',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $url = $modified->all()['file']['src'];

        $this->assertStringContainsString('/media/s/file/uploads-private/image.jpg', $url);
    }

    /* -------------------------------------------------------------
     * BASE64 MODE
     * ------------------------------------------------------------- */

    public function testBase64ModeEmbedsFileContent(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);

        $app = $this->bootingApp();

        $modifier = new FileExportModifier(
            outputMode: 'base64',
            signedUrlsExpiresInMinutes: 60,
            container: $app->container(),
        );

        $row = new Row(1, [
            'file' => [
                'src' => 'image.jpg',
                'storage' => 'uploads-public',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $src = $modified->all()['file']['src'];

        $this->assertStringStartsWith('data:', $src);
        $this->assertStringContainsString('base64,', $src);
    }

    /* -------------------------------------------------------------
     * MULTILINGUAL FILES
     * ------------------------------------------------------------- */

    public function testMultilingualFileSrcResolvesEachLocale(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);

        $app = $this->bootingApp();

        $modifier = new FileExportModifier(
            outputMode: 'url',
            signedUrlsExpiresInMinutes: 60,
            container: $app->container(),
        );

        $row = new Row(1, [
            'file' => [
                'src' => [
                    'en' => 'image.jpg',
                    'de' => 'image.jpg',
                ],
                'storage' => 'uploads-public',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $src = $modified->all()['file']['src'];
        
        $this->assertStringContainsString('http://localhost/media/file/uploads-public/image.jpg', $src['en']);
        $this->assertStringContainsString('http://localhost/media/file/uploads-public/image.jpg', $src['de']);
    }

    /* -------------------------------------------------------------
     * ARRAY OF FILES
     * ------------------------------------------------------------- */

    public function testArrayOfFilesResolvesEachEntry(): void
    {
        $this->fakeConfig()->with('media.features', [
            new \Tobento\App\Media\Feature\FileDisplay(
                supportedStorages: ['uploads-public'],
            ),
        ]);

        $app = $this->bootingApp();

        $modifier = new FileExportModifier(
            outputMode: 'url',
            signedUrlsExpiresInMinutes: 60,
            container: $app->container(),
        );

        $row = new Row(1, [
            'gallery' => [
                ['src' => 'image.jpg', 'storage' => 'uploads-public'],
                ['src' => 'image.jpg', 'storage' => 'uploads-public'],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $gallery = $modified->all()['gallery'];

        $this->assertCount(2, $gallery);
        $this->assertStringContainsString('http://localhost/media/file/uploads-public/image.jpg', $gallery[0]['src']);
        $this->assertStringContainsString('http://localhost/media/file/uploads-public/image.jpg', $gallery[1]['src']);
    }
}