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
use Tobento\App\Crud\ActionProcessorInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Writer;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\Repository\NullRepository;
use Tobento\Service\Repository\WriteRepositoryInterface;
use function Tobento\App\Translation\trans;

/**
 * Generic writer registry that exposes a WriteRepository as a write target
 * for import‑export jobs. It resolves the repository from the container and
 * creates a RepositoryWriter instance using the configured columns and
 * optional dry‑run behavior. Custom writer registries may extend this class
 * to provide additional fields or write modifiers.
 */
class RepositoryWriter implements RegistryInterface, RegistryWriterInterface
{
    use Traits\IsDynamicRegistry;
    
    /**
     * Create a new instance.
     *
     * @param string $repository The repository class name to write to.
     * @param string $idName
     * @param array<int, string> $withFields The column names to write.
     * @param string|null $name Optional registry display name.
     */
    final public function __construct(
        protected string $repository,
        protected string $idName,
        protected array $withFields,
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
        $repository = $container->get($this->repository);

        if (! $repository instanceof WriteRepositoryInterface) {
            throw new WriterCreateException(
                sprintf(
                    'Repository "%s" must implement WriteRepositoryInterface, %s given',
                    $this->repository,
                    is_object($repository) ? get_class($repository) : gettype($repository)
                )
            );
        }
        
        // Dry run: replace the repository so no write operations are performed
        if ($jobEntity->get('writer.dry_run') === '1') {
            $repository = new NullRepository();
        }
        
        return new Writer\RepositoryWriter(
            repository: $repository,
            idName: $this->idName,
            columns: $this->withFields,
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