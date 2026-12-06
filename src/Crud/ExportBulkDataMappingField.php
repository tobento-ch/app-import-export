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
use Tobento\Service\ReadWrite\Reader\RepositoryReader;
use Tobento\Service\Collection\Arr;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

class ExportBulkDataMappingField extends AbstractField
{
    use Traits\MappingColumns;
    
    /**
     * Create a new instance.
     *
     * @param string $name
     * @param RepositoryReader $reader
     * @param string $writerIdName
     * @param null|string $label
     */
    final public function __construct(
        string $name,
        protected RepositoryReader $reader,
        protected string $writerIdName,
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
     * Returns the reader.
     *
     * @return RepositoryReader
     */
    public function reader(): RepositoryReader
    {
        return $this->reader;
    }
    
    /**
     * Returns the writer ID name.
     *
     * @return string
     */
    public function writerIdName(): string
    {
        return $this->writerIdName;
    }
    
    /**
     * Processes the save action.
     *
     * @param ActionInterface $action
     * @param ExportBulkDataMappingField $field
     * @param InputInterface $input
     * @param RegistriesInterface $registries
     * @param ContainerInterface $container
     * @return void
     */
    public function processSave(
        ActionInterface $action,
        ExportBulkDataMappingField $field,
        InputInterface $input,
        RegistriesInterface $registries,
        ContainerInterface $container,
    ): void {
        if (! $input->has($field->name())) {
            return;
        }
                
        $writerId = $input->get($field->writerIdName(), '');
        
        if (!$registries->has($writerId)) {
            $input->delete($field->name());
            return;
        }
        
        $reader = $field->reader();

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
            
            if (in_array($readerItemKey, $readerColumns)) {
                $verifiedReaders[$writerKey] = $readerItemKey;
            }
        }
        
        // verify modes:
        $inputModes = $input->get($field->name().'.modes', []);
        $validModes = array_keys($this->supportedModes());
        $verifiedModes = [];
        
        foreach($inputModes as $writerKey => $mode) {
            if (! $this->isValidWriterKey($writerKey, $writerColumns)) {
                continue;
            }
            
            if (in_array($mode, $validModes)) {
                $verifiedModes[$writerKey] = $mode;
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
     * @param ActionInterface $action
     * @param ExportBulkDataMappingField $field
     * @param ViewInterface $view
     * @param RegistriesInterface $registries
     * @param ContainerInterface $container
     * @return void
     * @psalm-suppress UndefinedInterfaceMethod
     */
    public function processRender(
        ActionInterface $action,
        ExportBulkDataMappingField $field,
        ViewInterface $view,
        RegistriesInterface $registries,
        ContainerInterface $container,
    ): void {
        $input = $action->getInput();

        $writerField = $action->fields()->get($field->writerIdName());
        $options = $writerField?->getOptions();
        $writerId = 'json.file.storage.writer';
        
        if (is_array($options)) {
            $options = array_keys($options);
            $writerId = $options[0] ?? 'json.file.storage.writer';
        }
        
        $writerId = $input->get($field->writerIdName(), $writerId);
        
        if (!$registries->has($writerId)) {
            return;
        }
        
        $reader = $field->reader();

        $writer = $registries->getWriter($writerId)->createWriter(
            container: $container,
            jobEntity: new JobEntity($field->entity()->toArray()),
        );
        
        $writerColumns = $writer->columns();
        $readerColumnsPreview = $reader->columnsPreview();
        $readerColumnsPreviewRaw = $readerColumnsPreview;
        $readerColumnsPreview = [];

        foreach ($readerColumnsPreviewRaw as $col => $preview) {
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
            'mode' => trans('Mode'),
        ])->heading();
        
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
            $modeHtml = $form->select(
                name: $field->name().'.modes.'.$writerKey,
                items: $this->supportedModes(),
                selected: $selectedModes[$writerKey] ?? [],
                selectAttributes: $selectAttributes+['data-mode' => $writerKey],
            );

            $table->row([
                'writer' => $writerHtml,
                'reader' => $readerHtml,
                'mode' => $modeHtml,
            ])->html('writer', 'reader', 'mode');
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