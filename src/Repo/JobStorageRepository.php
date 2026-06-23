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

use Psr\Http\Message\ServerRequestInterface;
use Tobento\App\User\UserInterface;
use Tobento\Service\Repository\Storage\EntityFactory;
use Tobento\Service\Repository\Storage\StorageEntityFactoryInterface;
use Tobento\Service\Repository\Storage\StorageRepository;
use Tobento\Service\Repository\Storage\Column\ColumnsInterface;
use Tobento\Service\Repository\Storage\Column\ColumnInterface;
use Tobento\Service\Repository\Storage\Column;
use Tobento\Service\Repository\RepositoryCreateException;
use Tobento\Service\Storage\StorageInterface;

class JobStorageRepository extends StorageRepository implements JobRepositoryInterface
{
    /**
     * Create a new StorageRepository.
     *
     * @param StorageInterface $storage
     * @param string $table
     * @param null|iterable<ColumnInterface>|ColumnsInterface $columns
     * @param null|StorageEntityFactoryInterface $entityFactory
     * @param null|ServerRequestInterface $request
     */
    public function __construct(
        protected StorageInterface $storage,
        protected string $table,
        null|iterable|ColumnsInterface $columns = null,
        null|StorageEntityFactoryInterface $entityFactory = null,
        protected null|ServerRequestInterface $request = null,
    ) {
        $this->columns = $this->processColumns($columns);
        $this->entityFactory = $entityFactory ?: new EntityFactory();
        $this->entityFactory->setColumns($this->columns);
    }
    
    /**
     * Returns the configured columns.
     *
     * @return iterable<ColumnInterface>|ColumnsInterface
     */
    protected function configureColumns(): iterable|ColumnsInterface
    {
        return [
            new Column\Id(),
            new Column\Text('status')->type(length: 100),
            new Column\Text('name'),
            new Column\Text('reader_id'),
            new Column\Json('reader'),
            new Column\Text('writer_id'),
            new Column\Json('writer'),
            new Column\Json('mapping'),
            new Column\Integer(name: 'user_id', type: 'int')->type(unsigned: true, nullable: true),
            new Column\Json('options'),
            new Column\Json('meta'),
            new Column\Json('rows'),
            new Column\FloatCol('runtime_seconds')
                ->type(nullable: true, precision: 3)
                ->read(fn (null|float $value): float => is_null($value) ? 0 : round($value, 3)),
            new Column\Datetime(name: 'run_at'),
            new Column\Datetime(name: 'created_at', type: 'timestamp')->autoCreate(),
        ];
    }
    
    /**
     * Create an entity.
     *
     * @param array $attributes
     * @return object The created entity.
     * @throws RepositoryCreateException
     */
    public function create(array $attributes): object
    {
        // Only set user_id if not explicitly provided
        if (
            !isset($attributes['user_id'])
            && $this->request
        ) {
            $user = $this->request->getAttribute(UserInterface::class);

            if ($user instanceof UserInterface) {
                $attributes['user_id'] = $user->id();
            }
        }
        
        return parent::create($attributes);
    }
    
    /**
     * Create entity from array.
     *
     * @param array $entity
     * @return JobEntityInterface
     */
    public function createEntity(array $entity): JobEntityInterface
    {
        return $this->entityFactory()->createEntityFromArray($entity);
    }
}