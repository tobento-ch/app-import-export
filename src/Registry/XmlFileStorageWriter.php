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
 * Writer registry for generating XML files using a FileStorage resource.
 * Produces XML output using XmlResourceWriter and supports filename,
 * file extension, language modifiers, and column mapping.
 */
class XmlFileStorageWriter extends AbstractFileStorageWriter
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
        return ['xml'];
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
            : ['xml'];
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

        yield new Field\Text(
            name: 'writer.root_element',
            label: trans('Root Element'),
        )
            ->group(trans('Writer'))
            ->defaultValue('items')
            ->validate([
                'required|string',
                [
                    'regex:#^[\p{L}_][\p{L}0-9._-]*$#u',
                    'error' => trans('The element name must start with a letter or underscore and may only contain letters, numbers, dots, hyphens, and underscores.'),
                ],
            ]);

        yield new Field\Text(
            name: 'writer.row_element',
            label: trans('Row Element'),
        )
            ->group(trans('Writer'))
            ->defaultValue('item')
            ->validate([
                'required|string',
                [
                    'regex:#^[\p{L}_][\p{L}0-9._-]*$#u',
                    'error' => trans('The element name must start with a letter or underscore and may only contain letters, numbers, dots, hyphens, and underscores.'),
                ],
            ]);

        yield new Field\Text(
            name: 'writer.row_wrapper',
            label: trans('Row Wrapper (optional)'),
        )
            ->group(trans('Writer'))
            ->validate([
                'string',
                [
                    'regex:#^[\p{L}_][\p{L}0-9._-]*$#u',
                    'error' => trans('The element name must start with a letter or underscore and may only contain letters, numbers, dots, hyphens, and underscores.'),
                ],
            ]);

        yield new Field\Select(
            name: 'writer.root_attributes',
            label: trans('Root Attributes'),
        )
            ->group(trans('Writer'))
            ->options($this->getRootAttributesOptions())
            ->emptyOption(value: 'none', label: '---');

        yield new Field\Select(
            name: 'writer.xml_version',
            label: trans('XML Version'),
        )
            ->group(trans('Writer'))
            ->options([
                '1.0' => '1.0',
                '1.1' => '1.1',
            ])
            ->selected('1.0')
            ->validate('required');

        yield new Field\Select(
            name: 'writer.encoding',
            label: trans('Encoding'),
        )
            ->group(trans('Writer'))
            ->options([
                'UTF-8' => 'UTF-8',
                'ISO-8859-1' => 'ISO-8859-1',
                'UTF-16' => 'UTF-16',
            ])
            ->selected('UTF-8')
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
            ? sprintf('%s/%s.xml', $this->storageFolder, $filename)
            : sprintf('%s.xml', $filename);
        
        $rootAttributes = $this->getRootAttributesFor(
            selectedOption: (string)$jobEntity->get('writer.root_attributes', '')
        );
        
        return new Writer\XmlResource(
            resource: new FileStorage(storage: $storage, filename: $filename),
            rootElement: $jobEntity->get('writer.root_element') ?? 'items',
            rowElement: $jobEntity->get('writer.row_element') ?? 'item',
            rowWrapper: $jobEntity->get('writer.row_wrapper') ?: null,
            rootAttributes: $rootAttributes,
            xmlVersion: $jobEntity->get('writer.xml_version') ?? '1.0',
            encoding: $jobEntity->get('writer.encoding') ?? 'UTF-8',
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
    
    /**
     * Returns the available preset options for XML root attributes.
     *
     * @return array<string,string> A list of selectable namespace presets keyed by option name.
     */
    protected function getRootAttributesOptions(): array
    {
        return [
            'atom' => trans('Atom Namespace'),
            'google' => trans('Google Namespace'),
            'sitemap' => trans('Sitemap Namespace'),
        ];
    }
    
    /**
     * Returns the XML root attributes for the selected preset option.
     *
     * @param string $selectedOption The selected namespace preset key.
     * @return array<string,string> The resolved XML attributes for the root element.
     */
    protected function getRootAttributesFor(string $selectedOption): array
    {
        return match ($selectedOption) {
            'atom' => ['xmlns' => 'https://www.w3.org/2005/Atom'],
            'google' => ['xmlns:g' => 'https://base.google.com/ns/1.0'],
            'sitemap' => ['xmlns' => 'https://www.sitemaps.org/schemas/sitemap/0.9'],
            default => [],
        };
    }
}