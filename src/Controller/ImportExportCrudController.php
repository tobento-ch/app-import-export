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

use Tobento\App\Crud\AbstractCrudController;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Action\ActionsInterface;
use Tobento\App\Crud\Button;
use Tobento\App\Crud\Button\ButtonInterface;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Entity\EntityInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\Fields;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Filter;
use Tobento\App\Crud\Filter\FiltersInterface;
use Tobento\App\Crud\Filter\FilterInterface;
use Tobento\App\Crud\Html\Message;
use Tobento\App\Crud\Input\InputInterface;
use Tobento\App\Http\Exception\ForbiddenException;
use Tobento\App\Http\Exception\HttpException;
use Tobento\App\ImportExport\Crud\DataMappingField;
use Tobento\App\ImportExport\HooksInterface;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\User\AddressRepositoryInterface;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

class ImportExportCrudController extends AbstractCrudController
{
    /**
     * Must be unique, lowercase and only of [a-z-] characters.
     */
    public const RESOURCE_NAME = 'import-export';
    
    /**
     * Create a new JobCrudController instance.
     *
     * @param JobRepositoryInterface $repository
     * @param RegistriesInterface $registries
     */
    public function __construct(
        JobRepositoryInterface $repository,
        protected RegistriesInterface $registries,
        protected HooksInterface $hooks,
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
        if  ($action->name() === 'index') {
            
            yield new Field\PrimaryId(name: 'id');
            
            yield new Field\Select(name: 'status', label: trans('Status'))
                ->options([
                    'unconfigured' => trans('unconfigured'),
                    'ready' => trans('ready'),
                    'queued' => trans('queued'),
                    'processing' => trans('processing'),
                    'completed' => trans('completed'),
                    'failed' => trans('failed'),
                ])
                ->formatValue(new Field\Formatter\Badge(classes: [
                    'unconfigured' => 'text-black',
                    'ready' => 'text-info',
                    'queued' => 'text-warning',
                    'processing' => 'text-highlight',
                    'completed' => 'text-success',
                    'failed' => 'text-error',
                ]));
            
            yield new Field\Text(name: 'name', label: trans('Name'));
            
            yield new Field\Value(name: 'rows', label: trans('Rows'))
                ->indexable(true)
                ->formatValue(fn (mixed $value) => is_array($value) ? new Message()->keyedList($value) : '');
            
            yield new Field\Text(name: 'run_at', label: trans('Run At'))
                ->formatValue(new Field\Formatter\Date(format: 'EEEE, dd. MMMM yyyy, HH:mm'));
            
            yield new Field\Text(name: 'runtime_seconds', label: trans('Runtime In Seconds'));
            
            yield new Field\Select(name: 'user_id', label: trans('Created by User'))
                ->options(
                    fn (AddressRepositoryInterface $repo) => 
                    $repo->findColumn('name', 'user_id', ['key' => 'primary'])+['0' => '-']
                )
                ->emptyOption(value: 'none', label: '---')
                ->optionalText('')
                ->disabled();

            return;    
        }

        $readerId = $action->getInput()->get('reader_id', (string)$this->registries->readers()->firstId());
        $writerId = $action->getInput()->get('writer_id', (string)$this->registries->writers()->firstId());
        
        if (in_array($action->name(), ['edit', 'update', 'delete'])) {
            $readerId = $action->entity()->get('reader_id', '');
            $writerId = $action->entity()->get('writer_id', '');
        }
        
        if (! $this->registries->has($readerId)) {
            throw new HttpException(
                statusCode: 403,
                message: 'Registry ID :id not found.',
            )->withMessageParams([
                ':id' => $readerId,
            ]);
        }

        if (! $this->registries->has($writerId)) {
            throw new HttpException(
                statusCode: 403,
                message: 'Registry ID :id not found.',
            )->withMessageParams([
                ':id' => $writerId,
            ]);
        }
        
        yield new Field\PrimaryId(name: 'id')
            ->group(trans('Job'));
        
        yield new Field\Text(name: 'name', label: trans('Name'))
            ->group(trans('Job'))
            ->validate('required|string|htmlclean|maxLen:200');
        
        // Status
        if (in_array($action->name(), ['create', 'store'])) {
            yield new Field\Value(name: 'status', label: trans('Status'))
                ->group(trans('Job'))
                ->value('unconfigured');
        } elseif ($action->name() === 'update') {

            $statusValue = $action->entity()->get('status', 'ready');
            $statusValue = $statusValue === 'unconfigured' ? 'ready' : $statusValue;
            
            yield new Field\Value(name: 'status', label: trans('Status'))
                ->group(trans('Job'))
                ->value($statusValue);
        } else {
            yield new Field\Select(name: 'status', label: trans('Status'))
                ->group(trans('Job'))
                ->options([
                    'unconfigured' => trans('unconfigured'),
                    'ready' => trans('ready'),
                    'queued' => trans('queued'),
                    'processing' => trans('processing'),
                    'completed' => trans('completed'),
                    'failed' => trans('failed'),
                ])
                ->disabled();
        }
        
        yield new Field\Html(name: 'rows')
            ->group(trans('Job'))
            ->content(function (Field\Html $field, ViewInterface $view) use ($action): string {
                if (!in_array($action->name(), ['index', 'edit'])) {
                    return '';
                }
                $rows = $field->entity()->get('rows');
                return $view->render('crud/field/show/field', [
                    'field' => $field,
                    'renderLabel' => true,
                    'text' => is_array($rows) ? new Message()->keyedList($rows) : '',
                ]);
            })
            ->hidden(
                hidden: function (ActionInterface $action, FieldInterface $field): bool {
                    return empty($field->entity()->get('rows'));
                },
                action: 'edit'
            );
        
        $readerFields = $this->registries->get($readerId)->configureFields($action);
        $readerFields = Fields::fromIterable($readerFields);
        
        yield new Field\Select(name: 'reader_id', label: trans('Reader'))
            ->group(trans('Reader'))
            ->options($this->registries->readers()->names())
            ->disabled(action: 'edit|update')
            ->validate('required|sometimes')
            ->live(
                selectors: ['[data-field^="reader."]'],
            );
        
        foreach($readerFields as $readerField) {
            yield $readerField;
        }
        
        $writerFields = $this->registries->get($writerId)->configureFields($action);
        $writerFields = Fields::fromIterable($writerFields);
        
        yield new Field\Select(name: 'writer_id', label: trans('Writer'))
            ->group(trans('Writer'))
            ->options($this->registries->writers()->names())
            ->disabled(action: 'edit|update')
            ->validate('required|sometimes')
            ->live(
                selectors: ['[data-field^="writer."]'],
            );
        
        foreach($writerFields as $writerField) {
            yield $writerField;
        }
        
        if (in_array($action->name(), ['edit', 'update'])) {
            yield new DataMappingField(label: trans('Data Mapping'));
            
            foreach ($this->hooks->groupNames() as $groupKey => $group) {

                $options = [];
                $selected = [];

                foreach ($this->hooks->group($group) as $hookKey => $hook) {
                    $options[$hookKey] = $hook->name();

                    if ($hook->defaultSelected()) {
                        $selected[] = $hookKey;
                    }
                }

                yield new Field\Checkboxes(
                    name: 'options.hooks.'.$groupKey,
                    label: $group
                )
                    ->group(trans('Hooks'))
                    ->options($options)
                    ->selected(value: $selected, action: 'edit');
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
            new Action\Index(title: trans('Import & Export Jobs'))
                ->addButton(new Button\Form(label: trans('Run'), group: 'entity')
                    ->name('run')
                    ->linkToRoute('import-export.run', function(EntityInterface $entity): array {
                        return ['id' => $entity->id()];
                    })
                    ->raw()
                    ->ajaxAction()
                )
                ->modifyButton('run', function(ButtonInterface $button, EntityInterface $entity): void {
                    if (in_array($entity->get('status'), ['completed', 'failed'])) {
                        $button
                            ->label(trans('Rerun'))
                            ->askConfirmation(trans('Are you sure you want to rerun this job? Depending on the writer, this may re-import or overwrite data.'));
                    }
                })
                ->addButton(new Button\Link(label: trans('Results'), group: 'entity')
                    ->name('results')
                    ->linkToRoute('import-export-results.index', function(EntityInterface $entity): array {
                        return ['filter' => ['field' => ['job_id' => $entity->id()]]];
                    })
                    ->raw()
                )
                ->removeButton('copy')
                ->groupButtons(
                    except: ['edit', 'run'],
                    button: new Button\Dropdown(label: '', icon: 'dots', group: 'entity')
                        ->name('more')
                        ->raw(),
                )
                ->displayButtonIf('edit', function(EntityInterface $entity) {
                    return !in_array($entity->get('status'), ['queued', 'processing']);
                })
                ->displayButtonIf('delete', function(EntityInterface $entity) {
                    return !in_array($entity->get('status'), ['queued', 'processing']);
                })
                ->displayButtonIf('run', function(EntityInterface $entity) {
                    return in_array($entity->get('status'), ['ready', 'completed']);
                }),
            
            new Action\Create(title: trans('New Job'))
                ->removeButton('copy', 'new'),
            
            new Action\Store(),
            
            new Action\Edit(title: trans('Edit Job'))
                ->ajaxButtonAction('save', false)
                ->removeButton('copy', 'new'),
            
            new Action\Update(),
            
            new Action\Delete(),
            
            new Action\BulkDelete(),
        ];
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
                ->except('rows', 'run_at', 'runtime_seconds')
                ->toFilters(),
            
            new Filter\FieldsSortOrder(),
            
            new Filter\ModalButton()->group('header'),
            
            new Filter\Group(name: 'group-columns')->group('modal')->label(trans('Columns'))->open(false),
            
            new Filter\Columns()
                ->group('group-columns')
                ->default('name', 'status', 'actions'),
            
            new Filter\Group(name: 'group-pagination')->group('modal')->label(trans('Pagination'))->open(false),
            
            new Filter\PaginationItemsPerPage()
                ->group('group-pagination')
                ->open(false),
            
            new Filter\Pagination()->group('footer'),
        ];
    }
    
    /**
     * Determines if action is processable.
     *
     * @param ActionInterface $action
     * @return void
     * @throws \Throwable
     */
    public function isActionProcessable(ActionInterface $action): void
    {
        if (
            in_array($action->name(), ['edit', 'update', 'delete', 'bulk-delete'])
            && in_array($action->entity()->get('status'), ['queued', 'processing'])
        ) {
            throw new ForbiddenException(trans('You cannot edit or delete resources while they are queued or processing.'));
        }
        
        parent::isActionProcessable(action: $action);
    }
}