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
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\FileStorage\FileNotFoundException;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\ReadWrite\Reader;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\Upload\Validator;
use Tobento\Service\Upload\ValidatorInterface;
use function Tobento\App\Translation\trans;

class JsonFileUploadReader extends AbstractFileUploadReader
{
    /**
     * Returns the supported file extensions.
     *
     * @return array<array-key, string>
     */
    protected function supportedFileExtensions(): array
    {
        return ['json', 'ndjson'];
    }
    
    /**
     * Returns the allowed file extensions.
     *
     * @return array<array-key, string>
     */
    protected function allowedFileExtensions(): array
    {
        return !empty($this->allowedFileExtensions) ? $this->allowedFileExtensions : ['json'];
    }
    
    /**
     * Returns the configured fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    public function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        foreach(parent::configureFields($action) as $field) {
            if ($field->name() === 'reader.file.src' && $field instanceof Field\FileSource) {
                $field->validator(function(): ValidatorInterface {
                    return new Validator\Ndjson(
                        allowedExtensions: $this->allowedFileExtensions(),
                        strictFilenameCharacters: true,
                        maxFilenameLength: 255,
                        maxFileSizeInKb: $this->maxFileSizeInKb,
                    );
                });
            }
            
            yield $field;
        }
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
        }
        
        throw new ReaderCreateException(
            sprintf('%s does not support %s file', static::class, $file->extension())
        );
    }
}