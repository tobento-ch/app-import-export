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

use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\Queue\Job;
use Tobento\Service\Queue\QueueInterface;

class TimeBudgetQueueHandler implements QueueHandlerInterface
{
    /**
     * Create a new instance.
     *
     * @param QueueInterface $queue
     * @param null|string $queueName The default queue used if no specific is defined on the message.
     * @param int $timeBudget In seconds
     */
    public function __construct(
        protected QueueInterface $queue,
        protected null|string $queueName = null,
        protected int $timeBudget = 20,
    ) {}

    /**
     * Handle.
     *
     * @param JobEntityInterface $jobEntity
     * @return void
     */
    public function handle(JobEntityInterface $jobEntity): void
    {
        $job = new Job(
            name: TimeBudgetJobHandler::class,
            payload: [
                'job_id' => $jobEntity->id(),
                'timeBudget' => $this->timeBudget,
            ],
        );
        
        if ($this->queueName) {
            $job->queue($this->queueName);
        }
        
        $job->duration(seconds: $this->timeBudget);
        $job->retry(0);
        $job->priority(-100);
        
        $this->queue->push($job);
    }
}