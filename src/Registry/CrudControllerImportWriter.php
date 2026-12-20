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
use Tobento\App\ImportExport\Crud\ImportBulkAction;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Writer;
use Tobento\Service\ReadWrite\WriterInterface;
use function Tobento\App\Translation\trans;

/**
 * Writer registry that exposes a CrudController as a target for import jobs.
 * It resolves the controller's ImportBulkAction, builds the writer from it,
 * and applies the job's column mapping and modifiers.
 */
class CrudControllerImportWriter implements RegistryInterface, RegistryWriterInterface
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
     * Create writer.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return WriterInterface
     * @throws WriterCreateException
     */
    public function createWriter(ContainerInterface $container, JobEntityInterface $jobEntity): WriterInterface
    {
        $controller = $this->createJobController($container, $jobEntity);

        // Retrieve writer from import action:
        $actionName = $jobEntity->get('meta.action_name', '');
        $actions = $controller->getConfiguredActions();
        $importAction = $actions->get($actionName);
        $importAction->setController($controller);
        $importAction->setContainer($container);
        
        if (! $importAction instanceof ImportBulkAction) {
            throw new WriterCreateException('Unable to create writer');
        }

        return $importAction->createWriter($jobEntity);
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
        // Retrieve modifiers from import action:
        $controller = $this->createJobController($container, $jobEntity);
        $actionName = $jobEntity->get('meta.action_name', '');
        $actions = $controller->getConfiguredActions();
        $importAction = $actions->get($actionName);

        if (! $importAction instanceof ImportBulkAction) {
            return new Modifier\Modifiers();
        }
        
        // the modifiers may use the fields of the controller, e.g. the importable fields:
        $importAction->setController($controller);
        $importAction->setContainer($container);
        
        return $importAction->createModifiers(container: $container, jobEntity: $jobEntity);
    }
}