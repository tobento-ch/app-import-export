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

use Throwable;
use Tobento\App\ImportExport\HookHandlerInterface;
use Tobento\Service\ReadWrite\ResultInterface;
use Tobento\Service\ReadWrite\Row\SkippableInterface;
use Tobento\Service\ReadWrite\RowInterface;

abstract class AbstractHookHandler implements HookHandlerInterface
{
    /**
     * Triggered when the import/export process starts.
     *
     * This method is called before any rows are processed.
     * It allows the hook to perform initialization tasks such as
     * updating the job status, logging, or preparing resources.
     *
     * @param ResultInterface $result The initial process result context.
     * @return void
     */
    public function processStarted(ResultInterface $result): void
    {
        //
    }

    /**
     * Triggered when the process completes a partial execution.
     *
     * This occurs when the processor reaches its time budget or
     * another condition that requires the job to be re‑queued.
     * Hooks may use this to persist progress or update job metadata.
     *
     * @param ResultInterface $result The current process result context.
     * @return void
     */
    public function partialProcess(ResultInterface $result): void
    {
        //
    }

    /**
     * Triggered when the import/export process has fully completed.
     *
     * This method is called after all rows have been processed and
     * the reader reports completion. Hooks may finalize state,
     * update job status, or perform cleanup tasks.
     *
     * @param ResultInterface $result The final process result context.
     * @return void
     */
    public function processCompleted(ResultInterface $result): void
    {
        //
    }

    /**
     * Triggered when the process fails due to an exception.
     *
     * This method is called when an unrecoverable error occurs during
     * processing. Hooks may update job status, log the failure, or
     * perform cleanup actions.
     *
     * @param ResultInterface $result The result context at the time of failure.
     * @param \Throwable $exception The exception that caused the failure.
     * @return void
     */
    public function processFailed(ResultInterface $result, \Throwable $exception): void
    {
        //
    }
    
    /**
     * Handle a successfully processed row.
     *
     * @param RowInterface $row
     */
    public function handleRowSuccess(RowInterface $row): void
    {
        //
    }

    /**
     * Handle a skipped row.
     *
     * @param SkippableInterface $row
     */
    public function handleRowSkip(SkippableInterface $row): void
    {
        //
    }

    /**
     * Handle a failed row and its exception.
     *
     * @param RowInterface $row
     * @param Throwable $exception
     */
    public function handleRowFailure(RowInterface $row, Throwable $exception): void
    {
        //
    }

    /**
     * Handle the overall result after processing.
     *
     * @param ResultInterface $result
     */
    public function handleResult(ResultInterface $result): void
    {
        //
    }
    
    /**
     * Returns the deepest exception.
     *
     * @param Throwable $e
     * @return Throwable
     */
    protected function getDeepestException(Throwable $e): Throwable
    {
        while (($prev = $e->getPrevious()) !== null) {
            $e = $prev;
        }
        return $e;
    }
}