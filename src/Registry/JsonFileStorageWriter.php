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
 
namespace Tobento\App\ImportExport\Registry;

use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Modifier\ColumnModeModifier;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Writer\Resource\FileStorage;
use Tobento\Service\ReadWrite\Writer;
use Tobento\Service\ReadWrite\WriterInterface;
use function Tobento\App\Translation\trans;

/**
 * Writer registry for generating JSON and NDJSON files using a FileStorage
 * resource. Produces JSON output via JsonResourceWriter or NdJsonResourceWriter
 * and supports filename selection, output format, language modifiers, and
 * column mapping.
 */
class JsonFileStorageWriter extends AbstractFileStorageWriter
{
    use Traits\SupportsWriterFileExport;
    use Traits\SupportsWriterLanguages;
    
    /**
     * Returns the supported file extensions.
     *
     * @return array<array-key, string>
     */
    protected function supportedFileExtensions(): array
    {
        return ['json', 'ndjson'];
    }
    
    /**
     * Returns the allowed file extensions.
     *
     * @return array<array-key, string>
     */
    protected function allowedFileExtensions(): array
    {
        return !empty($this->allowedFileExtensions) ? $this->allowedFileExtensions : ['json'];
    }
    
    /**
     * Returns the configured fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    public function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        yield new Field\Text(
            name: 'writer.filename',
            label: trans('Filename'),
        )
            ->group(trans('Writer'))
            ->defaultValue('items')
            ->validate([
                'required|string',
                [
                    'regex:#^(?!\.)[\pL\pN._ -]+$#u',
                    'error' => trans('The filename may only contain letters, numbers, spaces, dots, underscores, and dashes.'),
                ],
            ]);

        $fileExtensions = array_combine($this->allowedFileExtensions(), $this->allowedFileExtensions());

        if (count($fileExtensions) > 1) {
            yield new Field\Radios(
                name: 'writer.file_extension',
                label: trans('Output Format'),
            )
                ->group(trans('Writer'))
                ->options($fileExtensions)
                ->validate('required')
                ->selected(value: array_key_first($fileExtensions), action: 'create|edit')
                ->displayInline();
        } else {
            $key = array_key_first($fileExtensions);
            $fileExtension = $fileExtensions[(string)$key] ?? 'json';

            yield new Field\Value(name: 'writer.file_extension')->value($fileExtension);            
        }
        
        yield from $this->configureFileExportFields($action);
        
        yield from $this->configureLanguageFields($action);
    }

    /**
     * Create writer.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return WriterInterface
     */
    public function createWriter(ContainerInterface $container, JobEntityInterface $jobEntity): WriterInterface
    {
        // store in storage:
        $storages = $container->get(StoragesInterface::class);
        
        if (! $storages->has($this->storageName)) {
            throw new WriterCreateException(sprintf('File storage %s not found', $this->storageName));
        }
        
        $storage = $storages->get($this->storageName);
        $fileExtension = $jobEntity->get('writer.file_extension');
        $fileExtension = is_string($fileExtension) ? $fileExtension : 'json';
        
        $filename = $jobEntity->get('writer.filename');
        $filename = is_string($filename) ? $filename : 'items';
        
        switch ($fileExtension) {
            case 'json':
                $filename = $this->storageFolder
                    ? sprintf('%s/%s.json', $this->storageFolder, $filename)
                    : sprintf('%s.json', $filename);
                
                return new Writer\JsonResource(
                    resource: new FileStorage(storage: $storage, filename: $filename),
                );
            case 'ndjson':
                $filename = $this->storageFolder
                    ? sprintf('%s/%s.ndjson', $this->storageFolder, $filename)
                    : sprintf('%s.ndjson', $filename);
                
                return new Writer\NdJsonResource(
                    resource: new FileStorage(storage: $storage, filename: $filename),
                );
        }
        
        throw new WriterCreateException(
            sprintf('%s does not support %s file', static::class, $fileExtension)
        );
    }
    
    /**
     * Create modifiers.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ModifiersInterface
     */
    public function createModifiers(ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface
    {
        $modifiers = new Modifier\Modifiers(
            new Modifier\ColumnMap(map: $jobEntity->columnMap()),
        );
        
        $modifiers = $this->addFileExportModifiers($modifiers, $container, $jobEntity);
        
        $modifiers = $this->addLanguageModifiers($modifiers, $container, $jobEntity);
        
        return $modifiers->add(
            new ColumnModeModifier(
                columnModes: $jobEntity->columnModes(),
            )
        );
    }
}