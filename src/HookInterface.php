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
 
namespace Tobento\App\ImportExport;

use Psr\Container\ContainerInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;

interface HookInterface
{
    /**
     * Returns the hook name.
     *
     * @return string
     */
    public function name(): string;
    
    /**
     * Returns the hook group.
     *
     * @return string
     */
    public function group(): string;
    
    /**
     * Whether the hook should be selected by default in the UI.
     *
     * @return bool
     */
    public function defaultSelected(): bool;
    
    /**
     * Create hook handler.
     *
     * @param JobEntityInterface $jobEntity
     * @param ContainerInterface $container
     * @return HookHandlerInterface
     */
    public function createHookHandler(JobEntityInterface $jobEntity, ContainerInterface $container): HookHandlerInterface;
}