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
use Tobento\Service\Collection\Arr;
use Tobento\Service\ReadWrite\Writer\Type;
use Tobento\Service\Table\Row;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

class DataMappingField extends AbstractField
{
    use Traits\MappingColumns;
    
    /**
     * Create a new instance.
     *
     * @param null|string $label
     */
    final public function __construct(
        null|string $label = null,
    ) {
        $this->name = 'mapping';
        $this->process('update', [$this, 'processSave']);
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
     * Processes the save action.
     *
     * @param DataMappingField $field
     * @param InputInterface $input
     * @param RegistriesInterface $registries
     * @param ContainerInterface $container
     * @return void
     */
    public function processSave(
        DataMappingField $field,
        InputInterface $input,
        RegistriesInterface $registries,
        ContainerInterface $container,
    ): void {
        if (! $input->has($field->name())) {
            return;
        }
        
        $readerId = $field->entity()->get('reader_id', '');
        $writerId = $field->entity()->get('writer_id', '');
        
        if (!$registries->has($readerId) || !$registries->has($writerId)) {
            $input->delete($field->name());
            return;
        }
        
        $reader = $registries->getReader($readerId)->createReader(
            container: $container,
            jobEntity: new JobEntity($field->entity()->toArray()),
        );
        
        $writer = $registries->getWriter($writerId)->createWriter(
            container: $container,
            jobEntity: new JobEntity($field->entity()->toArray()),
        );
        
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
            if ($this->isValidWriterKey($writerKey, $writerColumns)) {
                $verifiedWriters[] = $writerKey;
            }
        }
        
        // verify readers:
        $inputReaders = $input->get($field->name().'.readers', []);
        $inputReaders = Arr::dot($inputReaders);
        
        $verifiedReaders = [];
        
        foreach($inputReaders as $writerKey => $readerItemKey) {
            if (! $this->isValidWriterKey($writerKey, $writerColumns)) {
                continue;
            }

            if ($this->isValidReaderKey($readerItemKey, $readerColumns)) {
                $verifiedReaders[$writerKey] = $readerItemKey;
            }
        }
        
        // verify modes:
        $verifiedModes = [];
        
        if ($writer->type() === Type::Export) {
            $inputModes = $input->get($field->name().'.modes', []);
            $validModes = array_keys($this->supportedModes());        
            foreach($inputModes as $writerKey => $mode) {
                if (! $this->isValidWriterKey($writerKey, $writerColumns)) {
                    continue;
                }

                if (in_array($mode, $validModes)) {
                    $verifiedModes[$writerKey] = $mode;
                }
            }            
        }
        
        $input->set($field->name(), [
            'writers' => $verifiedWriters,
            'readers' => $verifiedReaders,
            'modes' => $verifiedModes,
        ]);
    }
    
    /**
     * Processes the store action.
     *
     * @param DataMappingField $field
     * @param ViewInterface $view
     * @param RegistriesInterface $registries
     * @param ContainerInterface $container
     * @return void
     * @psalm-suppress UndefinedInterfaceMethod
     */
    public function processRender(
        DataMappingField $field,
        ViewInterface $view,
        RegistriesInterface $registries,
        ContainerInterface $container,
    ): void {
        $readerId = $field->entity()->get('reader_id', '');
        $writerId = $field->entity()->get('writer_id', '');

        if (!$registries->has($readerId) || !$registries->has($writerId)) {
            return;
        }
        
        $reader = $registries->getReader($readerId)->createReader(
            container: $container,
            jobEntity: new JobEntity($field->entity()->toArray()),
        );

        $writer = $registries->getWriter($writerId)->createWriter(
            container: $container,
            jobEntity: new JobEntity($field->entity()->toArray()),
        );
        
        $writerColumns = $writer->columns();
        $readerColumnsPreview = $reader->columnsPreview();

        if ($writer->type() === Type::Import) {
            $readerColumnsPreview = $this->collapseReaderColumns($readerColumnsPreview);
        }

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
        
        $selectedModes = $field->entity()->get($field->name().'.modes', []);
        
        // build table:
        $form = $view->form();
        $table = $view->table('mapping');
        $table->attributes(['data-mapping-table' => '', 'data-field' => $field->name()]);
        
        $table->row([
            'writer' => trans('Writer'),
            'reader' => trans('Reader'),
        ])
            ->when($writer->type() === Type::Export, function(Row $row): void {
                $row->column('mode', trans('Mode'));
            })
            ->heading();
        
        foreach($writerColumns as $key => $writerKey) {
            $writerKey = (string)$writerKey;
            
            // writer:
            $idAttribute = $form->nameToId('mapping_writers_'.$key);
            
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
            
            // reader:
            $selectAttributes = [];
            
            if (!in_array($writerKey, $selectedWriters)) {
                $selectAttributes[] = 'disabled';
            }
            
            $readerHtml = $form->select(
                name: $field->name().'.readers.'.$writerKey, // to do handle key
                items: $readerColumnsPreview,
                selected: $selectedReaders[$writerKey] ?? [],
                selectAttributes: $selectAttributes+['data-reader' => $writerKey],
                emptyOption: ['none', '---'],
            );
            
            // mode:
            $modeHtml = '';
            if ($writer->type() === Type::Export) {
                $modeHtml = $form->select(
                    name: $field->name().'.modes.'.$writerKey,
                    items: $this->supportedModes(),
                    selected: $selectedModes[$writerKey] ?? [],
                    selectAttributes: $selectAttributes+['data-mode' => $writerKey],
                );
            }
            
            $table->row([
                'writer' => $writerHtml,
                'reader' => $readerHtml,
            ])
                ->when($writer->type() === Type::Export, function(Row $row) use ($modeHtml): void {
                    $row->column('mode', $modeHtml);
                })
                ->html('writer', 'reader', 'mode');
        }
        
        $view->asset('assets/import-export/data-mapping.js')->attr('type', 'module');
        $view->asset('assets/css/table.css');
        
        $field->html($form->getMessage($field->name()).(string)$table);
    }
    
    /**
     * Returns the supported modes.
     *
     * @return array<string, string>
     */
    protected function supportedModes()
    {
        return [
            'raw' => trans('Raw (no changes)'),
            'json' => trans('JSON'),
            'comma-separated' => trans('Comma Separated (foo,bar)'),
            'split-dot' => trans('Split Dot (foo.bar)'),
            'split-underlined' => trans('Split Underlined (foo_bar)'),
        ];
    }
}