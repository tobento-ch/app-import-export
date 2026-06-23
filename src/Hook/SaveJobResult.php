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
use Tobento\App\Crud\Exception\ValidationException;
use Tobento\App\ImportExport\HookHandlerInterface;
use Tobento\App\ImportExport\HookInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\Service\ReadWrite\Exception\ModifyErrorsException;
use Tobento\Service\ReadWrite\ResultInterface;
use Tobento\Service\ReadWrite\Row\SkippableInterface;
use Tobento\Service\ReadWrite\RowInterface;
use function Tobento\App\Translation\trans;

final class SaveJobResult implements HookInterface
{
    /**
     * Create a new instance.
     *
     * @param string $name The display name of the hook.
     * @param string $mode The row result type to capture (successful, skipped, failed).
     * @param string $group The group of the hook.
     * @param bool $defaultSelected Whether the hook should be selected by default in the UI.
     */
    public function __construct(
        private string $name,
        private string $mode,
        private string $group = 'Row',
        private bool $defaultSelected = false,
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
        return $this->defaultSelected;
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
        $repo = $container->get(JobResultRepositoryInterface::class);

        return new class($repo, $jobEntity, $this->mode) extends AbstractHookHandler {
            public function __construct(
                private JobResultRepositoryInterface $jobResultRepository,
                private JobEntityInterface $jobEntity,
                private string $mode,
            ) {}
            
            public function handleRowSuccess(RowInterface $row): void
            {
                if ($this->mode !== 'successful') {
                    return;    
                }
                
                $this->jobResultRepository->create([
                    'job_id' => $this->jobEntity->id(),
                    'status' => 'successful',
                    'row_key' => $row->key(),
                    'row' => $row->all(),
                    'row_edited' => $row->all(),
                ]);
            }

            public function handleRowSkip(SkippableInterface $row): void
            {
                if ($this->mode !== 'skipped') {
                    return;    
                }
                
                $this->jobResultRepository->create([
                    'job_id' => $this->jobEntity->id(),
                    'status' => 'skipped',
                    'reason' => $row->reason(),
                    'row_key' => $row->key(),
                    'row' => $row->all(),
                    'row_edited' => $row->all(),
                ]);
            }

            public function handleRowFailure(RowInterface $row, Throwable $exception): void
            {
                if ($this->mode !== 'failed') {
                    return;    
                }
                
                $errors = [];
                
                // Find the deepest exception in the chain
                $deepException = $this->getDeepestException($exception);
                
                if ($deepException instanceof ModifyErrorsException) {
                    foreach($deepException->errors() as $error) {
                        $errors[$error->key()][] = $error->message();
                    }
                }
                
                if ($deepException instanceof ValidationException) {
                    foreach($deepException->validation()->errors() as $error) {
                        $errors[$error->key()][] = $error->message();
                    }
                }
                
                $this->jobResultRepository->create([
                    'job_id' => $this->jobEntity->id(),
                    'status' => 'failed',
                    'reason' => $exception->getMessage(),
                    'row_key' => $row->key(),
                    'row' => $row->all(),
                    'row_edited' => $row->all(),
                    'errors' => $errors,
                    'result' => sprintf(
                        "Exception:\n%s\n\nFile:\n%s\n\nLine:\n%s\n\nMessage:\n%s\n\nTrace:\n%s",
                        $exception::class,
                        $exception->getFile(),
                        $exception->getLine(),
                        $exception->getMessage(),
                        $exception->getTraceAsString(),
                    ),
                ]);
            }
        };
    }
}