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
use Tobento\Service\ReadWrite\Writer\Resource\FileStorage;
use Tobento\Service\ReadWrite\Writer;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use function Tobento\App\Translation\trans;

/**
 * Writer registry for generating CSV files using a FileStorage resource.
 * Produces CSV output using CsvResourceWriter and supports filename,
 * delimiter, enclosure, escape, encoding, and column mapping.
 */
class CsvFileStorageWriter extends AbstractFileStorageWriter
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
        return ['csv'];
    }

    /**
     * Returns the allowed file extensions.
     *
     * @return array<array-key, string>
     */
    protected function allowedFileExtensions(): array
    {
        return !empty($this->allowedFileExtensions)
            ? $this->allowedFileExtensions
            : ['csv'];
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

        yield new Field\Select(
            name: 'writer.delimiter',
            label: trans('Delimiter'),
        )
            ->group(trans('Writer'))
            ->options([
                ',' => trans('Comma (,)'),
                ';' => trans('Semicolon (;)'),
                "\t" => trans('Tab'),
                '|' => trans('Pipe (|)'),
            ])
            ->selected(',')
            ->validate('required');

        yield new Field\Select(
            name: 'writer.enclosure',
            label: trans('Enclosure'),
        )
            ->group(trans('Writer'))
            ->options([
                '"' => trans('Double Quote (")'),
                "'" => trans("Single Quote (')"),
            ])
            ->selected('"')
            ->validate('required');

        yield new Field\Select(
            name: 'writer.escape',
            label: trans('Escape Character'),
        )
            ->group(trans('Writer'))
            ->options([
                '\\' => trans('Backslash (\\)'),
                '"'  => trans('Double Quote (")'),
            ])
            ->selected('\\')
            ->validate('required');

        yield new Field\Select(
            name: 'writer.write_bom',
            label: trans('Write BOM'),
        )
            ->group(trans('Writer'))
            ->options([
                '1' => trans('Yes'),
                '0' => trans('No'),
            ])
            ->selected('1')
            ->validate('required');
        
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
        $storages = $container->get(StoragesInterface::class);

        if (! $storages->has($this->storageName)) {
            throw new WriterCreateException(sprintf('File storage %s not found', $this->storageName));
        }

        $storage = $storages->get($this->storageName);

        $filename = $jobEntity->get('writer.filename');
        $filename = is_string($filename) ? $filename : 'items';

        $filename = $this->storageFolder
            ? sprintf('%s/%s.csv', $this->storageFolder, $filename)
            : sprintf('%s.csv', $filename);

        return new Writer\CsvResource(
            resource: new FileStorage(storage: $storage, filename: $filename),
            delimiter: (string)$jobEntity->get('writer.delimiter', ','),
            enclosure: (string)$jobEntity->get('writer.enclosure', '"'),
            escape: (string)$jobEntity->get('writer.escape', '\\'),
            writeBom: $jobEntity->get('writer.write_bom') === '1',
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