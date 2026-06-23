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
use Tobento\App\Crud\CrudWriteRepository;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Modifier\DotNotationToArrayModifier;
use Tobento\App\ImportExport\Modifier\UploadedFileModifier;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Writer;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\Repository\NullRepository;
use function Tobento\App\Translation\trans;

/**
 * Generic writer registry that exposes a CrudController as a write target
 * for import‑export jobs. It resolves the controller, wraps its repository
 * in a CrudWriteRepository, and creates a RepositoryWriter that applies
 * column mapping, modifiers, and optional dry-run behavior.
 */
class CrudControllerWriter implements RegistryInterface, RegistryWriterInterface
{
    use Traits\IsDynamicRegistry;
    
    /**
     * Create a new instance.
     *
     * @param string $controller
     * @param array<int, string> $withFields
     * @param array<int, string> $withFileFields
     * @param string $name
     */
    final public function __construct(
        protected string $controller,
        protected array $withFields,
        protected array $withFileFields = [],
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
            return $this->controller;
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
        $controller = $container->get($this->controller);
        $actionProcessor = $container->get(ActionProcessorInterface::class);
        
        // Dry run: replace the repository so no write operations are performed
        if ($jobEntity->get('writer.dry_run') === '1') {
            $controller = $controller->withRepository(new NullRepository());
        }
        
        $repository = new CrudWriteRepository(
            controller: $controller,
            actionProcessor: $actionProcessor,
        )->onlyFields(...$this->withFields);
        
        return new Writer\RepositoryWriter(
            repository: $repository,
            idName: $controller->entityIdName(),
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
            new DotNotationToArrayModifier(),
            new Modifier\ColumnMap(map: $jobEntity->columnMap()),
            new UploadedFileModifier($this->withFileFields(), $container),
        );
    }
    
    /**
     * Returns the with file fields.
     *
     * @return array<int, string>
     */
    protected function withFileFields(): array
    {
        return $this->withFileFields;
    }
}