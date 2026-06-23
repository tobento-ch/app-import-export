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
use Tobento\Service\Collection\Arr;
use Tobento\Service\ReadWrite\Exception\ModifyException;
use Tobento\Service\ReadWrite\ModifierInterface;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\Upload\UploadedFileFactoryInterface;

/**
 * Converts import values for CRUD file fields into UploadedFile instances,
 * supporting remote URLs, data URIs, and raw base64 strings.
 */
class UploadedFileModifier implements ModifierInterface
{
    /**
     * Create a new instance.
     *
     * @param array<int, string> $fields Field names e.g. 'image' or 'meta.image'
     * @param ContainerInterface $container
     */
    public function __construct(
        protected array $fields,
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
        if (! $this->container->has(UploadedFileFactoryInterface::class)) {
            return $row;
        }

        $factory = $this->container->get(UploadedFileFactoryInterface::class);
        $attributes = $row->all();

        foreach ($this->fields as $field) {
            $value = Arr::get($attributes, $field);

            if ($value === null) {
                continue;
            }

            $converted = $this->convertValue($factory, $value);
            $attributes = Arr::set($attributes, $field, $converted);
        }

        return new Row($row->key(), $attributes);
    }

    /**
     * Auto-detects CRUD file structures and converts them.
     */
    protected function convertValue(UploadedFileFactoryInterface $factory, mixed $value): mixed
    {
        // Case 1: FileSource → plain string
        if (is_string($value)) {
            return $this->mayCreateUploadedFile($factory, $value);
        }

        // Case 2: File → ['src' => ...]
        if (is_array($value) && isset($value['src'])) {
            return $this->convertFileArray($factory, $value);
        }

        // Case 3: Files → array of file entries
        if (is_array($value) && isset($value[0]) && is_array($value[0])) {
            return $this->convertFilesArray($factory, $value);
        }

        // Case 4: Multilingual map → ['en' => '...', 'de' => '...']
        if (is_array($value)) {
            return $this->convertMultilingualMap($factory, $value);
        }

        return $value;
    }

    protected function convertFileArray(UploadedFileFactoryInterface $factory, array $file): array
    {
        $src = $file['src'];

        // multilingual src
        if (is_array($src)) {
            foreach ($src as $locale => $path) {
                $file['src'][$locale] = $this->mayCreateUploadedFile($factory, $path);
            }
            return $file;
        }

        // single file
        $file['src'] = $this->mayCreateUploadedFile($factory, $src);
        return $file;
    }

    protected function convertFilesArray(UploadedFileFactoryInterface $factory, array $files): array
    {
        foreach ($files as $i => $file) {
            if (!is_array($file) || !isset($file['src'])) {
                continue;
            }
            $files[$i] = $this->convertFileArray($factory, $file);
        }
        return $files;
    }

    protected function convertMultilingualMap(UploadedFileFactoryInterface $factory, array $map): array
    {
        foreach ($map as $locale => $path) {
            if (is_string($path)) {
                $map[$locale] = $this->mayCreateUploadedFile($factory, $path);
            }
        }
        return $map;
    }

    /**
     * Converts remote URLs, data URIs, and raw base64 into UploadedFile instances.
     */
    protected function mayCreateUploadedFile(UploadedFileFactoryInterface $factory, mixed $value): mixed
    {
        try {
            // Remote URL
            if (is_string($value) && str_starts_with($value, 'http')) {
                return $factory->createFromRemoteUrl($value);
            }

            // Data URI (any valid format)
            if (is_string($value) && str_starts_with($value, 'data:')) {
                return $factory->createFromDataUri($value);
            }

            // Raw base64 (only if it decodes cleanly AND re-encodes identically)
            if (is_string($value)) {
                $decoded = base64_decode($value, true);

                if ($decoded !== false && base64_encode($decoded) === $value) {
                    return $factory->createFromString(
                        content: $decoded,
                        clientFilename: 'imported.bin',
                        clientMediaType: 'application/octet-stream',
                    );
                }
            }

            return $value;

        } catch (\Throwable $e) {
            // Fail gracefully: keep original value
            return $value;
        }
    }
}