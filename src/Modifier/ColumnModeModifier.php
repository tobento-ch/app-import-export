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

use ArrayAccess;
use Tobento\Service\Collection\Arr;
use Tobento\Service\ReadWrite\Exception\ModifyException;
use Tobento\Service\ReadWrite\ModifierInterface;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\ReadWrite\WriterInterface;

class ColumnModeModifier implements ModifierInterface
{
    /**
     * Create a new instance.
     *
     * @param array<string, string> $columnModes // ['items' => 'split_dot', 'gallery' => 'comma-separated']
     */
    public function __construct(
        protected array $columnModes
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
        $attributes = $row->all();

        foreach ($this->columnModes as $column => $mode) {

            $value = Arr::get($attributes, $column);
            
            // Skip null values
            if ($value === null) {
                continue;
            }
            
            $attributes = $this->applyMode(
                column: $column,
                mode: $mode,
                value: $value,
                attributes: $attributes,
            );
        }

        return new Row(
            key: $row->key(),
            attributes: $attributes,
        );
    }
    
    protected function applyMode(string $column, string $mode, mixed $value, array $attributes): array|ArrayAccess
    {
        return match ($mode) {
            'json' => $this->applyJson($column, $value, $attributes),
            'comma-separated' => $this->applyCommaSeparated($column, $value, $attributes),
            'split-dot' => $this->applySplitDot($column, $value, $attributes),
            'split-underlined' => $this->applySplitUnderlined($column, $value, $attributes),
            default => $attributes,
        };
    }

    protected function applyJson(string $column, mixed $value, array $attributes): array|ArrayAccess
    {        
        return Arr::set(
            $attributes,
            $column,
            json_encode($value, JSON_UNESCAPED_UNICODE),
        );
    }

    protected function applySplitDot(string $column, mixed $value, array $attributes): array|ArrayAccess
    {
        if (!is_array($value)) {
            return $attributes;
        }

        $attributes = Arr::delete($attributes, $column);
        
        $flattened = Arr::dot(array: $value, notation: '.');

        // Prefix keys with column name
        foreach ($flattened as $key => $val) {
            $attributes[$column . '.' . $key] = $val;
        }

        return $attributes;
    }
    
    protected function applySplitUnderlined(string $column, mixed $value, array $attributes): array|ArrayAccess
    {
        if (!is_array($value)) {
            return $attributes;
        }
        
        $attributes = Arr::delete($attributes, $column);
        
        $flattened = Arr::dot(array: $value, notation: '_');
        
        $normalizedColumn = str_replace('.', '_', $column);
        
        // Prefix keys with column name
        foreach ($flattened as $key => $val) {
            $attributes[$normalizedColumn . '_' . $key] = $val;
        }

        return $attributes;
    }

    protected function applyCommaSeparated(string $column, mixed $value, array $attributes): array|ArrayAccess
    {
        if (!is_array($value)) {
            return $attributes;
        }
        
        $value = array_map(
            fn($v) => is_scalar($v) ? (string)$v : json_encode($v),
            array_values($value)
        );
        
        return Arr::set(
            $attributes,
            $column,
            implode(', ', $value),
        );
    }
}