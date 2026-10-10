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
 
namespace Tobento\App\ImportExport\Queue;

use Psr\Container\ContainerInterface;
use RuntimeException;
use Tobento\App\ImportExport\Hook;
use Tobento\App\ImportExport\HookHandlerInterface;
use Tobento\App\ImportExport\HookInterface;
use Tobento\App\ImportExport\HooksInterface;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\ResultHandler;
use Tobento\App\User\UserFactoryInterface;
use Tobento\Service\Acl\AclInterface;
use Tobento\Service\ReadWrite\Event;
use Tobento\Service\ReadWrite\Processor\TimeBudgetProcessor;
use Tobento\Service\ReadWrite\Result;
use Tobento\Service\Queue\JobHandlerInterface;
use Tobento\Service\Queue\JobInterface;
use Tobento\Service\Queue\Parameter;
use Tobento\Service\Queue\QueuesInterface;

class TimeBudgetJobHandler implements JobHandlerInterface
{
    public function __construct(
        protected ContainerInterface $container,
        protected RegistriesInterface $registries,
        protected HooksInterface $hooks,
        protected JobRepositoryInterface $jobRepository,
        protected QueuesInterface $queues,
    ) {}

    public function handleJob(JobInterface $job): void
    {
        // Grant all ACL permissions to the queue worker.
        // Needed because app-import-export builds bulk actions via CrudController,
        // which may perform ACL checks depending on user-defined permissions.
        // The user already passed ACL when triggering the import/export, so the
        // worker must have all rule permissions to execute the job without being blocked.
        $acl = $this->container->get(AclInterface::class);
        $userFactory = $this->container->get(UserFactoryInterface::class);
        
        $user = $userFactory->createGuestUser();
        $areas = [];
        
        foreach($acl->getRules() as $rule) {
            if (!isset($areas[$rule->getArea()])) {
                $areas[] = $rule->getArea();
            }
        }
        
        $user->setRole(new \Tobento\Service\Acl\Role(key: 'guest', areas: $areas));
        $acl->setCurrentUser($user);
        $acl->addPermissions(array_keys($acl->getRules()));
        
        $id = (int)($job->getPayload()['job_id'] ?? 0);
        
        if (is_null($jobEntity = $this->jobRepository->findById($id))) {
            throw new RuntimeException(sprintf(
                'Import/Export job with the Id "%s" not found.',
                $id
            ));
        }

        // Resolve reader + modifiers
        if (! $this->registries->has($jobEntity->readerId())) {
            throw new RuntimeException(sprintf(
                'Import/Export reader registry "%s" for the Id "%s" not found.',
                $jobEntity->readerId(),
                $id
            ));
        }
        
        $readerRegistry = $this->registries->getReader($jobEntity->readerId());
        $reader = $readerRegistry->createReader($this->container, $jobEntity);
        $modifiers = $readerRegistry->createModifiers($this->container, $jobEntity);
        
        // Resolve writer + modifiers
        if (! $this->registries->has($jobEntity->writerId())) {
            throw new RuntimeException(sprintf(
                'Import/Export writer registry "%s" for the Id "%s" not found.',
                $jobEntity->writerId(),
                $id
            ));
        }
        
        $writerRegistry = $this->registries->getWriter($jobEntity->writerId());
        $writer = $writerRegistry->createWriter($this->container, $jobEntity);
        $writerModifiers = $writerRegistry->createModifiers($this->container, $jobEntity);
        
        // Add writer modifiers
        foreach($writerModifiers as $writerModifier) {
            $modifiers->add($writerModifier);
        }
        
        // Job data (offset)
        $data = $job->parameters()->get(Parameter\Data::class)
            ?? new Parameter\Data(['offset' => 0]);

        if (! $job->parameters()->has(Parameter\Data::class)) {
            $job->parameters()->add($data);
        }

        $offset = $data->get('offset', 0);

        // Filter hooks
        $hooks = $this->hooks->only($jobEntity->hooks());
        
        // Create hook handlers
        $hookHandlers = [];  
        
        $hooks = array_merge(
            $this->mandatoryHooks(),
            $hooks->all(),
        );
        
        foreach($hooks as $hook) {
            $hookHandler = $hook->createHookHandler(jobEntity: $jobEntity, container: $this->container);
            
            // Process Started
            if ($offset === 0) {
                $hookHandler->processStarted(result: new Result(
                    successfulRows: 0,
                    failedRows: 0,
                    skippedRows: 0,
                    reader: $reader,
                    writer: $writer,
                    modifiers: $modifiers,
                ));
            }
            
            $hookHandlers[] = $hookHandler;
        }

        try {
            // Run processor with time budget
            $processor = new TimeBudgetProcessor(
                timeBudget: $job->getPayload()['timeBudget'] ?? 20,
                modifiers: $modifiers,
                resultHandler: new ResultHandler\Chain(...$hookHandlers),
            );

            $result = $processor->process(
                reader: $reader,
                writer: $writer,
                offset: $offset,
            );
            
            // Partial process
            foreach($hookHandlers as $hookHandler) {
                $hookHandler->partialProcess(result: $result);
            }

            // Requeue if not finished
            if (! $reader->isFinished()) {
                $data->set('offset', $reader->currentOffset());
                $job->parameters()->add($data);

                $this->queues
                    ->queue($job->parameters()->get(Parameter\Queue::class)->name())
                    ->push($job);

                return;
            }

            // Completed process
            foreach($hookHandlers as $hookHandler) {
                $hookHandler->processCompleted(result: $result);
            }

        } catch (\Throwable $e) {

            $failureResult = new Result(
                successfulRows: 0,
                failedRows: 0,
                skippedRows: 0,
                reader: $reader,
                writer: $writer,
                modifiers: $modifiers,
                meta: ['failed' => true],
            );

            // Failed process
            foreach($hookHandlers as $hookHandler) {
                $hookHandler->processFailed(result: $failureResult, exception: $e);
            }

            throw $e;
        }
    }

    /**
     * @return array<array-key, HookInterface>
     */
    protected function mandatoryHooks(): array
    {
        return [
            new Hook\JobLifecycle(name: 'Job Lifecycle'),
        ];
    }
}