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
use Generator;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\ActionProcessorInterface;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Exception\ActionNotFoundException;
use Tobento\App\Crud\Exception\ActionProcessException;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\Fields;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Field\ImportableFieldInterface;
use Tobento\App\Crud\FilterProcessorInterface;
use Tobento\App\Crud\Html\Message;
use Tobento\App\Crud\Input\Input;
use Tobento\App\Crud\CrudWriteRepository;
use Tobento\App\Crud\InteractsWithRequestTrait;
use Tobento\App\ImportExport\Modifier\DotNotationToArrayModifier;
use Tobento\App\ImportExport\Modifier\ImportableFieldsModifier;
use Tobento\App\ImportExport\Modifier\UploadedFileModifier;
use Tobento\App\ImportExport\HooksInterface;
use Tobento\App\ImportExport\Queue\QueueHandlerInterface;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Writer\RepositoryWriter;
use Tobento\Service\Repository\NullRepository;
use Tobento\Service\Requester\RequesterInterface;
use Tobento\Service\Responser\ResponserInterface;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

class ImportBulkAction extends Action\AbstractAction implements Action\BulkActionInterface
{
    use InteractsWithRequestTrait;
    use Action\HasActionProcessor;
    use Action\Traits\HandleBulk;
    use Action\Traits\InteractsWithRequest;
    use Action\Traits\ConfiguresModal;

    /**
     * @var null|callable
     */
    protected $writer = null;
    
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
     * @param array<int, string> $withFields
     * @param array<int, string> $withFileFields
     * @param null|string $title
     */
    public function __construct(
        protected string $name,
        protected array $withFields,
        protected array $withFileFields = [],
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
        
        $this->view('import-export/crud/bulk/import');
        
        $this->modalButtonLabel(trans('Generate'));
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
     * Returns whether to display the button to perform the action.
     *
     * @return bool
     */
    public function displayButton(): bool
    {
        return true;
    }
    
    /**
     * Set the writer.
     *
     * @param callable $writer fn (ImportBulkAction $action, JobEntityInterface $jobEntity): RepositoryWriter
     * @return static
     */
    public function writer(callable $writer): static
    {
        $this->writer = $writer;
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
     * Create writer.
     *
     * @param JobEntityInterface $jobEntity
     * @return RepositoryWriter
     */
    public function createWriter(JobEntityInterface $jobEntity): RepositoryWriter
    {
        if (is_callable($this->writer)) {
            return ($this->writer)($this, $jobEntity);
        }
        
        $controller = $this->controller();
        $container = $this->container();
        $actionProcessor = $container->get(ActionProcessorInterface::class);
        
        // Dry run: replace the repository so no write operations are performed
        if ($jobEntity->get('options.dry_run') === '1') {
            $controller = $controller->withRepository(new NullRepository());
        }
        
        $repository = new CrudWriteRepository(
            controller: $controller,
            actionProcessor: $actionProcessor,
        )->onlyFields(...$this->withFields());
        
        return new RepositoryWriter(
            repository: $repository,
            idName: $controller->entityIdName(),
            columns: $this->withFields(),
        );
    }
    
    /**
     * Returns the with fields.
     *
     * @return array<int, string>
     */
    public function withFields(): array
    {
        return $this->withFields;
    }
    
    /**
     * Returns the with file fields.
     *
     * @return array<int, string>
     */
    public function withFileFields(): array
    {
        return $this->withFileFields;
    }
    
    /**
     * Set the modifiers.
     *
     * Replaces the default modifiers. Use createImportableFieldsModifier() to keep importing the importable fields.
     *
     * @param callable $modifiers fn (ContainerInterface $container, JobEntityInterface $jobEntity, ImportBulkAction $import): ModifiersInterface
     * @return static
     */
    public function modifiers(callable $modifiers): static
    {
        $this->modifiers = $modifiers;
        return $this;
    }
    
    /**
     * Modify fields.
     *
     * @param callable $callback
     *    fn (
     *        ActionInterface $action,
     *        FieldsInterface $fields,
     *        ImportBulkAction $import,
     *        int $step,
     *        null|JobEntityInterface
     *    ): iterable<FieldInterface>|FieldsInterface
     * @return static
     */
    public function modifyFields(callable $callback): static
    {
        $this->modifyFields = $callback;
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
            return ($this->modifiers)($container, $jobEntity, $this);
        }
        
        return new Modifier\Modifiers(
            new DotNotationToArrayModifier(),
            new Modifier\ColumnMap(map: $jobEntity->columnMap()),
            $this->createImportableFieldsModifier(),
            new UploadedFileModifier($this->withFileFields(), $container),
        );
    }
    
    /**
     * Returns the modifier converting the values of the importable fields into their input,
     * e.g. block data into new blocks. Must run after the column map modifier.
     *
     * @return ImportableFieldsModifier
     */
    public function createImportableFieldsModifier(): ImportableFieldsModifier
    {
        $action = $this->createImportFieldsAction();
        
        return new ImportableFieldsModifier(
            fields: $this->importableFields(action: $action),
            action: $action,
        );
    }
    
    /**
     * Returns the action configuring the importable fields,
     * the update action as the rows are written by the store and update actions.
     *
     * @return ActionInterface
     */
    protected function createImportFieldsAction(): ActionInterface
    {
        $action = new Action\Update();
        $action->setController($this->controller());
        $action->setContainer($this->container());
        return $action;
    }
    
    /**
     * Returns the importable fields, only the ones written by the import.
     *
     * @param ActionInterface $action
     * @return array<int, ImportableFieldInterface&FieldInterface>
     */
    protected function importableFields(ActionInterface $action): array
    {
        $fields = [];
        
        foreach ($this->controller()->getConfiguredFields(action: $action) as $field) {
            if (! $field instanceof ImportableFieldInterface) {
                continue;
            }
            
            if (!in_array($field->name(), $this->withFields(), true)) {
                continue;
            }
            
            $fields[] = $field;
        }
        
        return $fields;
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
     * @param RequesterInterface $requester
     * @param ActionProcessorInterface $actionProcessor
     * @param ResponserInterface $responser
     * @return ResponseInterface
     */
    public function handle(
        RequesterInterface $requester,
        ActionProcessorInterface $actionProcessor,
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
     * @param JobRepositoryInterface $jobRepository
     * @param QueueHandlerInterface $queueHandler
     * @param ResponserInterface $responser
     * @return ResponseInterface
     * @throws ActionProcessException
     * @psalm-suppress RedundantCondition
     * @psalm-suppress NoValue
     */
    public function processBulk(
        RequesterInterface $requester,
        JobRepositoryInterface $jobRepository,
        QueueHandlerInterface $queueHandler,
        ResponserInterface $responser
    ): null|ResponseInterface {
        // Determine Step based on job_id
        $jobId = $requester->input()->get(sprintf('%s_job_id', $this->name()));

        if (
            !empty($jobId)
            && is_numeric($jobId)
            && $job = $jobRepository->findById((int)$jobId))
        {
            // STEP 2:
            $updateAction = new Action\Update();
            $updateAction->setController($this->controller());
            $this->actionProcessor()->preprocessAction(action: $updateAction);

            $entity = $this->controller()->createEntityFromObject($job);
            $updateAction->setEntity($entity);

            // Inject request input (mapping, options, etc.)
            $updateAction->setInput($this->fetchInput(requester: $requester, action: $updateAction, fresh: true));
            
            // Build Step 2 fields
            $fields = Fields::fromIterable($this->configureFieldsStep2(action: $updateAction, jobEntity: $job));
            $updateAction->setFields($fields);

            // Validate fields
            $this->actionProcessor()->processFields(action: $updateAction, entity: $entity);

            $input = $updateAction->getInput();

            // Update job
            $jobRepository->updateById($job->id(), [
                'status'  => 'queued',
                'reader'  => $input->get(sprintf('%s_reader', $this->name()), []),
                'mapping' => $input->get(sprintf('%s_mapping', $this->name()), []),
                'options' => $input->get(sprintf('%s_options', $this->name()), []),
            ]);

            // Dispatch job to queue
            $queueHandler->handle(jobEntity: $job);
            
            $responser->messages()->add(
                level: 'success',
                message: trans('The import job ":name" has been created and will run in the background.', [
                    ':name' => $job->name(),
                ]),
            );
            
            return null;
        }
        
        // STEP 1:
        // Process action for validation e.g.
        $storeAction = new Action\Store();
        $storeAction->setController($this->controller());
        $this->actionProcessor()->preprocessAction(action: $storeAction);
        
        $storeAction->setInput($this->fetchInput(requester: $requester, action: $storeAction, fresh: true));
        
        $fields = Fields::fromIterable($this->configureFields($storeAction));
        $storeAction->setFields($fields);
        $this->actionProcessor()->processFields(action: $storeAction, entity: new Entity());
        
        $input = $storeAction->getInput();
                
        // The controller of the job, created again by the worker:
        [$controllerClass, $controllerParameters] = $this->getJobController();
        
        // Create job
        $jobEntity = $jobRepository->create([
            'name' => $input->get($this->fieldName('name'), sprintf('%s Import', ucfirst($this->controller()->resourceName()))),
            'status' => 'unconfigured',
            'reader_id' => $input->get($this->fieldName('reader_id')),
            'reader' => $input->get($this->fieldName('reader'), []),
            'writer_id' => sprintf('crud_import_writer:%s:%s', $this->name(), $controllerClass),
            'mapping' => $input->get($this->fieldName('mapping'), []),
            'options' => $input->get($this->fieldName('options'), []),
            'meta' => [
                'action_name' => $this->name(),
                'controller_parameters' => $controllerParameters,
            ],
        ]);
        
        $jobId = $jobEntity->id();
        $input->set($this->fieldName('job_id'), $jobId);
        $this->setInput($input);
        
        // Create Response
        return $responser->html(
            html: $this->renderStep2(view: $this->container()->get(ViewInterface::class), jobEntity: $jobEntity),
            code: 200,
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
        // Determine Step based on job_id
        $jobRepository = $this->container()->get(JobRepositoryInterface::class);
        $requester = $this->container()->get(RequesterInterface::class);
        $jobId = $requester->input()->get($this->fieldName('job_id'));

        if (
            !empty($jobId)
            && is_numeric($jobId)
            && $job = $jobRepository->findById((int)$jobId))
        {
            return $this->renderStep2(
                view: $view,
                jobEntity: $job
            );
        }
        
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
                'step' => 1,
            ],
        );
    }
    
    /**
     * Returns the html of step 2. MUST be escaped.
     *
     * @param ViewInterface $view
     * @param JobEntityInterface $jobEntity
     * @return string
     */
    public function renderStep2(ViewInterface $view, JobEntityInterface $jobEntity): string
    {
        $view->asset('assets/crud/live.js')->attr('type', 'module');
        
        $indexAction = $this->actions()->get('index');
        
        if (is_null($indexAction)) {
            return '';
        }
        
        $editAction = new Action\Edit();
        $editAction->setContainer($this->container());
        $editAction->setInput($indexAction->getInput());

        $entity = $this->controller()->createEntityFromObject($jobEntity);
        $editAction->setEntity($this->controller()->createEntityFromObject($jobEntity));
        
        $fields = Fields::fromIterable($this->configureFieldsStep2(action: $editAction, jobEntity: $jobEntity));
        
        $editAction->setFields($fields);
        $this->actionProcessor->processFields(action: $editAction, entity: $entity);
        $this->setFields($editAction->fields());

        return $view->render(
            view: $this->getView(),
            data: [
                'action' => $this,
                'step' => 2,
            ],
        );
    }

    /**
     * Returns the configured fields (Step 1).
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    protected function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        $fields = Fields::fromIterable($this->configureDefaultFields($action));

        if ($this->modifyFields) {
            $modified = ($this->modifyFields)($action, $fields, $this, 1, null);
            return Fields::fromIterable($modified);
        }

        return $fields;
    }
    
    /**
     * Returns the configured default fields (Step 1).
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    protected function configureDefaultFields(ActionInterface $action): iterable|FieldsInterface
    {
        yield new Field\Text(name: $this->fieldName('name'), label: trans('Import Name'))
            ->group(trans('Job'))
            ->validate('required|htmlclean')
            ->defaultValue(sprintf('%s Import', ucfirst($this->controller()->resourceName())));
        
        $registries = $action->container()->get(RegistriesInterface::class);
        
        $readerId = $action->getInput()->get($this->fieldName('reader_id'), 'json.file.reader');

        $readerFields = $registries->get($readerId)->configureFields($action);
        
        $readerFields = Fields::fromIterable($readerFields);
        
        yield new Field\Select(name: $this->fieldName('reader_id'), label: trans('Reader'))
            ->group(trans('Reader'))
            ->options($registries->readers()->names())
            ->selected($readerId)
            ->validate('required|sometimes')
            ->live(
                selectors: [sprintf('[data-field^="%s_reader."]', $this->name())],
                //selectors: ['[data-fields-group="data-mapping"]', sprintf('[data-field^="%s_reader."]', $this->name())],
            );
        
        foreach($readerFields as $readerField) {
            yield $readerField->rename($this->fieldName($readerField->name()));
        }
    }

    /**
     * Returns the configured fields for step 2.
     *
     * @param ActionInterface $action
     * @param JobEntityInterface $jobEntity
     * @return Generator<FieldInterface>
     */
    protected function configureFieldsStep2(ActionInterface $action, JobEntityInterface $jobEntity): Generator
    {
        $fields = Fields::fromIterable($this->configureDefaultFieldsStep2($action, $jobEntity));

        if ($this->modifyFields) {
            $modified = ($this->modifyFields)($action, $fields, $this, 2, $jobEntity);
            return yield from Fields::fromIterable($modified);
        }
        
        return yield from $fields;
    }
    
    /**
     * Returns the configured default fields for step 2.
     *
     * @param ActionInterface $action
     * @param JobEntityInterface $jobEntity
     * @return Generator<FieldInterface>
     */
    protected function configureDefaultFieldsStep2(ActionInterface $action, JobEntityInterface $jobEntity): Generator
    {
        $container = $action->container();
        
        yield new Field\Text(name: $this->fieldName('job_id'))
            ->group(trans('Reader'))
            ->defaultValue((string)$jobEntity->id())
            ->type('hidden');
        
        $registries = $container->get(RegistriesInterface::class);
        
        $readerId = $jobEntity->readerId();
        
        $readerFields = $registries->get($readerId)->configureFields($action);
        
        $readerFields = Fields::fromIterable($readerFields);
        
        yield new Field\Radios(
            name: $this->fieldName('options.dry_run'),
            label: trans('Dry run (no write operations)'),
        )
            ->group(trans('Options'))
            ->options(['0' => trans('No'), '1' => trans('Yes')])
            ->selected(value: '0', action: 'create|edit')
            ->displayInline();
        
        yield new Field\Select(name: $this->fieldName('reader_id'), label: trans('Reader'))
            ->group(trans('Reader'))
            ->options($registries->readers()->names())
            ->selected(value: $readerId, action: 'create|edit')
            ->disabled();
        
        foreach($readerFields as $readerField) {
            yield $readerField->rename($this->fieldName($readerField->name()));
        }
        
        yield new ImportBulkDataMappingField(
            name: $this->fieldName('mapping'),
            writer: $this->createWriter($jobEntity),
            label: trans('Data Mapping'),
        )
            ->infoText(new Message(
                text: trans('When importing, fields using dot notation (such as image.src and image.alt) are automatically grouped into a single column (e.g., image). This allows nested data to be mapped from a single source field.'),
                info: true,
                attributes: ['class' => 'mt-m'],
            ));
        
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