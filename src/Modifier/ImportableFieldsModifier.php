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

use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\ImportableFieldInterface;
use Tobento\Service\ReadWrite\ModifierInterface;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\ReadWrite\WriterInterface;

/**
 * Converts the imported values of the importable fields into their input,
 * e.g. block data into new blocks.
 */
class ImportableFieldsModifier implements ModifierInterface
{
    /**
     * Create a new instance.
     *
     * @param iterable<ImportableFieldInterface&FieldInterface> $fields
     * @param ActionInterface $action The action configuring the fields.
     */
    public function __construct(
        protected iterable $fields,
        protected ActionInterface $action,
    ) {}
    
    /**
     * Returns the modified row.
     *
     * @param RowInterface $row
     * @param ReaderInterface $reader
     * @param WriterInterface $writer
     * @return RowInterface
     */
    public function modify(RowInterface $row, ReaderInterface $reader, WriterInterface $writer): RowInterface
    {
        $attributes = $row->all();
        
        foreach ($this->fields as $field) {
            // not in the row, so the field is not written and its stored values are kept:
            if (!array_key_exists($field->name(), $attributes)) {
                continue;
            }
            
            $attributes[$field->name()] = $field->importInput(
                value: $attributes[$field->name()],
                action: $this->action,
            );
        }
        
        return new Row($row->key(), $attributes);
    }
}