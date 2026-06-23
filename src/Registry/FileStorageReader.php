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
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\FileStorage\FileInterface;
use Tobento\Service\FileStorage\FileNotFoundException;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader;
use Tobento\Service\ReadWrite\ReaderInterface;
use function Tobento\App\Translation\trans;

class FileStorageReader implements RegistryInterface, RegistryReaderInterface
{
    protected array $supportedFileExtensions = ['json', 'ndjson', 'csv'];
    
    /**
     * Create a new instance.
     *
     * @param string $storageName
     * @param null|string $storageFolder
     * @param bool $includeSubfolders
     * @param null|string $sortFilesBy Options: null (no sorting), 'name', 'lastModified'
     * @param string $name
     */
    final public function __construct(
        protected string $storageName,
        protected null|string $storageFolder = null,
        protected bool $includeSubfolders = true,
        protected null|string $sortFilesBy = 'name',
        protected null|string $name = null,
        protected array $allowedFileExtensions = ['json', 'ndjson', 'csv'],
    ) {
        $this->verifyStorageFolder($storageFolder);
        $this->verifyAllowedFileExtensions($this->allowedFileExtensions);
        
        if (
            !is_null($this->sortFilesBy)
            && !in_array($this->sortFilesBy, ['name', 'lastModified'], true))
        {
            throw new InvalidArgumentException(
                sprintf('Invalid sortFilesBy value "%s". Allowed: name, lastModified.', $this->sortFilesBy)
            );
        }
    }
    
    /**
     * Returns the registry name.
     *
     * @return string
     */
    public function name(): string
    {
        if (is_null($this->name)) {
            return $this->storageName;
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
        $container = $action->container();
        $storages = $container->get(StoragesInterface::class);
        
        if (!$storages->has($this->storageName)) {
            // instead of throwing we just render field but with validation required
            // so it would fail
            yield new Field\Select(name: 'reader.file', label: trans('File'))
                ->group(trans('Reader'))
                ->options([])
                ->validate('required');
            
            return;
        }
        
        $storage = $storages->get($this->storageName);
        
        $files = $storage->with('lastModified')->files(
            path: (string)$this->storageFolder,
            recursive: $this->includeSubfolders,
        )->filter(
            fn(FileInterface $f): bool => in_array(strtolower($f->extension()), $this->allowedFileExtensions)
        );

        switch ($this->sortFilesBy) {
            case 'lastModified':
                $files = $files->sort(
                    fn(FileInterface $a, FileInterface $b) => $b->lastModified() <=> $a->lastModified()
                );
                break;
            case 'name':
                $files = $files->sort(
                    fn(FileInterface $a, FileInterface $b) => $a->path() <=> $b->path()
                );
                break;
        }
        
        $paths = array_map(fn (FileInterface $f) => $f->path(), $files->all());
        
        $paths = array_combine($paths, $paths);

        if (empty($paths)) {
            $paths = ['' => trans('No files found')];
        }
        
        yield new Field\Select(name: 'reader.file', label: trans('File'))
            ->group(trans('Reader'))
            ->options($paths);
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
        $file = $this->getFile(container: $container, jobEntity: $jobEntity);

        switch ($file->extension()) {
            case 'json':
                return new Reader\JsonStream(stream: $file->stream());
            case 'ndjson':
                return new Reader\NdJsonStream(stream: $file->stream());
            case 'csv':
                return new Reader\CsvStream(stream: $file->stream());
        }
        
        throw new ReaderCreateException(
            sprintf('Unsupported file extension: %s', $file->extension())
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
        return new Modifier\Modifiers();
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
        $storages = $container->get(StoragesInterface::class);
        
        if (! $storages->has($this->storageName)) {
            throw new ReaderCreateException(sprintf('File storage %s not found', $this->storageName));
        }
        
        $storage = $storages->get($this->storageName);
        $file = $jobEntity->get('reader.file', '');
        
        try {
            $file = $storage->with('stream', 'mimeType')->file(path: $file);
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
            if (!in_array($extension, $this->supportedFileExtensions)) {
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
    private function verifyStorageFolder(null|string $folder): void
    {
        if (is_null($folder)) {
            return;
        }
        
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