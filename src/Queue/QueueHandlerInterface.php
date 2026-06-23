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

interface QueueHandlerInterface
{
    /**
     * Handle.
     *
     * @param JobEntityInterface $jobEntity
     * @return void
     */
    public function handle(
        JobEntityInterface $jobEntity,
    ): void;
}