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
 
namespace Tobento\App\ImportExport\Repo;

use Tobento\App\Crud\Filter\FiltersInterface;
use Tobento\Service\Repository\RepositoryInterface;

interface JobResultRepositoryInterface extends RepositoryInterface
{
    /**
     * Returns a list of distinct job IDs from the job results table
     * matching the given CRUD filters.
     *
     * The filters are processed using the repository's internal filtering
     * logic (where, orderBy, limit), ensuring that the returned job IDs
     * correspond exactly to the rows visible in the CRUD index view.
     *
     * Only the job_id column is selected, and duplicates are removed.
     *
     * @param FiltersInterface $filters The processed CRUD filters to apply.
     * @return array<int> A numerically indexed array of unique job IDs.
     */
    public function findDistinctJobIdsByFilters(FiltersInterface $filters): array;
    
    /**
     * Returns a list of distinct job IDs from the job results table
     * matching the given list of result IDs.
     *
     * This method restricts the query to the specified IDs and extracts
     * the unique job_id values associated with them. Only the job_id
     * column is selected, and duplicates are removed.
     *
     * @param array<int|string> $ids The result IDs to match against.
     * @return array<int, int|string> A numerically indexed array of unique job IDs.
     */
    public function findDistinctJobIdsByIds(array $ids): array;
}