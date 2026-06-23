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
 
namespace Tobento\App\ImportExport\Hook;

use Psr\Container\ContainerInterface;
use Throwable;
use Tobento\App\ImportExport\HookInterface;
use Tobento\App\ImportExport\HookHandlerInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\ReadWrite\ResultInterface;
use function Tobento\App\Translation\trans;

final class JobLifecycle implements HookInterface
{
    /**
     * Create a new instance.
     *
     * @param string $name The display name of the hook.
     * @param string $group The group of the hook.
     */
    public function __construct(
        private string $name,
        private string $group = 'Lifecycle',
    ) {}
    
    /**
     * Returns the hook name.
     *
     * @return string
     */
    public function name(): string
    {
        return trans($this->name);
    }
    
    /**
     * Returns the hook group.
     *
     * @return string
     */
    public function group(): string
    {
        return trans($this->group);
    }
    
    /**
     * Whether the hook should be selected by default in the UI.
     *
     * @return bool
     */
    public function defaultSelected(): bool
    {
        return false;
    }
    
    /**
     * Create hook handler.
     *
     * @param JobEntityInterface $jobEntity
     * @param ContainerInterface $container
     * @return HookHandlerInterface
     */
    public function createHookHandler(JobEntityInterface $jobEntity, ContainerInterface $container): HookHandlerInterface
    {
        $repo = $container->get(JobRepositoryInterface::class);

        return new class($repo, $jobEntity) extends AbstractHookHandler {
            public function __construct(
                private JobRepositoryInterface $repo,
                private JobEntityInterface $job,
            ) {}

            public function processStarted(ResultInterface $result): void
            {
                $this->repo->updateById(id: $this->job->id(), attributes: [
                    'status' => 'processing',
                    'run_at' => $result->startedAt(),
                    'rows' => $this->rowsFrom(result: $result, withRows: ['total' => $result->reader()->totalRows()]),
                ]);
            }

            public function partialProcess(ResultInterface $result): void
            {
                $this->repo->updateById(id: $this->job->id(), attributes: [
                    'rows' => $this->rowsFrom(result: $result, withRows: $this->job->rows()),
                ]);
            }

            public function processCompleted(ResultInterface $result): void
            {
                $this->repo->updateById(id: $this->job->id(), attributes: [
                    'status' => 'completed',
                    'rows' => $this->rowsFrom(result: $result, withRows: $this->job->rows()),
                    'runtime_seconds' => $result->runtimeInSeconds(),
                ]);
            }

            public function processFailed(ResultInterface $result, Throwable $exception): void
            {
                $this->repo->updateById(id: $this->job->id(), attributes: [
                    'status' => 'failed',
                    'rows' => $this->rowsFrom(result: $result, withRows: $this->job->rows()),
                ]);
            }
            
            private function rowsFrom(ResultInterface $result, $withRows = []): array
            {
                return array_merge($withRows, [
                    'processed' => $result->successfulRows() + $result->failedRows() + $result->skippedRows(),
                    'successful' => $result->successfulRows(),
                    'failed' => $result->failedRows(),
                    'skipped' => $result->skippedRows(),
                ]);
            }
        };
    }
}