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
use Tobento\Service\Pdf\Enums\Paper;
use Tobento\Service\Pdf\Enums\Orientation;
use Tobento\Service\Pdf\Pdf;
use Tobento\Service\Pdf\PdfGeneratorInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifierInterface;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\ReadWrite\Writer\Resource\FileStorage;
use Tobento\Service\ReadWrite\Writer;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\Support\Htmlable;
use function Tobento\App\Translation\trans;

class PdfFileStorageWriter extends AbstractFileStorageWriter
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
            'import-export/pdf/export-table'   => trans('Table Layout'),
            'import-export/pdf/export-cards'   => trans('Card Layout'),
            'import-export/pdf/export-minimal' => trans('Minimal Layout'),
        ];
    }
    
    /**
     * Returns the supported file extensions.
     *
     * @return array<array-key, string>
     */
    protected function supportedFileExtensions(): array
    {
        return ['pdf'];
    }
    
    /**
     * Returns the allowed file extensions.
     *
     * @return array<array-key, string>
     */
    protected function allowedFileExtensions(): array
    {
        return ['pdf'];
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
        
        yield new Field\Select(name: 'writer.paper', label: trans('Paper'))
            ->group(trans('Writer'))
            ->options([
                'A4' => trans('A4'),
                'A3' => trans('A3'),
                'A5' => trans('A5'),
            ]);
        
        yield new Field\Select(
            name: 'writer.orientation',
            label: trans('Orientation'),
        )
            ->group(trans('Writer'))
            ->options([
                Orientation::PORTRAIT->value => trans('Portrait'),
                Orientation::LANDSCAPE->value => trans('Landscape'),
            ]);
        
        yield new Field\Text(
            name: 'writer.margin',
            label: trans('Margin (mm)'),
        )
            ->group(trans('Writer'))
            ->type('number')
            ->defaultValue('10')
            ->validate('digit|minNum:0|maxNum:50');
        
        yield new Field\Select(
            name: 'writer.dpi',
            label: trans('DPI'),
        )
            ->group(trans('Writer'))
            ->options([
                '72'  => trans(':value DPI', [':value' => '72']),
                '150' => trans(':value DPI', [':value' => '150']),
                '300' => trans(':value DPI', [':value' => '300']),
                '600' => trans(':value DPI', [':value' => '600']),
            ])
            ->selected('300');
        
        yield new Field\Select(
            name: 'writer.pagination_format',
            label: trans('Pagination Format'),
        )
            ->group(trans('Writer'))
            ->options([
                'page' => '{PAGE}',
                'page_text' => trans('Page {PAGE}'),
                'page_total' => '{PAGE}/{PAGES}',
                'page_text_total' => trans('Page {PAGE} of {PAGES}'),
                'page_dash_total' => '{PAGE} – {PAGES}',
            ])
            ->emptyOption(value: 'none', label: '---');
        
        yield new Field\Select(
            name: 'writer.compression',
            label: trans('Compression'),
        )
            ->group(trans('Writer'))
            ->options([
                '0' => trans('0 (No compression)'),
                '3' => '3',
                '6' => '6',
                '9' => trans('9 (Maximum compression)'),
            ])
            ->selected(['6']);
        
        yield new Field\Text(
            name: 'writer.password',
            label: trans('Password Protection'),
        )
            ->group(trans('Writer'))
            ->type('password')
            ->attributes(['autocomplete' => 'new-password'])
            ->infoText(trans('Set a password required to open the PDF. Leave empty for no protection.'));
        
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
        
        $filename = $jobEntity->get('writer.filename');
        $filename = is_string($filename) ? $filename : 'items';

        $filename = $this->storageFolder
            ? sprintf('%s/%s.pdf', $this->storageFolder, $filename)
            : sprintf('%s.pdf', $filename);
        
        $pdfGenerator = $container->get(PdfGeneratorInterface::class);
        
        $paper = $jobEntity->get('writer.paper', 'A4');
        $orientation = $jobEntity->get('writer.orientation', Orientation::PORTRAIT->value);
        $margin = $jobEntity->get('writer.margin', '10');
        $dpi = (int)$jobEntity->get('writer.dpi', '300');
        $compression = (int)$jobEntity->get('writer.compression', 6);
        
        $pdf = new Pdf()
            ->paper(Paper::from($paper))
            ->orientation(Orientation::from($orientation))
            ->margins(
                top: sprintf('%smm', $margin),
                right: sprintf('%smm', $margin),
                bottom: sprintf('%smm', $margin),
                left: sprintf('%smm', $margin),
            )
            ->dpi($dpi)
            ->compression($compression);

        $formatKey = $jobEntity->get('writer.pagination_format', 'none');
        
        if ($formatKey !== 'none') {
            $formats = [
                'page' => '{PAGE}',
                'page_text' => trans('Page {PAGE}'),
                'page_total' => '{PAGE}/{PAGES}',
                'page_text_total' => trans('Page {PAGE} of {PAGES}'),
                'page_dash_total' => '{PAGE} – {PAGES}',
            ];

            $format = $formats[$formatKey] ?? '{PAGE}';

            $pdf->pagination($format);
        }
                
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
            ?? 'import-export/pdf/export-table';
        
        return new Writer\PdfResource(
            resource: new FileStorage(storage: $storage, filename: $filename),
            pdfGenerator: $pdfGenerator,
            templateName: $templateName,
            templateData: [
                'title' => $jobEntity->get('writer.title', 'Export'),
                'showTitle' => $jobEntity->get('writer.show_title') === '1',
                'description' => (string)$jobEntity->get('writer.description', ''),
                'ensureString' => $ensureString,
            ],
            pdf: $pdf,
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
     * instances so they can be rendered as images in the PDF output.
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