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
use Tobento\App\ImportExport\Modifier\ImageHtmlModifier;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Writer\Resource\FileStorage;
use Tobento\Service\ReadWrite\Writer\HtmlResource;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifierInterface;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\Support\Htmlable;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

/**
 * Writer registry for generating HTML files using a FileStorage resource.
 * Produces HTML output using HtmlResource and supports filename, template,
 * template data (title, heading, description, table class), and column mapping.
 */
class HtmlFileStorageWriter extends AbstractFileStorageWriter
{
    use Traits\SupportsWriterFileExport;
    use Traits\SupportsWriterLanguages;

    /**
     * @var array<string, string>
     */    
    protected array $views = [];
    
    /**
     * Set view templates mapped by reader name.
     *
     * @param array<string, string> $views
     * @return static
     */
    public function views(array $views): static
    {
        $this->views = $views;
        return $this;
    }
    
    /**
     * Returns the available HTML templates.
     *
     * @return array<string,string>
     */
    protected function templateOptions(): array
    {
        return [
            'import-export/html/export-table'   => trans('Table Layout'),
            'import-export/html/export-cards'   => trans('Card Layout'),
            'import-export/html/export-minimal' => trans('Minimal Layout'),
        ];
    }
    
    /**
     * Returns the supported file extensions.
     *
     * @return array<array-key, string>
     */
    protected function supportedFileExtensions(): array
    {
        return ['html'];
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
            : ['html'];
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
            name: 'writer.template_name',
            label: trans('Template'),
        )
            ->group(trans('Writer'))
            ->options($this->templateOptions())
            ->emptyOption(value: 'none', label: '---')
            ->infoText(trans('If none selected, a reader-specific template may be applied automatically.'));

        yield new Field\Text(
            name: 'writer.title',
            label: trans('Title'),
        )
            ->group(trans('Writer'))
            ->validate('htmlclean')
            ->infoText(trans('Will be used as the document title and can be shown in the template.'));

        yield new Field\Radios(
            name: 'writer.show_title',
            label: trans('Show Title'),
        )
            ->group('Writer')
            ->options(['0' => trans('No'), '1' => trans('Yes')])
            ->selected(value: '0', action: 'create|edit')
            ->displayInline()
            ->infoText(trans('If enabled, the title will be rendered as a heading in the template.'));

        yield new Field\Textarea(
            name: 'writer.description',
            label: trans('Description'),
        )
            ->group(trans('Writer'))
            ->validate('htmlclean')
            ->infoText(trans('Will be rendered in the template.'));

        yield new Field\Radios(
            name: 'writer.render_images',
            label: trans('Render Images'),
        )
            ->group(trans('Writer'))
            ->options(['0' => trans('No'), '1' => trans('Yes')])
            ->selected(value: '0', action: 'create|edit')
            ->displayInline();
        
        yield new Field\Text(name: 'writer.image_width', label: trans('Max Image Width'))
            ->group(trans('Writer'))
            ->type('number')
            ->defaultValue('64')
            ->validate('numeric|minNum:10|maxNum:2000');
        
        yield new Field\Text(name: 'writer.image_height', label: trans('Max Image Height'))
            ->group(trans('Writer'))
            ->type('number')
            ->defaultValue('64')
            ->validate('numeric|minNum:10|maxNum:2000');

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
            ? sprintf('%s/%s.html', $this->storageFolder, $filename)
            : sprintf('%s.html', $filename);
        
        $ensureString = function (mixed $val): \Stringable|string|Htmlable {
            if ($val instanceof Htmlable) {
                return $val;
            }
            
            if (is_array($val) || is_object($val)) {
                return (string)json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            if (is_scalar($val)) {
                return (string)$val;
            }

            return '';
        };
        
        $templateName =
            $jobEntity->get('writer.template_name')
            ?? $this->views[$jobEntity->readerId()]
            ?? 'import-export/html/export-table';

        return new HtmlResource(
            resource: new FileStorage(storage: $storage, filename: $filename),
            view: $container->get(ViewInterface::class),
            templateName: $templateName,
            templateData: [
                'title' => (string)$jobEntity->get('writer.title', 'Export'),
                'showTitle' => $jobEntity->get('writer.show_title') === '1',
                'description' => (string)$jobEntity->get('writer.description', ''),
                'render_images' => $jobEntity->get('writer.render_images') === '1',
                'ensureString' => $ensureString,
            ],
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
        
        if ($jobEntity->get('writer.render_images') === '1') {
            $modifiers->add($this->getImageModifier($container, $jobEntity));
        }
        
        $modifiers = $this->addFileExportModifiers($modifiers, $container, $jobEntity);
        
        $modifiers = $this->addLanguageModifiers($modifiers, $container, $jobEntity);
        
        return $modifiers->add(
            new ColumnModeModifier(
                columnModes: $jobEntity->columnModes(),
            )
        );
    }
    
    /**
     * Returns a modifier that converts image-like row values into HtmlString
     * instances so they can be rendered as images in the HTML output.
     * This modifier is added only when the writer option "render_images" is enabled.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ModifierInterface
    */
    protected function getImageModifier(ContainerInterface $container, JobEntityInterface $jobEntity): ModifierInterface
    {
        $mode = $jobEntity->get('writer.language_mode', 'raw');
        $languages = $jobEntity->get('writer.languages', []);
        $imgWidth = $jobEntity->get('writer.image_width');
        $imgHeight = $jobEntity->get('writer.image_height');
                
        $imgWidth = is_numeric($imgWidth) ? (int)$imgWidth : null;
        $imgHeight = is_numeric($imgHeight) ? (int)$imgHeight : null;
        
        return new ImageHtmlModifier(
            mode: $mode,
            selectedLanguages: $languages,
            languages: $this->resolveLanguages($container),
            imgWidth: $imgWidth,
            imgHeight: $imgHeight,
            container: $container,
        );
    }
}