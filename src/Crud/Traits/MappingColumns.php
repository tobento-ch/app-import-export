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

namespace Tobento\App\ImportExport\Crud\Traits;

use Tobento\Service\Collection\Arr;

trait MappingColumns
{
    /**
     * Collapse dotted reader columns into parent keys with JSON preview.
     */
    protected function collapseReaderColumns(array $readerColumnsPreview): array
    {
        $collapsed = [];

        foreach ($readerColumnsPreview as $col => $preview) {

            if (str_contains($col, '.')) {
                $parent = explode('.', $col)[0];

                if (!isset($collapsed[$parent])) {
                    $collapsed[$parent] = [];
                }

                $sub = substr($col, strlen($parent) + 1);

                $collapsed[$parent] = Arr::set($collapsed[$parent], $sub, $preview);
            } else {
                $collapsed[$col] = $preview;
            }
        }

        foreach ($collapsed as $key => $value) {
            if (is_array($value)) {
                $collapsed[$key] = json_encode($value, JSON_UNESCAPED_SLASHES);
            }
        }

        return $collapsed;
    }

    /**
     * Validate a reader key (parent key allowed).
     */
    protected function isValidReaderKey(string $readerKey, array $readerColumns): bool
    {
        // Exact match
        if (in_array($readerKey, $readerColumns, true)) {
            return true;
        }

        // Parent key match
        foreach ($readerColumns as $col) {
            if (str_starts_with($col, $readerKey . '.')) {
                return true;
            }
        }

        return false;
    }
    
    /**
     * Validate a writer key (parent key allowed).
     */
    protected function isValidWriterKey(string $writerKey, array $writerColumns): bool
    {
        // Exact match
        if (in_array($writerKey, $writerColumns, true)) {
            return true;
        }

        // Parent key match
        foreach ($writerColumns as $col) {
            if (str_starts_with($col, $writerKey . '.')) {
                return true;
            }
        }

        return false;
    }
}