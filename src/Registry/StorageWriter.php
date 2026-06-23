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

use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Writer;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\Storage\InMemoryStorage;
use Tobento\Service\Storage\StorageInterface;
use Tobento\Service\Storage\Tables\Tables;
use function Tobento\App\Translation\trans;

/**
 * Generic writer registry that exposes a StorageInterface table
 * as a write target for import‑export jobs. It resolves the storage
 * service from the container and creates a StorageWriter instance
 * using the configured table name and optional dry‑run behavior.
 * Custom writer registries may extend this class to provide fields
 * or dynamic write modifiers.
 */
class StorageWriter implements RegistryInterface, RegistryWriterInterface
{
    use Traits\IsDynamicRegistry;
    
    /**
     * Create a new storage‑based writer registry.
     *
     * @param string $storage The storage service ID or class name.
     * @param string $table The table name to write to.
     * @param string $idName
     * @param array<int, string> $columns The columns to write.
     * @param null|string $name Optional registry display name.
     */
    final public function __construct(
        protected string $storage,
        protected string $table,
        protected string $idName,
        protected array $columns,
        protected null|string $name = null,
    ) {}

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
        yield new Field\Radios(
            name: 'writer.dry_run',
            label: trans('Dry run (no write operations)'),
        )
            ->group(trans('Writer'))
            ->options(['0' => trans('No'), '1' => trans('Yes')])
            ->selected(value: '0', action: 'create|edit')
            ->displayInline();
    }

    /**
     * Create writer.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return WriterInterface
     * @throws WriterCreateException
     */
    public function createWriter(ContainerInterface $container, JobEntityInterface $jobEntity): WriterInterface
    {
        $storage = $container->get($this->storage);

        if (! $storage instanceof StorageInterface) {
            throw new WriterCreateException(
                sprintf(
                    'Storage "%s" must implement StorageInterface, %s given',
                    $this->storage,
                    is_object($storage) ? get_class($storage) : gettype($storage)
                )
            );
        }

        // Dry run: replace storage so no write operations are performed
        if ($jobEntity->get('writer.dry_run') === '1') {
            $storage = new InMemoryStorage([], new Tables());
        }

        return new Writer\StorageWriter(
            storage: $storage->table($this->table),
            idName: $this->idName,
            columns: $this->columns,
        );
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
        return new Modifier\Modifiers(
            new Modifier\ColumnMap(map: $jobEntity->columnMap()),
        );
    }
}