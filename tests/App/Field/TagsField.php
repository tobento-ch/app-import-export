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

namespace Tobento\App\ImportExport\Test\App\Field;

use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Entity\EntityInterface;
use Tobento\App\Crud\Field\ExportableFieldInterface;
use Tobento\App\Crud\Field\ImportableFieldInterface;
use Tobento\App\Crud\Field\Text;

/**
 * Stores the tags comma separated, but exports and imports them as an array.
 */
class TagsField extends Text implements ExportableFieldInterface, ImportableFieldInterface
{
    /**
     * Returns the value of the entity for an export file.
     *
     * @param EntityInterface $entity
     * @param ActionInterface $action
     * @return mixed
     */
    public function exportValue(EntityInterface $entity, ActionInterface $action): mixed
    {
        $value = $entity->get($this->name());
        
        if (!is_string($value) || $value === '') {
            return [];
        }
        
        return explode(',', $value);
    }
    
    /**
     * Returns the input of the field for an imported value.
     *
     * @param mixed $value
     * @param ActionInterface $action
     * @return mixed
     */
    public function importInput(mixed $value, ActionInterface $action): mixed
    {
        if (is_array($value)) {
            return implode(',', $value);
        }
        
        return $value;
    }
}