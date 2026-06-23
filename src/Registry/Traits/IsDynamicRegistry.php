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
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\RegistriesInterface;

trait IsDynamicRegistry
{
    /**
     * Determines whether the job uses a dynamic registry (e.g. ExportBulkAction).
     *
     * Dynamic registries are resolved at runtime and may provide developer-defined
     * modifiers. Writer modifiers should still be applied, but developer modifiers
     * must be merged rather than replaced.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $job
     * @return bool True if the reader or writer registry is dynamic
     */
    protected function isDynamicRegistry(ContainerInterface $container, JobEntityInterface $job): bool
    {
        $registries = $container->get(RegistriesInterface::class);

        return $registries->isDynamic($job->writerId())
            || $registries->isDynamic($job->readerId());
    }
}