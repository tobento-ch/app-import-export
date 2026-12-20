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

namespace Tobento\App\ImportExport\Registry\Traits;

use Psr\Container\ContainerInterface;
use Tobento\App\Crud\AbstractCrudController;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\Container\MakeInterface;

/**
 * Creates the crud controller of a job outside of the request, e.g. in the queue worker,
 * with the controller parameters stored in the job by the bulk action.
 */
trait CreatesJobController
{
    /**
     * Returns the controller of the job, created with the parameters of the job if any.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return AbstractCrudController
     */
    protected function createJobController(ContainerInterface $container, JobEntityInterface $jobEntity): AbstractCrudController
    {
        $parameters = $jobEntity->get('meta.controller_parameters', []);
        
        // the parameters to create the controller outside of the request, e.g. a resource key:
        if (is_array($parameters) && !empty($parameters) && $container instanceof MakeInterface) {
            return $container->make($this->controller, $parameters);
        }
        
        return $container->get($this->controller);
    }
}