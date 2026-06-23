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
use Tobento\App\ImportExport\Controller\JobResultCrudController;
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobResultRepositoryInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\ReadWrite\Reader;
use Tobento\Service\ReadWrite\ReaderInterface;
use function Tobento\App\Translation\trans;

/**
 * Reader registry that reprocesses results from a previous job, using either
 * selected IDs or stored filters, returning each result as an editable row.
 */
class ReprocessJobResultsReader implements RegistryInterface, RegistryReaderInterface
{
    /**
     * Create a new instance.
     *
     * @param JobResultRepositoryInterface $jobResultRepository
     * @param string $name
     */
    final public function __construct(
        private JobRepositoryInterface $jobRepository,
        private JobResultRepositoryInterface $jobResultRepository,
        private null|string $name = null,
    ) {}
    
    /**
     * Returns the registry name.
     *
     * @return string
     */
    public function name(): string
    {
        if (is_null($this->name)) {
            return trans('Reprocess Job Results Reader');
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
        return [];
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
        $originalJobId = $jobEntity->get('meta.original_job_id');

        if (!$originalJobId) {
            throw new ReaderCreateException('Missing original_job_id for reprocess reader');
        }
        
        // Handle selection mode
        $selectionMode = $jobEntity->get('meta.selection_mode', 'ids');
        
        // Ids selection mode
        if ($selectionMode === 'ids') {
            $where = ['id' => ['in' => $jobEntity->get('meta.ids', [])]];
            $orderBy = [];
        } else {
            // filtered selection mode
            $where = $jobEntity->get('meta.filters.where', []);
            $orderBy = $jobEntity->get('meta.filters.orderBy', []);
        }
        
        $where['job_id'] = $originalJobId;
        
        return new Reader\RepositoryReader(
            repository: $this->jobResultRepository,
            where: $where,
            orderBy: $orderBy,
            objectToArray: static function (object $entity): array {
                return $entity->get('row_edited') ?? $entity->get('row', []);
            },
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
        $originalJob = $this->jobRepository->findById((string)$jobEntity->get('meta.original_job_id'));
        
        if (is_null($originalJob)) {
            return new Modifier\Modifiers();
        }
        
        $readerRegistry = $container->get(RegistriesInterface::class)
            ->get($originalJob->readerId());

        return $readerRegistry->createModifiers($container, $originalJob);
    }
}