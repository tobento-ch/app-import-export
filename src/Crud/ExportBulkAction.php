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

use Closure;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\ActionProcessorInterface;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Exception\ActionNotFoundException;
use Tobento\App\Crud\Exception\ActionProcessException;
use Tobento\App\Crud\Exception\ValidationException;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\ExportableFieldInterface;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\Fields;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\FilterProcessorInterface;
use Tobento\App\Crud\Input\Input;
use Tobento\App\Crud\InteractsWithRequestTrait;
use Tobento\App\ImportExport\HooksInterface;
use Tobento\App\ImportExport\Queue\QueueHandlerInterface;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader\RepositoryReader;
use Tobento\Service\Requester\RequesterInterface;
use Tobento\Service\Responser\ResponserInterface;
use Tobento\Service\View\ViewInterface;
use Throwable;
use function Tobento\App\Translation\trans;

class ExportBulkAction extends Action\AbstractAction implements Action\BulkActionInterface
{
    use InteractsWithRequestTrait;
    use Action\HasActionProcessor;
    use Action\Traits\HandleBulk;
    use Action\Traits\InteractsWithRequest;
    use Action\Traits\ConfiguresModal;

    /**
     * @var null|callable
     */
    protected $reader = null;
    
    /**
     * @var null|callable
     */
    protected $modifiers = null;
    
    /**
     * @var null|callable
     */    
    protected $modifyFields = null;
    
    /**
     * @var null|callable
     */
    protected $jobController = null;
    
    /**
     * Create a new instance.
     *
     * @param string $name Must be sluggable and only of [a-z-] characters.
     * @param null|string $title
     */
    public function __construct(
        protected string $name,
        null|string $title = null,
    ) {
        if ((bool) preg_match('/^[a-z-_.]+$/u', $name) === false) {
            throw new \InvalidArgumentException(
                sprintf('The name %s must only contain [a-z-_.] characters', $name)
            );
        }
        
        $this->title = $title ?: $name;
        $this->route('{name}.bulk', function(): array {
            return ['name' => $this->name()];
        });
        
        $this->linkToAction('index');
        
        $this->view('crud/bulk/modal');
        
        $this->modalButtonLabel(trans('Run'));
        $this->modalPosition('top');
    }
    
    /**
     * Returns the name. Must be sluggable and only of [a-z-] characters.
     *
     * @return string
     */
    public function name(): string
    {
        return $this->name;
    }
    
    /**
     * Returns a namespaced field name for this action.
     *
     * @param string $suffix Field-specific suffix.
     * @return string
     */
    public function fieldName(string $suffix): string
    {
        return $this->name() . '_' . $suffix;
    }
    
    /**
     * Set the reader.
     *
     * @param callable $reader fn (ExportBulkAction $action, JobEntityInterface $jobEntity): RepositoryReader
     * @return static
     */
    public function reader(callable $reader): static
    {
        $this->reader = $reader;
        return $this;
    }
    
    /**
     * Set the controller of the jobs, to create it outside of the request, e.g. in the queue worker.
     * Without, the class of the controller is used.
     *
     * @param callable $controller fn (): array{0: class-string, 1: array<string, mixed>} The class and its parameters.
     * @return static
     */
    public function jobController(callable $controller): static
    {
        $this->jobController = $controller;
        return $this;
    }
    
    /**
     * Returns the controller class and its parameters of the jobs.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function getJobController(): array
    {
        if (is_callable($this->jobController)) {
            $jobController = ($this->jobController)();
            
            if (
                is_array($jobController)
                && is_string($jobController[0] ?? null)
                && is_array($jobController[1] ?? [])
            ) {
                return [$jobController[0], $jobController[1] ?? []];
            }
        }
        
        return [$this->controller()::class, []];
    }

    /**
     * Create reader.
     * The default reader adds the export values of the exportable fields to each row,
     * e.g. the values stored in a pivot table. Without a column map (the modal, rendered with the index page),
     * only their keys are added for the mapping, so no values are read.
     *
     * @param JobEntityInterface $jobEntity
     * @return RepositoryReader
     */
    public function createReader(JobEntityInterface $jobEntity): RepositoryReader
    {
        if (is_callable($this->reader)) {
            return ($this->reader)($this, $jobEntity);
        }

        $controller = $this->controller();
        $action = $this->createExportFieldsAction();
        $fields = $this->exportableFields(action: $action, jobEntity: $jobEntity);
        $preview = empty($jobEntity->columnMap());
        
        return new RepositoryReader(
            repository: $controller->repository(),
            where: [],
            orderBy: [],
            objectToArray: static function (object $object) use ($controller, $action, $fields, $preview): array {
                $entity = $controller->createEntityFromObject($object);
                $row = $entity->toArray();
                
                // on every row, so the columns of the first row include them,
                // in the modal only the key for the mapping, the values are read by the job only:
                foreach ($fields as $field) {
                    $row[$field->name()] = $preview
                        ? []
                        : $field->exportValue(entity: $entity, action: $action);
                }
                
                return $row;
            },
            previewRows: 3,
        );
    }
    
    /**
     * Returns the action configuring the exportable fields,
     * the edit action as the import writes the fields back by the update action.
     *
     * @return ActionInterface
     */
    protected function createExportFieldsAction(): ActionInterface
    {
        $action = new Action\Edit();
        $action->setController($this->controller());
        $action->setContainer($this->container());
        return $action;
    }
    
    /**
     * Returns the exportable fields, only the mapped ones of a job.
     *
     * @param ActionInterface $action
     * @param JobEntityInterface $jobEntity
     * @return array<int, ExportableFieldInterface&FieldInterface>
     */
    protected function exportableFields(ActionInterface $action, JobEntityInterface $jobEntity): array
    {
        // the reader columns of the mapping, none in the modal as there is no job yet:
        $mapped = array_keys($jobEntity->columnMap());
        $fields = [];
        
        foreach ($this->controller()->getConfiguredFields(action: $action) as $field) {
            if (! $field instanceof ExportableFieldInterface) {
                continue;
            }
            
            if (!empty($mapped) && !in_array($field->name(), $mapped, true)) {
                continue;
            }
            
            $fields[] = $field;
        }
        
        return $fields;
    }
    
    /**
     * Set the modifiers.
     *
     * @param callable $modifiers fn (ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface
     * @return static
     */
    public function modifiers(callable $modifiers): static
    {
        $this->modifiers = $modifiers;
        return $this;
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
        if (is_callable($this->modifiers)) {
            return ($this->modifiers)($container, $jobEntity);
        }

        return new Modifier\Modifiers();
    }
    
    /**
     * Modify fields.
     *
     * @param callable $callback
     *    fn (
     *        ActionInterface $action,
     *        FieldsInterface $fields,
     *        ExportBulkAction $export
     *    ): iterable<FieldInterface>|FieldsInterface
     * @return static
     */
    public function modifyFields(callable $callback): static
    {
        $this->modifyFields = $callback;
        return $this;
    }
    
    /**
     * Returns the handler processing the action.
     *
     * @return callable(mixed...): \Psr\Http\Message\ResponseInterface
     */
    public function getHandler(): callable
    {
        return [$this, 'handle'];
    }
    
    /**
     * Handle action.
     *
     * @param ActionProcessorInterface $actionProcessor
     * @param RequesterInterface $requester
     * @param ResponserInterface $responser
     * @return ResponseInterface
     */
    public function handle(
        ActionProcessorInterface $actionProcessor,
        RequesterInterface $requester,
        ResponserInterface $responser,
    ): ResponseInterface {
        
        $actionProcessor->preprocessAction(action: $this);
        
        // 1. Detect live request FIRST
        if ($this->isLiveRequest($requester)) {
            
            $actions = $this->actions();
            $controller = $this->controller();
            $container = $this->container();
            
            $this->setInput($this->fetchInput(requester: $requester, action: $this, fresh: true));
            
            $createAction = new Action\Create();
            $createAction->setInput($this->getInput());
            $createAction->setContainer($container);
            $createAction->setController($controller);

            $this->setActions(new Action\Actions(
                $createAction,
                $actions->get('index'),
            ));
            
            $this->setActionProcessor($actionProcessor);
            
            return $responser->json([
                'status' => 200,
                'html' => $this->render(view: $container->get(ViewInterface::class)),
            ]);
        }    
        
        // 2. Normal (non-live) request
        return $this->handleBulk(
            action: $this,
            actionProcessor: $actionProcessor,
            requester: $requester,
            responser: $responser,
        );
    }
    
    /**
     * Returns the process bulk action.
     *
     * @return callable
     */
    public function getBulkProcessAction(): callable
    {
        return [$this, 'processBulk'];
    }
    
    /**
     * Process bulk action.
     *
     * @param RequesterInterface $requester
     * @param FilterProcessorInterface $filterProcessor
     * @param JobRepositoryInterface $jobRepository
     * @param QueueHandlerInterface $queueHandler
     * @param ResponserInterface $responser
     * @return void
     * @throws ActionProcessException
     * @psalm-suppress RedundantCondition
     * @psalm-suppress NoValue
     */
    public function processBulk(
        RequesterInterface $requester,
        FilterProcessorInterface $filterProcessor,
        JobRepositoryInterface $jobRepository,
        QueueHandlerInterface $queueHandler,
        ResponserInterface $responser
    ): void {
        // Process action for validation e.g.
        $storeAction = new Action\Store();
        $storeAction->setController($this->controller());
        $this->actionProcessor()->preprocessAction(action: $storeAction);
        
        $storeAction->setInput($this->fetchInput(requester: $requester, action: $storeAction, fresh: true));
        
        $fields = Fields::fromIterable($this->configureFields($storeAction));
        $storeAction->setFields($fields);
        
        $this->actionProcessor()->processFields(action: $storeAction, entity: new Entity());
        
        // Get Index action for filters
        $indexAction = $this->actions()->get('index');
        
        if (is_null($indexAction)) {
            throw new ActionNotFoundException(actionName: 'index');
        }
        
        $indexAction->setFields($this->controller()->getConfiguredFields(action: $indexAction));
        
        // Handle filters:
        $filters = $this->controller()->getConfiguredFilters($indexAction);
        $filters = $filterProcessor->processFilters(filters: $filters, action: $indexAction);
        
        $input = $storeAction->getInput();

        // The controller of the job, created again by the worker:
        [$controllerClass, $controllerParameters] = $this->getJobController();
        
        // Create job
        $jobEntity = $jobRepository->create([
            'name' => $input->get($this->fieldName('name'), sprintf('%s Export', ucfirst($this->controller()->resourceName()))),
            'status' => 'queued',
            'reader_id' => sprintf('crud_export_reader:%s:%s', $this->name(), $controllerClass),
            'writer_id' => $input->get($this->fieldName('writer_id')),
            'writer' => $input->get($this->fieldName('writer'), []),
            'mapping' => $input->get($this->fieldName('mapping'), []),
            'options' => $input->get($this->fieldName('options'), []),
            'meta' => [
                'action_name' => $this->name(),
                'controller_parameters' => $controllerParameters,
                'selection_mode' => $input->get($this->fieldName('selection_mode'), 'ids'), // or filtered
                'ids' => $input->get('ids', []),
                'filters' => [
                    'where' => $filters->getWhereParameters(),
                    'orderBy' => $filters->getOrderByParameters(),
                    'limit' => $filters->getLimitParameter(),
                ],
            ],
        ]);
        
        // Push to queue
        $queueHandler->handle(jobEntity: $jobEntity);
        
        $responser->messages()->add(
            level: 'success',
            message: trans('The export job ":name" has been created and will run in the background.', [
                ':name' => $jobEntity->name(),
            ]),
        );
    }
    
    /**
     * Returns the html of action. MUST be escaped.
     *
     * @param ViewInterface $view
     * @return string
     */
    public function render(ViewInterface $view): string
    {
        $view->asset('assets/crud/live.js')->attr('type', 'module');
        
        $indexAction = $this->actions()->get('index');
        
        if (is_null($indexAction)) {
            return '';
        }
        
        $createAction = $this->actions()->get('create');
        
        if (is_null($createAction)) {
            $createAction = new Action\Create();
            $createAction->setInput($indexAction->getInput());
        }
        
        $createAction->setContainer($this->container());
        $fields = Fields::fromIterable($this->configureFields($createAction));
        $createAction->setFields($fields);
        
        $this->actionProcessor->processFields(action: $createAction, entity: new Entity());
        $this->setFields($createAction->fields());
        
        return $view->render(
            view: $this->getView(),
            data: [
                'action' => $this,
            ],
        );
    }
    
    /**
     * Returns whether to display the button to perform the action.
     *
     * @return bool
     */
    public function displayButton(): bool
    {
        return true;
    }

    /**
     * Returns the configured fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    protected function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        $fields = Fields::fromIterable($this->configureDefaultFields($action));

        if ($this->modifyFields) {
            $modified = ($this->modifyFields)($action, $fields, $this);
            return Fields::fromIterable($modified);
        }

        return $fields;
    }
    
    /**
     * Returns the configured default fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    protected function configureDefaultFields(ActionInterface $action): iterable|FieldsInterface
    {
        yield new Field\Text(name: $this->fieldName('name'), label: trans('Export Name'))
            ->group(trans('Job'))
            ->validate('required|htmlclean')
            ->defaultValue(sprintf('%s Export', ucfirst($this->controller()->resourceName())));
        
        yield new Field\Select(name: $this->fieldName('selection_mode'), label: trans('Rows to Export'))
            ->group(trans('Job'))
            ->options([
                'ids' => trans('Selected Rows'),
                'filtered' => trans('All Filtered Rows'),
            ]);
        
        $registries = $action->container()->get(RegistriesInterface::class);
                
        $writerId = $action->getInput()->get($this->fieldName('writer_id'), 'json.file.storage.writer');
        
        $writerFields = $registries->get($writerId)->configureFields($action);
                
        $writerFields = Fields::fromIterable($writerFields);
        
        yield new Field\Select(name: $this->fieldName('writer_id'), label: trans('Writer'))
            ->group(trans('Writer'))
            ->options($registries->writers()->names())
            ->selected($writerId)
            ->validate('required|sometimes')
            ->live(
                selectors: [sprintf('[data-field^="%s_writer."]', $this->name())],
            );
        
        foreach($writerFields as $writerField) {
            yield $writerField->rename($this->fieldName($writerField->name()));
        }
        
        yield new ExportBulkDataMappingField(
            name: $this->fieldName('mapping'),
            reader: $this->createReader(new JobEntity([])),
            writerIdName: $this->fieldName('writer_id'),
            label: trans('Data Mapping'),
        );
        
        $hooks = $action->container()->get(HooksInterface::class);
        
        foreach ($hooks->groupNames() as $groupKey => $group) {

            $options = [];
            $selected = [];

            foreach ($hooks->group($group) as $hookKey => $hook) {
                $options[$hookKey] = $hook->name();

                if ($hook->defaultSelected()) {
                    $selected[] = $hookKey;
                }
            }

            yield new Field\Checkboxes(
                name: $this->fieldName(sprintf('options.hooks.%s', $groupKey)),
                label: $group
            )
                ->group(trans('Hooks'))
                ->options($options)
                ->selected(value: $selected, action: 'create|edit');
        }
    }
}