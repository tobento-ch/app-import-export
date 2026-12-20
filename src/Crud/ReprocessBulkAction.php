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

use Psr\Http\Message\ResponseInterface;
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
use Tobento\App\Crud\Filter;
use Tobento\App\Crud\FilterProcessorInterface;
use Tobento\App\Crud\Input\Input;
use Tobento\App\ImportExport\Queue\QueueHandlerInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\Service\Requester\RequesterInterface;
use Tobento\Service\Responser\ResponserInterface;
use Tobento\Service\View\ViewInterface;
use function Tobento\App\Translation\trans;

/**
 * Bulk action for reprocessing job results.
 *
 * This action is used exclusively within the JobResultCrudController.
 * It creates new import/export jobs based on existing job result entries,
 * using the "reprocess.reader" to feed rows back into the pipeline.
 *
 * The action supports two selection modes:
 * - "ids": reprocess only the explicitly selected job result rows.
 * - "filtered": reprocess all rows matching the current index filters.
 *
 * For each distinct original job_id found in the selected/filtered results,
 * a new queued job is created. Writer configuration, mapping, and options
 * are inherited from the original job, while the reader is always replaced
 * with "reprocess.reader".
 *
 * This action is not intended for use with any other CRUD controller.
 */
final class ReprocessBulkAction extends Action\AbstractAction implements Action\BulkActionInterface
{
    use Action\HasActionProcessor;
    use Action\Traits\HandleBulk;
    use Action\Traits\InteractsWithRequest;
    use Action\Traits\ConfiguresModal;
    
    /**
     * Create a new instance.
     *
     * @param string $name Must be sluggable and only of [a-z-] characters.
     * @param null|string $title
     */
    public function __construct(
        protected string $name = 'reprocess',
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
     * @param JobResultRepositoryInterface $jobResultRepository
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
        JobResultRepositoryInterface $jobResultRepository,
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
        
        // Get input data
        $input = $storeAction->getInput();
        $selectionMode = $input->get($this->fieldName('selection_mode'), 'ids'); // or filtered

        // Ids selection mode
        if ($selectionMode === 'ids') {
            $filters = new Filter\Filters();
            $ids = $input->get('ids', []);
            $jobIds = $jobResultRepository->findDistinctJobIdsByIds($ids);
        } else {
            // filtered selection mode
            // Get Index action for filters
            $indexAction = $this->actions()->get('index');

            if (is_null($indexAction)) {
                throw new ActionNotFoundException(actionName: 'index');
            }

            $indexAction->setFields($this->controller()->getConfiguredFields(action: $indexAction));

            // Handle filters:
            $filters = $this->controller()->getConfiguredFilters($indexAction);
            $filters = $filterProcessor->processFilters(filters: $filters, action: $indexAction);

            $ids = [];
            $jobIds = $jobResultRepository->findDistinctJobIdsByFilters($filters);
        }
        
        // Create job
        $createdCount = 0;
        
        foreach ($jobIds as $jobId) {
            
            $originalJob = $jobRepository->findById($jobId);

            if (is_null($originalJob)) {
                $responser->messages()->add(
                    level: 'info',
                    message: trans('The original job (ID :id) no longer exists and was skipped.', [':id' => $jobId]),
                );
                continue;
            }
            
            $jobEntity = $jobRepository->create([
                'name' => sprintf('Reprocess of Job ID #%d', $jobId),
                'status' => 'queued',
                
                // Always use the reprocess reader
                'reader_id' => 'reprocess.reader',
                'reader' => [],
                
                // Inherit from original job
                'writer_id' => $originalJob->writerId(),
                'writer' => $originalJob->get('writer', []),
                'mapping' => $originalJob->get('mapping', []),
                'options' => $originalJob->get('options', []),

                'meta' => [
                    'action_name' => $this->name(),
                    // the controller of the original job, created again by the worker:
                    'controller_parameters' => $originalJob->get('meta.controller_parameters', []),
                    'original_job_id' => $jobId,
                    'selection_mode' => $selectionMode, // or filtered
                    'ids' => $ids,
                    'filters' => [
                        'where' => $filters->getWhereParameters(),
                        'orderBy' => $filters->getOrderByParameters(),
                        'limit' => $filters->getLimitParameter(),
                    ],
                ],
            ]);
            
            // Push to queue
            $queueHandler->handle(jobEntity: $jobEntity);
            
            $createdCount++;
        }
        
        if ($createdCount > 0) {
            $responser->messages()->add(
                level: 'success',
                message: trans(':count reprocess job(s) have been created and will run in the background.', [
                    ':count' => $createdCount,
                ]),
            );
        }
    }
    
    /**
     * Returns the html of action. MUST be escaped.
     *
     * @param ViewInterface $view
     * @return string
     */
    public function render(ViewInterface $view): string
    {
        $indexAction = $this->actions()->get('index');
        
        if (is_null($indexAction)) {
            return '';
        }
        
        $createAction = new Action\Create();
        $createAction->setContainer($indexAction->container());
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
     * Returns the configured fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    protected function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        yield new Field\Select(name: $this->fieldName('selection_mode'), label: trans('Rows to Reprocess'))
            ->group(trans('Reprocess'))
            ->options([
                'ids' => trans('Selected Rows'),
                'filtered' => trans('All Filtered Rows'),
            ]);
    }
}