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
 
namespace Tobento\App\ImportExport\Controller;

use Psr\Container\ContainerInterface;
use Tobento\App\Crud\AbstractCrudController;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\ActionProcessorInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Action\ActionsInterface;
use Tobento\App\Crud\Button;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Entity\EntityInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Filter;
use Tobento\App\Crud\Filter\FiltersInterface;
use Tobento\App\Crud\Filter\FilterInterface;
use Tobento\App\Crud\Html\Message;
use Tobento\App\ImportExport\Crud\ExportBulkAction;
use Tobento\App\ImportExport\Crud\ReprocessBulkAction;
use Tobento\App\ImportExport\Crud\RowTableEditableField;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\Row\SkipRow;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\Requester\RequesterInterface;
use Tobento\Service\Support\HtmlString;
use Tobento\Service\Support\Str;
use function Tobento\App\Translation\trans;

class JobResultCrudController extends AbstractCrudController
{
    /**
     * Must be unique, lowercase and only of [a-z-] characters.
     */
    public const RESOURCE_NAME = 'import-export-results';
    
    /**
     * Create a new instance.
     *
     * @param JobResultRepositoryInterface $repository
     */
    public function __construct(
        JobResultRepositoryInterface $repository,
    ) {
        $this->repository = $repository;
    }
    
    /**
     * Returns the configured fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    protected function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        if (in_array($action->name(), ['create', 'store'])) {
            return [];
        }
        
        yield new Field\PrimaryId(name: 'id')
            ->group(trans('Job'));
        
        yield new Field\Text(name: 'job_id', label: trans('Job ID'))
            ->type('number')
            ->group(trans('Job'))
            ->disabled(action: 'edit|update');
        
        yield new Field\Select(name: 'status', label: trans('Status'))
            ->group(trans('Job'))
            ->options([
                'successful' => trans('successful'),
                'failed' => trans('failed'),
                'skipped' => trans('skipped'),
            ])
            ->formatValue(new Field\Formatter\Badge(classes: [
                'successful' => 'text-success',
                'failed' => 'text-error',
                'skipped' => 'text-info',
            ]))
            ->disabled(action: 'edit|update');

        yield new Field\Text(name: 'reason', label: trans('Reason'))
            ->group(trans('Job'))
            ->disabled(action: 'edit|update');
        
        yield new Field\Value(name: 'row_key', label: trans('Row Key'))
            ->group(trans('Job'))
            ->indexable(true)
            ->showable(true);
        
        yield new Field\Text(name: 'created_at', label: trans('Created At'))
            ->group(trans('Job'))
            ->formatValue(
                formatter: new Field\Formatter\Date(format: 'EEEE, dd. MMMM yyyy, HH:mm:ss'),
                action: 'index|show|edit',
            )
            ->disabled(action: 'edit|update');
        
        yield new Field\Textarea(name: 'result', label: trans('Result'))
            ->group(trans('Job'))
            ->disabled(action: 'edit|update');
        
        if (in_array($action->name(), ['edit', 'update'])) {

            $row = $action->entity()->get('row', []);
            $errors = $action->entity()->get('errors', []);
            
            foreach($row as $rowKey => $rowValue) {
                $rowField = new Field\Text(name: 'row.'.$rowKey, label: $rowKey)
                    ->group(trans('Row'))
                    ->optionalText(new HtmlString('<span class="text-info">'.Str::esc(trans('Original')).'</span>'))
                    ->disabled();
                
                if (isset($errors[$rowKey])) {
                    $messages = $errors[$rowKey];

                    if (is_string($messages)) {
                        $messages = [$messages];
                    }

                    $rowField->infoText(new Message(list: $messages, danger: true, attributes: ['class' => 'mt-s']));
                }

                yield $rowField;
                
                if (!is_array($rowValue)) {
                    $rowValue = is_scalar($rowValue) ? (string) $rowValue : '';
                }
                
                yield new Field\Text(name: 'row_edited.'.$rowKey, label: $rowKey)
                    ->group(trans('Row'))
                    ->optionalText(trans('Edited'))
                    ->defaultValue($rowValue)
                    ->validate('string');
            }
        } elseif ($action->name() === 'index') {
            yield new RowTableEditableField(name: 'row', label: trans('Row'))
                ->group(trans('Row'));
        } else {
            yield new Field\Value(name: 'row', label: trans('Row'))
                ->group(trans('Row'))
                ->indexable(true)
                ->showable(true)
                ->formatValue(formatter: new Field\Formatter\Str(trimWidth: 100, arrayToJson: true, pre: true));
        }
        
        if (in_array($action->name(), ['edit-row-data'])) {
            foreach ($this->getRowFieldNames($action) as $rowName) {
                yield new Field\Text(
                    name: $rowName,
                    label: ucfirst(substr($rowName, 11)),
                )->validate('string');
            }
        }
    }
    
    /**
     * Returns the configured actions.
     *
     * @return iterable<ActionInterface>|ActionsInterface
     */
    protected function configureActions(): iterable|ActionsInterface
    {
        return [
            new Action\Index(title: trans('Job Results'))
                ->removeButton('create')
                ->addButton(new Button\Link(label: trans('Edit Job'), group: 'entity')
                    ->name('edit.job')
                    ->linkToRoute('import-export.edit', function(EntityInterface $entity): null|array {
                        $jobId = $entity->get('job_id');
                        return empty($jobId) ? null : ['id' => $jobId];
                    })
                )
                ->groupButtons(
                    except: ['edit'],
                    button: new Button\Dropdown(label: '', icon: 'dots', group: 'entity')
                        ->name('more')
                        ->raw(),
                ),
            
            // Needed for dynamic bulk, but because of acl it cannot be accessed
            new Action\Create(title: trans('New Job')),
            new Action\Store(),
            
            new Action\Edit(title: trans('Edit Job Result'))
                ->ajaxButtonAction('save', true)
                ->removeButton('copy', 'new'),
            
            new Action\Update(),
            
            new Action\Delete(),
            
            new Action\DynamicBulkEdit(
                name: 'edit-row-data',
                title: trans('Edit Row Data'),
                fieldLabel: trans('Column'),
                valueLabel: trans('New Value'),
                itemsGroupName: trans('Columns to update'),
                itemsAddText: trans('Add column'),
            )
                ->dynamicFields(false)
                ->modifyInputAttributes(function (array $attributes): array {
                    // we use JSON syntax for saving, otherwise other data gets lost!
                    $flat = [];
                    foreach ($attributes['row_edited'] ?? [] as $key => $value) {
                        $flat['row_edited->'.$key] = $value;
                    }
                    return $flat;
                })
                ->field(fn ($action): array => $this->getRowFieldNames($action)),
            
            new ReprocessBulkAction(
                title: trans('Reprocess'),
            ),
            
            new ExportBulkAction(
                name: 'export',
                title: trans('Export'),
            )
                ->modifyFields(function (
                    ActionInterface $action,
                    FieldsInterface $fields,
                    ExportBulkAction $export
                ): iterable|FieldsInterface {
                    // Convert to array for modification
                    $all = $fields->all();
                    
                    // Add a custom import mode selector
                    $modeField = $export->fieldName('options.mode');
                    $all[$modeField] = new Field\Select(
                        name: $modeField,
                        label: trans('Export Mode'),
                    )
                        ->group(trans('Job'))
                        ->options([
                            'mapped' => trans('Mapped rows (default)'),
                            'original' => trans('Original rows only'),
                            'edited' => trans('Edited rows only'),
                        ])
                        ->live(
                            selectors: ['[data-fields-group="data-mapping"]'],
                        );
                    
                        // Determine selected mode (default = mapped)
                        $mode = $action->getInput()->get($modeField, 'mapped');

                        // Remove mapping field entirely if not needed
                        if ($mode !== 'mapped') {
                            unset($all[$export->fieldName('mapping')]);
                        }
                    
                    // Return new Fields instance
                    return Field\Fields::fromIterable($all);
                })
                // Apply modifiers depending on the mode:
                ->modifiers(static function (ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface {
                    // Read the selected mode from job options
                    $mode = $jobEntity->get('options.mode');

                    // Apply conditional modifiers
                    if ($mode === 'original') {
                        return new Modifier\Modifiers(
                            new Modifier\CallableModifier(function(RowInterface $row): RowInterface {
                                return new Row(
                                    key: $row->key(),
                                    attributes: $row->collection()->get('row', []),
                                );
                            }),
                        );
                    }
                    
                    if ($mode === 'edited') {
                        return new Modifier\Modifiers(
                            new Modifier\CallableModifier(function(RowInterface $row): RowInterface {
                                $collection = $row->collection();
                                $original = $collection->get('row', []);
                                $edited = $collection->get('row_edited', []);
                                
                                if ($original === $edited) {
                                    return new SkipRow(
                                        key: $row->key(),
                                        attributes: $row->collection()->get('row', []),
                                        reason: 'No attributes edited',
                                    );
                                }
                                
                                return new Row(
                                    key: $row->key(),
                                    attributes: $row->collection()->get('row_edited', []),
                                );
                            }),
                        );
                    }
                    
                    // Added by default: applies the job's column mapping for export
                    return new Modifier\Modifiers(
                        new Modifier\ColumnMap(map: $jobEntity->columnMap()),
                    );
                }),
            
            new Action\BulkDelete(),
            
            new Action\Show(trans('Job Result')),
        ];
    }
    
    /**
     * Returns the row field names.
     *
     * @param ActionInterface $action
     * @return array<int, string>
     */
    protected function getRowFieldNames(ActionInterface $action): array
    {
        $indexAction = $action->actions()->get('index');

        if (
            is_null($entity = $indexAction->entities()->first())
            && !in_array($action->name(), ['index'])
            && $action->container()->get(RequesterInterface::class)->method() !== 'GET'
        ) {
            $indexAction->setController($this);
            $actionProcessor = $action->container()->get(ActionProcessorInterface::class);
            $actionProcessor->call($indexAction->getHandler(), []);
            $entity = $indexAction->entities()->first();
        }
        
        if (is_null($entity)) {
            return [];
        }
        
        $row = $entity->get('row', []);
        
        return array_map(fn (int|string $key): string => sprintf('row_edited.%s', $key), array_keys($row));
    }
    
    /**
     * Returns the configured filters.
     *
     * @param ActionInterface $action
     * @return iterable<FilterInterface>|FiltersInterface
     */
    protected function configureFilters(ActionInterface $action): iterable|FiltersInterface
    {
        return [
            ...new Filter\Fields()
                ->fields($action->fields())
                ->except('row', 'created_at')
                ->toFilters(),
            
            new Filter\FieldsSortOrder()
                ->addDefault(name: 'created_at', value: 'desc'),
            
            new Filter\ModalButton()->group('header'),
            
            new Filter\Group(name: 'group-columns')->group('modal')->label(trans('Columns'))->open(false),
            
            new Filter\Columns()
                ->group('group-columns')
                ->default('job_id', 'status', 'reason', 'actions'),
            
            new Filter\Group(name: 'group-editable-columns')
                ->group('modal')
                ->label(trans('Editable Columns'))
                ->open(false),
            
            new Filter\EditableColumns('row')
                ->group('group-editable-columns'),
            
            new Filter\Group(name: 'group-pagination')->group('modal')->label(trans('Pagination'))->open(false),
            
            new Filter\PaginationItemsPerPage()
                ->group('group-pagination')
                ->open(false),
            
            new Filter\Pagination(maxItemsPerPage: 2000)->group('footer'),
        ];
    }
}