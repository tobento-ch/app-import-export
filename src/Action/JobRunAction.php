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
 
namespace Tobento\App\ImportExport\Action;

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Tobento\App\AppInterface;
use Tobento\App\Http\Exception\NotFoundException;
use Tobento\App\ImportExport\Processor\ProcessorInterface;
use Tobento\App\ImportExport\Processor\QueueProcessor;
use Tobento\App\ImportExport\Queue\QueueHandlerInterface;
use Tobento\App\ImportExport\RegistriesInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\Http\Exception\ForbiddenException;
use Tobento\Service\Queue\QueueInterface;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\Responser\ResponserInterface;
use Tobento\Service\Routing\RouterInterface;
use Tobento\Service\Translation\TranslatorInterface;

class JobRunAction
{
    /**
     * Create a new instance.
     *
     * @param QueueInterface $queue
     */
    public function __construct(
        protected QueueInterface $queue,
    ) {}
    
    /**
     * Runs the job.
     *
     * @param int|string $id The job id to run.
     * @param RegistriesInterface $registries
     * @param JobRepositoryInterface $jobRepository
     * @param QueueHandlerInterface $queueHandler
     * @param TranslatorInterface $translator
     * @param RouterInterface $router
     * @param ResponserInterface $responser
     * @return ResponseInterface
     */
    public function __invoke(
        int|string $id,
        RegistriesInterface $registries,
        JobRepositoryInterface $jobRepository,
        QueueHandlerInterface $queueHandler,
        TranslatorInterface $translator,
        RouterInterface $router,
        ResponserInterface $responser,
    ): ResponseInterface {
        if (is_null($jobEntity = $jobRepository->findById($id))) {
            throw new NotFoundException();
        }
        
        $readerId = $jobEntity->readerId();
        $writerId = $jobEntity->writerId();
        
        if (!$registries->has($readerId) || !$registries->has($writerId)) {
            throw new NotFoundException();
        }
        
        if (in_array($jobEntity->status(), ['queued', 'processing'])) {
            throw new ForbiddenException($translator->trans('This job is already queued or processing and cannot be run again.'));
        }
        
        if (!in_array($jobEntity->status(), ['ready', 'completed', 'failed'])) {
            throw new ForbiddenException($translator->trans('This job cannot be run in its current status.'));
        }
        
        $queueHandler->handle(jobEntity: $jobEntity);
        
        $jobRepository->updateById(id: $id, attributes: [
            'status' => 'queued',
        ]);
        
        return $responser->redirect($router->url('import-export.index'));
    }
}