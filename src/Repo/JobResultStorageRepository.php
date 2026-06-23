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
use Tobento\Service\Repository\Storage\Column\ColumnsInterface;
use Tobento\Service\Repository\Storage\Column\ColumnInterface;
use Tobento\Service\Repository\Storage\Column;
use Tobento\Service\Repository\Storage\StorageRepository;

class JobResultStorageRepository extends StorageRepository implements JobResultRepositoryInterface
{
    /**
     * Returns the configured columns.
     *
     * @return iterable<ColumnInterface>|ColumnsInterface
     */
    protected function configureColumns(): iterable|ColumnsInterface
    {
        return [
            new Column\Id(),
            new Column\Text('job_id'),
            new Column\Text('status')->type(length: 100),
            new Column\Text('reason'),
            new Column\Text(name: 'result', type: 'text'),
            new Column\Text('row_key'),
            new Column\Json('row'),
            new Column\Json('row_edited'),
            new Column\Json('errors'),
            new Column\Datetime(name: 'created_at', type: 'timestamp')->autoCreate(),
        ];
    }
    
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
    public function findDistinctJobIdsByFilters(FiltersInterface $filters): array
    {
        $query = $this->query();

        // Apply WHERE filters using the repository’s own logic
        $query = $this->applyWhere($query, $filters->getWhereParameters());

        // Apply ORDER BY
        $query = $this->applyOrderBy($query, $filters->getOrderByParameters());

        // Apply LIMIT
        $limit = $filters->getLimitParameter();
        if (!empty($limit)) {
            $query = $this->applyLimit($query, $limit);
        }

        // Select only job_id and group by job_id
        $values = $query
            ->select('job_id')
            ->groupBy('job_id')
            ->column('job_id');

        // Ensure uniqueness and return
        return array_values(array_unique($values->all()));
    }
    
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
    public function findDistinctJobIdsByIds(array $ids): array
    {
        $query = $this->query();

        // Apply WHERE filters using the repository’s own logic
        $query = $this->applyWhere($query, [
            'id' => ['in' => $ids],
        ]);

        // Select only job_id and group by job_id
        $values = $query
            ->select('job_id')
            ->groupBy('job_id')
            ->column('job_id');

        // Ensure uniqueness and return
        return array_values(array_unique($values->all()));
    }
}