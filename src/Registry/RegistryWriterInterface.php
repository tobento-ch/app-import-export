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
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\WriterInterface;

interface RegistryWriterInterface
{
    /**
     * Create writer.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return WriterInterface
     * @throws WriterCreateException
     */
    public function createWriter(ContainerInterface $container, JobEntityInterface $jobEntity): WriterInterface;
}