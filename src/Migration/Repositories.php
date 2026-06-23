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

namespace Tobento\App\ImportExport\Migration;

use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\Service\Migration\Actions;
use Tobento\Service\Migration\ActionsInterface;
use Tobento\Service\Migration\MigrationInterface;
use Tobento\Service\Repository\Storage\Migration\RepositoryAction;
use Tobento\Service\Repository\Storage\Migration\RepositoryDeleteAction;

class Repositories implements MigrationInterface
{
    /**
     * Create a new instance.
     *
     * @param JobRepositoryInterface $jobRepository
     * @param JobResultRepositoryInterface $jobResultRepository
     */
    public function __construct(
        protected JobRepositoryInterface $jobRepository,
        protected JobResultRepositoryInterface $jobResultRepository,
    ) {}
    
    /**
     * Return a description of the migration.
     *
     * @return string
     */
    public function description(): string
    {
        return 'Import/Export repositories.';
    }
        
    /**
     * Return the actions to be processed on install.
     *
     * @return ActionsInterface
     */
    public function install(): ActionsInterface
    {
        return new Actions(
            RepositoryAction::newOrNull(
                repository: $this->jobRepository,
                description: 'Job repository.',
            ),
            RepositoryAction::newOrNull(
                repository: $this->jobResultRepository,
                description: 'Job result repository.',
            ),
        );
    }

    /**
     * Return the actions to be processed on uninstall.
     *
     * @return ActionsInterface
     */
    public function uninstall(): ActionsInterface
    {
        return new Actions(
            RepositoryDeleteAction::newOrNull(
                repository: $this->jobRepository,
                description: 'Job repository.',
            ),
            RepositoryDeleteAction::newOrNull(
                repository: $this->jobResultRepository,
                description: 'Job result repository',
            ),
        );
    }
}