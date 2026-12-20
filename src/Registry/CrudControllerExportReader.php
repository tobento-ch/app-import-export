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
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Crud\ExportBulkAction;
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader;
use Tobento\Service\ReadWrite\ReaderInterface;
use function Tobento\App\Translation\trans;

/**
 * Reader registry that exposes a CrudController as a data source for export jobs.
 * It resolves the controller's ExportBulkAction, builds the reader from it, and
 * applies the job's selection mode (IDs or filtered results).
 */
class CrudControllerExportReader implements RegistryInterface, RegistryReaderInterface
{
    use Traits\CreatesJobController;
    
    /**
     * Create a new instance.
     *
     * @param string $controller
     * @param string $name
     */
    final public function __construct(
        private string $controller,
        private null|string $name = null,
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
        $controller = $this->createJobController($container, $jobEntity);

        // Retrieve reader from export action:
        $actionName = $jobEntity->get('meta.action_name', '');
        $actions = $controller->getConfiguredActions();
        $exportAction = $actions->get($actionName);
        $exportAction->setController($controller);
        $exportAction->setContainer($container);
        
        if (! $exportAction instanceof ExportBulkAction) {
            throw new ReaderCreateException('Unable to create reader');
        }
        
        $reader = $exportAction->createReader($jobEntity);
        
        // Handle selection mode
        $selectionMode = $jobEntity->get('meta.selection_mode', 'ids');
        
        // Ids selection mode
        if ($selectionMode === 'ids') {
            $where = ['id' => ['in' => $jobEntity->get('meta.ids', [])]];
            $orderBy = [];
        } else {
            // filtered selection mode
            $where = $jobEntity->get('meta.filters.where', []);
            $orderBy = $jobEntity->get('meta.filters.orderBy', []);
        }
        
        return new Reader\RepositoryReader(
            repository: $reader->repository(),
            where: array_merge($where, $reader->where()),
            orderBy: $orderBy,
            objectToArray: $reader->objectToArray(),
            previewRows: $reader->previewRows(),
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
        // Retrieve modifiers from export action:
        $controller = $this->createJobController($container, $jobEntity);
        $actionName = $jobEntity->get('meta.action_name', '');
        $actions = $controller->getConfiguredActions();
        $exportAction = $actions->get($actionName);

        if (! $exportAction instanceof ExportBulkAction) {
            return new Modifier\Modifiers();
        }
        
        return $exportAction->createModifiers(container: $container, jobEntity: $jobEntity);
    }
}