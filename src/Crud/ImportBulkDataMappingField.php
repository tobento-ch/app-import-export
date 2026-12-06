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
use Tobento\App\Crud\Input\InputInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\Service\ReadWrite\Writer\RepositoryWriter;
use Tobento\Service\Collection\Arr;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

class ImportBulkDataMappingField extends AbstractField
{
    use Traits\MappingColumns;
    
    /**
     * Create a new instance.
     *
     * @param string $name
     * @param RepositoryWriter $writer
     * @param null|string $label
     */
    final public function __construct(
        string $name,
        protected RepositoryWriter $writer,
        null|string $label = null,
    ) {
        if ((bool) preg_match('/^[a-z-_.]+$/u', $name) === false) {
            throw new \InvalidArgumentException(
                sprintf('The name %s must only contain [a-z-_.] characters', $name)
            );
        }
        
        $this->name = $name;
        $this->process('store|update', [$this, 'processSave']);
        $this->process('create|edit|show', [$this, 'processRender']);
        $this->indexable(false);
        $this->storable(true);
        $this->showable(false);
        
        if ($label) {
            $this->label = $label;
            $this->group($label);
        }
        
        $this->validate('required');
        $this->configure();
    }

    /**
     * Returns the writer.
     *
     * @return RepositoryWriter
     */
    public function writer(): RepositoryWriter
    {
        return $this->writer;
    }
    
    /**
     * Processes the save action.
     *
     * @param ActionInterface $action
     * @param ImportBulkDataMappingField $field
     * @param InputInterface $input
     * @param RegistriesInterface $registries
     * @param ContainerInterface $container
     * @return void
     */
    public function processSave(
        ActionInterface $action,
        ImportBulkDataMappingField $field,
        InputInterface $input,
        RegistriesInterface $registries,
        ContainerInterface $container,
    ): void {
        $readerId = $field->entity()->get('reader_id', '');

        if (!$registries->has($readerId)) {
            return;
        }
        
        $reader = $registries->getReader($readerId)->createReader(
            container: $container,
            jobEntity: new JobEntity($field->entity()->toArray()),
        );
        
        $writer = $field->writer();
        
        $writerColumns = $writer->columns();
        $readerColumns = $reader->columns();
        
        if (empty($writerColumns)) {
            $writerColumns = $readerColumns;
        }
        
        // verify writers:
        $inputWriters = $input->get($field->name().'.writers', []);
        $inputWriters = Arr::dot($inputWriters);
        $verifiedWriters = [];
        
        foreach($inputWriters as $writerKey) {
            if (in_array($writerKey, $writerColumns)) {
                $verifiedWriters[] = $writerKey;
            }
        }
        
        // verify readers:
        $inputReaders = $input->get($field->name().'.readers', []);
        $inputReaders = Arr::dot($inputReaders);
        $verifiedReaders = [];
        
        foreach($inputReaders as $writerKey => $readerItemKey) {
            if (!in_array($writerKey, $writerColumns)) {
                continue;
            }
            
            if ($this->isValidReaderKey($readerItemKey, $readerColumns)) {
                $verifiedReaders[$writerKey] = $readerItemKey;
            }    
        }
        
        $input->set($field->name(), [
            'writers' => $verifiedWriters,
            'readers' => $verifiedReaders,
        ]);
    }
    
    /**
     * Processes the store action.
     *
     * @param ActionInterface $action
     * @param ImportBulkDataMappingField $field
     * @param ViewInterface $view
     * @param RegistriesInterface $registries
     * @param ContainerInterface $container
     * @return void
     * @psalm-suppress UndefinedInterfaceMethod
     */
    public function processRender(
        ActionInterface $action,
        ImportBulkDataMappingField $field,
        ViewInterface $view,
        RegistriesInterface $registries,
        ContainerInterface $container,
    ): void {
        $readerId = $field->entity()->get('reader_id', '');
                
        if (!$registries->has($readerId)) {
            return;
        }
        
        $reader = $registries->getReader($readerId)->createReader(
            container: $container,
            jobEntity: new JobEntity($field->entity()->toArray()),
        );
        
        $writer = $field->writer();
        
        $writerColumns = $writer->columns();
        $readerColumnsPreview = $this->collapseReaderColumns(
            $reader->columnsPreview()
        );

        foreach ($readerColumnsPreview as $col => $preview) {
            $readerColumnsPreview[$col] = $col.' - '.$preview;
        }
        
        if (empty($writerColumns)) {
            $writerColumns = array_keys($readerColumnsPreview);
        }
        
        $selectedWriters = $field->entity()->get($field->name().'.writers', []);
        
        // if no mappings stored we use writer keys:
        $selectedReaders = $field->entity()->get($field->name().'.readers', []);
        
        if (empty($selectedReaders)) {
            foreach($writerColumns as $wkey) {
                $selectedReaders[$wkey] = $wkey;
            }
        }
        
        // build table:
        $form = $view->form();
        $table = $view->table('mapping');
        $table->attributes(['data-mapping-table' => '', 'data-field' => $field->name()]);
        $table->row([
            'writer' => trans('Writer'),
            'reader' => trans('Reader'),
        ])->heading();
        
        $primaryId = $writer->idName();
        
        foreach($writerColumns as $key => $writerKey) {
            $writerKey = (string)$writerKey;
            
            // writer:
            $idAttribute = $form->nameToId($field->name().'_writers_'.$key);
            
            $writerHtml = $form->input(
                name: $field->name().'.writers.',
                type: 'checkbox',
                value: $writerKey,
                attributes: ['id' => $idAttribute, 'data-writer' => $writerKey],
                selected: in_array($writerKey, $selectedWriters) ? [$writerKey] : [],
            );
            
            $writerHtml .= $form->label(
                text: $writerKey,
                for: $idAttribute,
                attributes: ['class' => 'ml-xs'],
            );
            
            if ($writerKey === $primaryId) {
                $writerHtml .= '<p class="text-xxs mt-xs text-highlight">'
                    .trans('Mapping this field enables updates. If no matching record exists, the row will fail.')
                    .'</p>';
            }
            
            // reader:
            $selectAttributes = ['data-reader' => $writerKey];
            
            if (!in_array($writerKey, $selectedWriters)) {
                $selectAttributes[] = 'disabled';
            }
            
            $readerHtml = $form->select(
                name: $field->name().'.readers.'.$writerKey, // to do handle key
                items: $readerColumnsPreview,
                selected: $selectedReaders[$writerKey] ?? [],
                selectAttributes: $selectAttributes,
                emptyOption: ['none', '---'],
            );
            
            $table->row([
                'writer' => $writerHtml,
                'reader' => $readerHtml,
            ])->html('writer', 'reader');
        }
        
        $view->asset('assets/import-export/data-mapping.js')->attr('type', 'module');
        $view->asset('assets/css/table.css');
        
        $html = '';
        $html .= $view->esc($field->getInfoText(action: $action->name(), below: false));
        $html .= $form->getMessage($field->name());
        $html .= (string)$table;
        $html .= $view->esc($field->getInfoText(action: $action->name(), below: true));
        
        $field->html($html);
    }
}