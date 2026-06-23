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

use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\WriterInterface;
use function Tobento\App\Translation\trans;

abstract class AbstractFileStorageWriter implements RegistryInterface, RegistryWriterInterface
{
    use Traits\IsDynamicRegistry;
    
    /**
     * Create a new instance.
     *
     * @param string $name
     * @param array<array-key, string> $allowedFileExtensions
     * @param string $storageName
     * @param string $storageFolder
     */
    final public function __construct(
        protected string $name = 'File Upload',
        protected array $allowedFileExtensions = [],
        protected string $storageName = 'uploads-private',
        protected string $storageFolder = 'exports',
    ) {
        $this->verifyStorageFolder($storageFolder);
        $this->verifyAllowedFileExtensions($this->allowedFileExtensions());
    }
    
    /**
     * Returns the registry name.
     *
     * @return string
     */
    public function name(): string
    {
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
    abstract public function createWriter(ContainerInterface $container, JobEntityInterface $jobEntity): WriterInterface;
    
    /**
     * Create modifiers.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ModifiersInterface
     */
    abstract public function createModifiers(ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface;
    
    /**
     * Returns the supported file extensions.
     *
     * @return array<array-key, string>
     */
    abstract protected function supportedFileExtensions(): array;

    /**
     * Returns the allowed file extensions.
     *
     * @return array<array-key, string>
     */
    protected function allowedFileExtensions(): array
    {
        return $this->allowedFileExtensions;
    }
    
    /**
     * Verifies the allowed file extensions.
     *
     * @param array<array-key, string> $extensions
     * @return void
     * @throws InvalidArgumentException
     */
    private function verifyAllowedFileExtensions(array $extensions): void
    {
        foreach($extensions as $extension) {
            if (!in_array($extension, $this->supportedFileExtensions())) {
                throw new InvalidArgumentException(sprintf('The allowed file extension %s is not supported.', $extension));
            }
        }
    }
    
    /**
     * Verifies the storage folder.
     *
     * @param string $folder
     * @return void
     * @throws InvalidArgumentException
     */
    private function verifyStorageFolder(string $folder): void
    {
        if (str_contains($folder, '..')) {
            throw new InvalidArgumentException('storageFolder must not contain path traversal.');
        }

        if (!preg_match('/^[a-zA-Z0-9_\-\/]+$/', $folder)) {
            throw new InvalidArgumentException(
                sprintf('The storageFolder "%s" contains invalid characters.', $folder)
            );
        }
    }
}