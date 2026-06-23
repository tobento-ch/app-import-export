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
use Tobento\Service\Routing\RouterInterface;

/**
 * Exports CRUD file fields by converting storage file references into raw paths,
 * public URLs, signed URLs, or base64 data URIs depending on the output mode.
 */
class FileExportModifier implements ModifierInterface
{
    /**
     * Create a new instance.
     *
     * @param string $outputMode 'raw', 'url', 'base64'
     * @param int signedUrlsExpiresInMinutes
     * @param ContainerInterface $container
     */
    public function __construct(
        protected string $outputMode,
        protected int $signedUrlsExpiresInMinutes,
        protected ContainerInterface $container,
    ) {}
    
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
        if ($this->outputMode === 'raw') {
            return $row;
        }
        
        $attributes = [];

        foreach ($row->all() as $key => $value) {
            $attributes[$key] = $this->resolveFile($value);
        }

        return new Row($row->key(), $attributes);
    }

    protected function resolveFile(mixed $value): mixed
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
            return $this->resolveMultilingualFileMap($value);
        }

        // plain string path
        if (is_string($value) && $this->isFilePath($value)) {
            return $value;
        }

        return $value;
    }

    protected function resolveFilesArray(array $files): null|array|string
    {
        $resolved = [];

        foreach ($files as $file) {
            
            if (!is_array($file) || !isset($file['src'])) {
                return $files;
            }

            $resolved[] = $this->resolveCrudFile($file);
        }

        if (empty($resolved)) {
            return $files;
        }

        return $resolved;
    }

    protected function resolveCrudFile(array $file): null|array|string
    {
        $src = $file['src'] ?? null;
        $storage = $file['storage'] ?? 'uploads-public';

        // multilingual src
        if (is_array($src)) {
            $file['src'] = $this->resolveCrudMultilingualFile($src, $storage);
            return $file;
        }

        if (!is_string($src) || $src === '') {
            return $file;
        }

        if ($path = $this->resolveStorageFile($storage, $src)) {
            $file['src'] = $path;
            return $file;
        }
        
        return $file;
    }

    protected function resolveCrudMultilingualFile(array $map, string $storage): array
    {
        $resolved = [];

        foreach ($map as $locale => $path) {

            // keep invalid or empty paths as-is
            if (!is_string($path) || $path === '') {
                $resolved[$locale] = $path;
                continue;
            }

            // resolve storage file
            $resolved[$locale] = $this->resolveStorageFile($storage, $path) ?? $path;
        }

        return $resolved;
    }

    protected function resolveMultilingualFileMap(array $map): array
    {
        $resolved = [];

        foreach ($map as $locale => $path) {

            // keep invalid or non-file values as-is
            if (!is_string($path) || !$this->isFilePath($path)) {
                $resolved[$locale] = $path;
                continue;
            }

            // resolve file path (no storage, so return as-is)
            $resolved[$locale] = $path;
        }

        return $resolved;
    }

    protected function resolveStorageFile(string $storageName, string $path): null|string
    {
        $router = $this->container->get(RouterInterface::class);
        $storages = $this->container->get(StoragesInterface::class);
        
        if (!$storages->has($storageName)) {
            return null;
        }

        $storage = $storages->get($storageName);
        
        // Output Mode (url, base64)
        if ($this->outputMode === 'base64') {
            
            try {
                $file = $storage->with('stream', 'mimeType')->file(path: $path);
            } catch (FileNotFoundException $e) {
                return null;
            }
            
            $content = $file->content();
            
            if (is_null($content)) {
                return null;
            }
            
            $mime = $file->mimeType() ?? 'application/octet-stream';
            
            return sprintf('data:%s;base64,%s', $mime, base64_encode($content));
        }
        
        try {
            $storage->file(path: $path);
        } catch (FileNotFoundException $e) {
            return null;
        }
        
        if ($storage->isPublic()) {
            $path = (string) $router->url('media.file.display', [
                'storage' => $storageName,
                'path' => $path,
            ]);
            
            return $path;
        }

        $path = (string) $router->url('media.file.display.signed', [
            'storage' => $storageName,
            'path' => $path,
        ])->sign(new Dater()->addMinutes($this->signedUrlsExpiresInMinutes));
        
        return $path;
    }
    
    protected function isFilePath(string $value): bool
    {
        return str_starts_with($value, 'http://')
            || str_starts_with($value, 'https://')
            || str_starts_with($value, '/')
            || !str_contains($value, ' '); // simple fallback
    }
}