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
 
namespace Tobento\App\ImportExport\Modifier;

use Psr\Container\ContainerInterface;
use Tobento\Service\Dater\Dater;
use Tobento\Service\FileStorage\FileNotFoundException;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Exception\ModifyException;
use Tobento\Service\ReadWrite\ModifierInterface;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\Language\LanguagesInterface;
use Tobento\Service\Routing\RouterInterface;
use Tobento\Service\Support\HtmlString;
use Tobento\Service\Support\Str;

class ImageHtmlModifier implements ModifierInterface
{
    /**
     * Create a new instance.
     *
     * @param string $mode 'raw', 'single', 'all-in-one', 'split'
     * @param array<int, string> $selectedLanguages
     * @param LanguagesInterface $languages
     * @param null|int $imgWidth
     * @param null|int $imgHeight
     * @param ContainerInterface $container
     */
    public function __construct(
        protected string $mode,
        protected array $selectedLanguages,
        protected LanguagesInterface $languages,
        protected null|int $imgWidth,
        protected null|int $imgHeight,
        protected ContainerInterface $container,
    ) {
        if ($this->imgWidth !== null) {
            if ($this->imgWidth < 10) {
                $this->imgWidth = 10;
            } elseif ($this->imgWidth > 2000) {
                $this->imgWidth = 2000;
            }
        }

        if ($this->imgHeight !== null) {
            if ($this->imgHeight < 10) {
                $this->imgHeight = 10;
            } elseif ($this->imgHeight > 2000) {
                $this->imgHeight = 2000;
            }
        }
    }
    
    /**
     * Returns the modified row.
     *
     * @param RowInterface $row
     * @param ReaderInterface $reader
     * @param WriterInterface $writer
     * @return RowInterface
     * @throws ModifyException
     */
    public function modify(RowInterface $row, ReaderInterface $reader, WriterInterface $writer): RowInterface
    {
        $attributes = [];

        foreach ($row->all() as $key => $value) {
            $attributes[$key] = $this->resolveImage($value);
        }

        return new Row($row->key(), $attributes);
    }

    protected function resolveImage(mixed $value): mixed
    {
        // files field: array of file entries
        if (is_array($value) && isset($value[0]) && is_array($value[0])) {
            return $this->resolveFilesArray($value);
        }

        // single storage file field: ['src' => ..., 'storage' => ...]
        if (is_array($value) && isset($value['src'])) {
            return $this->resolveCrudFile($value);
        }

        // plain multilingual map (no storage info)
        if (is_array($value)) {
            return $this->resolveMultilingualImageMap($value);
        }

        // plain string path
        if (is_string($value) && $this->isImagePath($value)) {
            return $this->toHtmlImage($value);
        }

        return $value;
    }

    protected function resolveFilesArray(array $files): null|array|HtmlString
    {
        $images = [];

        foreach ($files as $file) {
            
            if (!is_array($file) || !isset($file['src'])) {
                return $files;
            }

            $img = $this->resolveCrudFile($file);

            if ($img instanceof HtmlString) {
                $images[] = (string)$img;
            }
        }

        if (empty($images)) {
            return $files;
        }

        return new HtmlString(implode('', $images));
    }

    protected function resolveCrudFile(array $file): null|array|HtmlString
    {
        $src = $file['src'] ?? null;
        $storage = $file['storage'] ?? 'uploads-public';

        // multilingual src
        if (is_array($src)) {
            return $this->resolveCrudMultilingualFile($src, $storage);
        }

        if (!is_string($src) || $src === '') {
            return $file;
        }

        if ($img = $this->resolveStorageImage($storage, $src)) {
            return $img;
        }
        
        return $file;
    }

    protected function resolveCrudMultilingualFile(array $map, string $storage): null|array|HtmlString
    {
        $defaultLang = $this->selectedLanguages[0] ?? $this->languages->default();

        // single-image modes
        if (in_array($this->mode, ['raw', 'single'], true)) {
            $path = $map[$defaultLang] ?? reset($map);

            if (!is_string($path) || $path === '') {
                return $map;
            }

            return $this->resolveStorageImage($storage, $path);
        }

        // multi-image modes: all-in-one and split
        $imgs = [];

        foreach ($map as $locale => $path) {
            if (!in_array($locale, $this->selectedLanguages, true)) {
                continue;
            }
            
            if (!is_string($path) || $path === '') {
                continue;
            }
            
            if ($img = $this->resolveStorageImage($storage, $path)) {
                $imgs[] = $img;
            }            
        }

        if (empty($imgs)) {
            return $map;
        }

        return new HtmlString(implode('', $imgs));
    }

    protected function resolveMultilingualImageMap(array $map): mixed
    {
        $defaultLang = $this->selectedLanguages[0] ?? $this->languages->default();
        
        // single-image modes
        if (in_array($this->mode, ['raw', 'single'], true)) {
            if (!isset($map[$defaultLang])) {
                
                $path = reset($map);
                
                if (!is_string($path)) {
                    return $map;
                }

                if (!$this->isImagePath($path)) {
                    return $map;
                }
                
                return $this->toHtmlImage($path);
            }
            
            $path = $map[$defaultLang];

            if (!is_string($path)) {
                return $map;
            }
            
            if (!$this->isImagePath($path)) {
                return $map;
            }

            return $this->toHtmlImage($path);
        }

        // multi-image modes: all-in-one and split
        $imgs = [];

        foreach ($map as $locale => $path) {
            if (!in_array($locale, $this->selectedLanguages, true)) {
                continue;
            }
            
            if (!is_string($path)) {
                continue;
            }
            
            if (!$this->isImagePath($path)) {
                continue;
            }
            
            $imgs[] = (string)$this->toHtmlImage($path);
        }

        if (empty($imgs)) {
            return $map;
        }

        return new HtmlString(implode('', $imgs));
    }

    protected function resolveStorageImage(string $storageName, string $path): null|HtmlString
    {
        $router = $this->container->get(RouterInterface::class);
        $storages = $this->container->get(StoragesInterface::class);
        
        if (!$storages->has($storageName)) {
            return null;
        }

        $storage = $storages->get($storageName);

        try {
            $file = $storage->with('width', 'height')->file(path: $path);
        } catch (FileNotFoundException $e) {
            return null;
        }
        
        if (! $file->isHtmlImage()) {
            return null;
        }

        if (is_null($file->width()) || is_null($file->height())) {
            return null;
        }
        
        if ($storage->isPublic()) {
            $path = (string) $router->url('media.file.display', [
                'storage' => $storageName,
                'path' => $path,
            ]);
            
            return $this->toHtmlImage($path, $file->width(), $file->height());
        }

        $path = (string) $router->url('media.file.display.signed', [
            'storage' => $storageName,
            'path' => $path,
        ])->sign(new Dater()->addMinutes(5));
        
        return $this->toHtmlImage($path, $file->width(), $file->height());
    }
    
    protected function isImagePath(string $value): bool
    {
        // Must be an absolute URL
        if (!str_starts_with($value, 'http://') && !str_starts_with($value, 'https://')) {
            return false;
        }

        // Must end with a valid image extension
        return preg_match('/\.(jpg|jpeg|png|webp|gif)(\?.*)?(#.*)?$/i', $value) === 1;
    }

    protected function toHtmlImage(
        string $path,
        null|int $origWidth = null,
        null|int $origHeight = null
    ): HtmlString {
        $maxW = $this->imgWidth;
        $maxH = $this->imgHeight;

        // If no original size is known (multilingual images)
        if ($origWidth === null || $origHeight === null) {
            // Use width only - keep proportions
            return new HtmlString(
                sprintf(
                    '<img src="%s" alt="%s" width="%d">',
                    Str::esc($path),
                    Str::esc(pathinfo($path, PATHINFO_FILENAME) ?: ''),
                    $maxW
                )
            );
        }

        // If original size is known (storage images)
        $width = $origWidth;
        $height = $origHeight;

        // Scale down by width
        if ($maxW !== null && $width > $maxW) {
            $ratio = $maxW / $width;
            $width = $maxW;
            $height = (int) round((float)$height * (float)$ratio);
        }

        // Scale down by height
        if ($maxH !== null && $height > $maxH) {
            $ratio = $maxH / $height;
            $height = $maxH;
            $width = (int) round((float)$width * (float)$ratio);
        }

        return new HtmlString(
            sprintf(
                '<img src="%s" alt="%s" width="%d" height="%d">',
                Str::esc($path),
                Str::esc(pathinfo($path, PATHINFO_FILENAME) ?: ''),
                $width,
                $height
            )
        );
    }
}