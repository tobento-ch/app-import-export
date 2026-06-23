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
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Reader;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\Upload\Validator;
use Tobento\Service\Upload\ValidatorInterface;
use function Tobento\App\Translation\trans;

class CsvFileUploadReader extends AbstractFileUploadReader
{
    /**
     * Returns the supported file extensions.
     *
     * @return array<array-key, string>
     */
    protected function supportedFileExtensions(): array
    {
        return ['csv'];
    }
    
    /**
     * Returns the allowed file extensions.
     *
     * @return array<array-key, string>
     */
    protected function allowedFileExtensions(): array
    {
        return ['csv'];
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
                    return new Validator\Csv(
                        allowedExtensions: ['csv'],
                        strictFilenameCharacters: true,
                        maxFilenameLength: 255,
                        maxFileSizeInKb: $this->maxFileSizeInKb,
                    );
                });
            }
            
            yield $field;
        }
        
        if (in_array($action->name(), ['edit', 'update'])) {

            yield new Field\Select(name: 'reader.csv.delimiter', label: trans('Delimiter'))
                ->group(trans('Reader'))
                ->options([
                    'auto' => trans('Auto Detection'),
                    ','  => trans('Comma (,)'),
                    ';'  => trans('Semicolon (;)'),
                    "\t" => trans('Tab (\\t)'),
                    '|'  => trans('Pipe (|)'),
                    ':'  => trans('Colon (:)'),
                ])
                ->selected('auto')
                ->validate('required');

            yield new Field\Select(name: 'reader.csv.enclosure', label: trans('Enclosure'))
                ->group(trans('Reader'))
                ->options([
                    '"'  => trans('Double Quote (")'),
                    "'"  => trans("Single Quote (')"),
                ])
                ->selected('"')
                ->validate('required');

            yield new Field\Select(name: 'reader.csv.escape', label: trans('Escape Character'))
                ->group(trans('Reader'))
                ->options([
                    '\\' => trans('Backslash (\\)'),
                    '"'  => trans('Double Quote (")'),
                ])
                ->selected('\\')
                ->validate('required');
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

        if ($file->extension() !== 'csv') {
            throw new ReaderCreateException(
                sprintf('%s does not support %s file', static::class, $file->extension())
            );
        }
        
        // Get user-selected data
        $delimiter = $jobEntity->get('reader.csv.delimiter', 'auto');
        $enclosure = $jobEntity->get('reader.csv.enclosure', '"');
        $escape = $jobEntity->get('reader.csv.escape', '\\');
        
        // Auto-detect if user selected "auto"
        if ($delimiter === 'auto') {
            $stream = $file->stream();
            $stream->rewind();
            $firstLine = $stream->read(2048); // read first chunk
            $delimiter = $this->detectDelimiter($firstLine);
        }

        // Ensure delimiter is a single character
        if ($delimiter === '\\t' || $delimiter === 't') {
            $delimiter = "\t";
        }

        if (strlen($delimiter) !== 1) {
            $delimiter = ','; // safe fallback
        }
        
        return new Reader\CsvStream(
            stream: $file->stream(),
            delimiter: $delimiter,
            enclosure: $enclosure,
            escape: $escape
        );
    }
    
    /**
     * Detect delimiter.
     *
     * @param string $line
     * @return string
     */
    protected function detectDelimiter(string $line): string
    {
        $delimiters = [",", ";", "\t", "|", ":"];

        $counts = [];

        foreach ($delimiters as $delimiter) {
            $counts[$delimiter] = substr_count($line, $delimiter);
        }

        // Pick the delimiter with the highest count
        arsort($counts);

        // If all counts are zero, default to comma
        $best = array_key_first($counts);
        
        return $counts[$best] > 0 ? $best : ",";
    }
}