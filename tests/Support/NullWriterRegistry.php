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

namespace Tobento\App\ImportExport\Test\Support;

use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Registry\RegistryInterface;
use Tobento\App\ImportExport\Registry\RegistryWriterInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Writer\NullWriter;
use Tobento\Service\ReadWrite\WriterInterface;

class NullWriterRegistry implements RegistryInterface, RegistryWriterInterface
{
    public function name(): string
    {
        return 'null.writer';
    }

    public function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        return [];
    }

    public function createModifiers(
        ContainerInterface $container,
        JobEntityInterface $jobEntity
    ): ModifiersInterface {
        return new Modifier\Modifiers();
    }

    public function createWriter(ContainerInterface $container, JobEntityInterface $jobEntity): WriterInterface
    {
        return new NullWriter();
    }
}