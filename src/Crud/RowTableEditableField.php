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

namespace Tobento\App\ImportExport\Crud;

use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Entity\EntityInterface;
use Tobento\App\Crud\Field\AbstractField;
use Tobento\App\Crud\Html\Message;
use Tobento\App\Crud\Input\InputInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\Service\Support\Str;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

class RowTableEditableField extends AbstractField
{
    /**
     * Create a new instance.
     *
     * @param string $name
     * @param null|string $label
     */
    final public function __construct(
        string $name,
        null|string $label = null,
    ) {
        $this->name = $name;
        $this->label = $label;
        $this->process('index', [$this, 'processIndexAction']);
        $this->indexable(true);
        //$this->editable(false);
        //$this->storable(false);
        //$this->showable(false);
        $this->configure();
    }
    
    /**
     * Processes the index action.
     *
     * @param ActionInterface $action
     * @param RowTableEditableField $field
     * @param ViewInterface $view
     * @return void
     * @psalm-suppress UndefinedInterfaceMethod
     */
    public function processIndexAction(ActionInterface $action, RowTableEditableField $field, ViewInterface $view): void
    {
        if (empty($row = $field->entity()->get('row', []))) {
            return;
        }
        
        if (! $this->isTableEditable()) {
            $formatter = new \Tobento\App\Crud\Field\Formatter\Str(arrayToJson: true, pre: true);
            $rowEdited = $field->entity()->get('row_edited', $row);
            $value = ($formatter)(value: $rowEdited, field: $field);
            $field->html(Str::esc($value));
            return;
        }
        
        $rowEdited = $field->entity()->get('row_edited', []);
        $errors = $field->entity()->get('errors', []);

        $form = $view->form();        
        
        $html = '';
        
        foreach($row as $rowKey => $rowValue) {
            $html .= '<div class="mb-m">';
            $html .= '<div class="mb-xxs">'.$view->esc($rowKey).'</div>';
            
            $html .= $form->input(
                name: 'row.'.$rowKey,
                type: 'text',
                value: $rowValue,
                attributes: ['disabled'],
            );
            
            if (isset($errors[$rowKey])) {
                $messages = $errors[$rowKey];

                if (is_string($messages)) {
                    $messages = [$messages];
                }

                $html .= (string) new Message(list: $messages, danger: true, attributes: ['class' => 'my-xs']);
            }
            
            $html .= $form->input(
                name: 'row_edited.'.$rowKey,
                type: 'text',
                value: $rowEdited[$rowKey] ?? $rowValue,
                attributes: [],
            );
            
            $html .= '</div>';
        }
        
        $field->html($html);
    }
}