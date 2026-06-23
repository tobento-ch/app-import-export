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

namespace Tobento\App\ImportExport\Registry;

use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\Repository\ReadRepositoryInterface;
use function Tobento\App\Translation\trans;

/**
 * Generic reader registry that exposes a ReadRepository as a data source
 * for import‑export jobs. It resolves the repository from the container
 * and creates a RepositoryReader instance using optional default where
 * conditions, sorting rules, object‑to‑array conversion, and preview row
 * configuration. Custom readers may extend this class to provide fields
 * or dynamic filtering behavior. The registry also creates an empty set
 * of modifiers by default, allowing subclasses to supply custom read
 * modifiers if needed.
 */
class RepositoryReader implements RegistryInterface, RegistryReaderInterface
{
    /**
     * Create a new repository‑based reader registry.
     *
     * @param string $repository The repository class name to read from.
     * @param null|array $defaultWhere Optional default filtering conditions.
     * @param null|array $defaultOrderBy Optional default sorting rules.
     * @param null|callable $objectToArray Optional converter from entity to array.
     * @param null|int $previewRows Optional number of rows for preview.
     * @param null|string $name Optional registry display name.
     */
    final public function __construct(
        protected string $repository,
        protected null|array $defaultWhere = null,
        protected null|array $defaultOrderBy = null,
        protected $objectToArray = null,
        protected null|int $previewRows = null,
        protected null|string $name = null,
    ) {
        if (!is_null($this->objectToArray) && !is_callable($this->objectToArray)) {
            throw new InvalidArgumentException(
                'The $objectToArray parameter must be a callable or null.'
            );
        }
    }
    
    /**
     * Returns the registry name.
     *
     * @return string
     */
    public function name(): string
    {
        if (is_null($this->name)) {
            return $this->repository;
        }
        return trans($this->name);
    }
    
    /**
     * Returns the configured fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    public function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        return [];
    }
    
    /**
     * Create reader.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ReaderInterface
     * @throws ReaderCreateException
     */
    public function createReader(ContainerInterface $container, JobEntityInterface $jobEntity): ReaderInterface
    {
        $repository = $container->get($this->repository);

        if (! $repository instanceof ReadRepositoryInterface) {
            throw new ReaderCreateException(
                sprintf(
                    'Repository "%s" must implement ReadRepositoryInterface, %s given',
                    $this->repository,
                    is_object($repository) ? get_class($repository) : gettype($repository)
                )
            );
        }
        
        return new Reader\RepositoryReader(
            repository: $repository,
            where: $this->defaultWhere ?? $this->baseWhere($jobEntity),
            orderBy: $this->defaultOrderBy ?? $this->baseOrderBy($jobEntity),
            objectToArray: $this->objectToArray ?? $this->baseObjectToArray(),
            previewRows: $this->previewRows ?? $this->basePreviewRows(),
        );
    }
    
    /**
     * Returns the default filtering conditions.
     *
     * @param JobEntityInterface $job
     * @return array
     */
    protected function baseWhere(JobEntityInterface $job): array
    {
        return [];
    }

    /**
     * Returns the default sorting rules.
     *
     * @param JobEntityInterface $job
     * @return array
     */
    protected function baseOrderBy(JobEntityInterface $job): array
    {
        return [];
    }

    /**
     * Returns the default object-to-array converter.
     *
     * @return null|callable
     */
    protected function baseObjectToArray(): null|callable
    {
        return null;
    }

    /**
     * Returns the number of rows used for preview.
     *
     * @return int
     */
    protected function basePreviewRows(): int
    {
        return 3;
    }
    
    /**
     * Create modifiers.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ModifiersInterface
     */
    public function createModifiers(ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface
    {
        return new Modifier\Modifiers(); 
    }
}