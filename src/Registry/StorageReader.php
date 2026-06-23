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
use Tobento\Service\ReadWrite\Reader;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\Storage\StorageInterface;
use function Tobento\App\Translation\trans;

/**
 * Generic reader registry that exposes a StorageInterface table
 * as a data source for import‑export jobs. It resolves the storage
 * service from the container and creates a StorageReader instance
 * using the configured table name, optional query callable,
 * and preview row configuration.
 * Custom readers may extend this class to provide fields or
 * dynamic filtering behavior. The registry creates an empty set
 * of modifiers by default, allowing subclasses to supply custom
 * read modifiers if needed.
 */
class StorageReader implements RegistryInterface, RegistryReaderInterface
{
    /**
     * Create a new storage‑based reader registry.
     *
     * @param string $storage The storage service ID or class name.
     * @param string $table The table name to read from.
     * @param null|callable $query Optional query callable applied before reading.
     * @param null|int $previewRows Optional number of rows for preview.
     * @param null|string $name Optional registry display name.
     */
    final public function __construct(
        protected string $storage,
        protected string $table,
        protected $query = null,
        protected null|int $previewRows = null,
        protected null|string $name = null,
    ) {
        if (!is_null($this->query) && !is_callable($this->query)) {
            throw new InvalidArgumentException(
                'The $query parameter must be a callable or null.'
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
            return $this->table;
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
        $storage = $container->get($this->storage);

        if (! $storage instanceof StorageInterface) {
            throw new ReaderCreateException(
                sprintf(
                    'Storage "%s" must implement StorageInterface, %s given',
                    $this->storage,
                    is_object($storage) ? get_class($storage) : gettype($storage)
                )
            );
        }

        return new Reader\StorageReader(
            storage: $storage,
            table: $this->table,
            query: $this->query ?? $this->baseQuery($jobEntity),
            previewRows: $this->previewRows ?? $this->basePreviewRows(),
        );
    }

    /**
     * Returns the default query callable.
     *
     * @param JobEntityInterface $job
     * @return null|callable
     */
    protected function baseQuery(JobEntityInterface $job): null|callable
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