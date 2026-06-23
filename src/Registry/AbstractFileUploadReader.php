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
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Html\Message;
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\FileStorage\FileInterface;
use Tobento\Service\FileStorage\FileNotFoundException;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\ReaderInterface;
use function Tobento\App\Translation\trans;

abstract class AbstractFileUploadReader implements RegistryInterface, RegistryReaderInterface
{
    use Traits\IsDynamicRegistry;
    
    /**
     * Create a new instance.
     *
     * @param string $name
     * @param array<array-key, string> $allowedFileExtensions
     * @param null|int $maxFileSizeInKb
     * @param string $storageName
     * @param string $storageFolder
     */
    final public function __construct(
        protected string $name = 'File Upload',
        protected array $allowedFileExtensions = [],
        protected null|int $maxFileSizeInKb = null,
        protected string $storageName = 'uploads-private',
        protected string $storageFolder = 'imports',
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
        if (in_array($action->name(), ['create', 'store', 'delete', 'bulk-delete'])) {
            yield new Field\FileSource(name: 'reader.file.src', label: trans('Upload'))
                ->group(trans('Reader'))
                ->storage(name: $this->storageName)
                ->folder(path: $this->storageFolder)
                ->allowedExtensions(...$this->allowedFileExtensions())
                ->maxFileSizeInKb($this->maxFileSizeInKb)
                ->required();
        } else {
            $container = $action->container();
            $registries = $container->get(RegistriesInterface::class);
            
            $file = $this->getFile(
                container: $container,
                jobEntity: new JobEntity($action->entity()->toArray()),
            );
            
            // We override default reader to set file data
            yield new Field\Select(name: 'reader_id', label: trans('Reader'))
                ->group(trans('Reader'))
                ->options($registries->readers()->names())
                ->infoText(new Message(
                    keyedList: [
                        'Filename' => $file->name(),
                        'Size' => $file->humanSize(),
                    ],
                    attributes: ['class' => 'mt-s'],
                ))
                ->disabled(action: 'edit|update');
            
            yield new Field\Value(name: 'reader.file.src')
                ->group(trans('Reader'))
                ->value($action->entity()->get('reader.file.src', ''));
        }
        
        yield new Field\Value(name: 'reader.file.storage')
            ->group(trans('Reader'))
            ->value($this->storageName);

        yield new Field\Value(name: 'reader.file.folder')
            ->group(trans('Reader'))
            ->value($this->storageFolder);
    }
    
    /**
     * Create reader.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ReaderInterface
     * @throws ReaderCreateException
     */
    abstract public function createReader(ContainerInterface $container, JobEntityInterface $jobEntity): ReaderInterface;
    
    /**
     * Create modifiers.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ModifiersInterface
     */
    public function createModifiers(ContainerInterface $container, JobEntityInterface $jobEntity): ModifiersInterface
    {
        return new Modifier\Modifiers();
    }
    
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
     * Get the file.
     *
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return FileInterface
     * @throws ReaderCreateException
     */
    protected function getFile(ContainerInterface $container, JobEntityInterface $jobEntity): FileInterface
    {
        $storageName = $jobEntity->get('reader.file.storage', $this->storageName);
        $src = $jobEntity->get('reader.file.src', '');
        
        $storages = $container->get(StoragesInterface::class);
        
        if (! $storages->has($storageName)) {
            throw new ReaderCreateException(sprintf('File storage %s not found', $storageName));
        }
        
        $storage = $storages->get($storageName);
        
        try {
            $file = $storage->with('stream', 'mimeType')->file(path: $src);
        } catch (FileNotFoundException $e) {
            throw new ReaderCreateException(message: $e->getMessage(), previous: $e);
        }

        if (is_null($stream = $file->stream())) {
            throw new ReaderCreateException(sprintf('Stream file %s is empty', $file->path()));
        }
        
        return $file;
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