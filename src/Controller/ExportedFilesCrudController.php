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
 
namespace Tobento\App\ImportExport\Controller;

use Tobento\App\Crud\AbstractCrudController;
use Tobento\App\Crud\Action;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Action\ActionsInterface;
use Tobento\App\Crud\Button;
use Tobento\App\Crud\Entity\Entity;
use Tobento\App\Crud\Entity\EntityInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\Crud\Field\FieldsInterface;
use Tobento\App\Crud\Filter;
use Tobento\App\Crud\Filter\FiltersInterface;
use Tobento\App\Crud\Filter\FilterInterface;
use Tobento\App\ImportExport\Repo\ExportedFileRepositoryInterface;
use Tobento\Service\Dater\Dater;
use Tobento\Service\Routing\RouterInterface;
use function Tobento\App\Translation\trans;

class ExportedFilesCrudController extends AbstractCrudController
{
    /**
     * Must be unique, lowercase and only of [a-z-] characters.
     */
    public const RESOURCE_NAME = 'exported-files';
    
    /**
     * Create a new instance.
     *
     * @param ExportedFileRepositoryInterface $repository
     * @param RouterInterface $router
     * @param int $signedUrlExpiresInMinutes
     */
    public function __construct(
        ExportedFileRepositoryInterface $repository,
        protected RouterInterface $router,
        protected int $signedUrlExpiresInMinutes = 5,
    ) {
        $this->repository = $repository;
    }
    
    /**
     * Returns the entity id name.
     *
     * @return string
     */
    public function entityIdName(): string
    {
        return 'name';
    }
    
    /**
     * Create entity from object.
     *
     * @param object $object
     * @return EntityInterface
     */
    public function createEntityFromObject(object $object): EntityInterface
    {
        return new Entity(
            attributes: [
                'path' => $object->path(),
                'name' => $object->name(),
                'extension' => $object->extension(),
                'mimetype' => $object->mimeType(),
                'size' => $object->humanSize(),
                'created_at' => $object->lastModified(),
            ],
            idAttributeName: $this->entityIdName(),
        );
    }
    
    /**
     * Returns the configured fields.
     *
     * @param ActionInterface $action
     * @return iterable<FieldInterface>|FieldsInterface
     */
    protected function configureFields(ActionInterface $action): iterable|FieldsInterface
    {
        if (in_array($action->name(), ['store', 'update', 'show'])) {
            return [];
        }

        yield new Field\Text(name: 'name', label: trans('Name'))
            ->group(trans('File'));
        
        yield new Field\Text(name: 'size', label: trans('Size'))
            ->type('number')
            ->group(trans('File'));
        
        yield new Field\Text(name: 'created_at', label: trans('Created At'))
            ->group(trans('File'))
            ->formatValue(new Field\Formatter\Date(format: 'EEEE, dd. MMMM yyyy, HH:mm'));
    }
    
    /**
     * Returns the configured actions.
     *
     * @return iterable<ActionInterface>|ActionsInterface
     */
    protected function configureActions(): iterable|ActionsInterface
    {
        return [
            new Action\Index(title: trans('Exported Files'))
                ->addButton(
                    new Button\Link(label: trans('Display'), group: 'entity')
                        ->name('display')
                        ->linkToUrl(function(EntityInterface $entity): string {
                            return (string)$this->router->url(
                                name: 'media.file.display.signed',
                                parameters: ['storage' => 'uploads-private', 'path' => $entity->get('path', '')],
                                throw: false,
                            )->sign(new Dater()->addMinutes($this->signedUrlExpiresInMinutes));
                        })
                        ->raw()
                )
                ->addButton(
                    new Button\Link(label: trans('Download'), group: 'entity')
                        ->name('download')
                        ->linkToUrl(function(EntityInterface $entity): string {
                            return (string)$this->router->url(
                                name: 'media.file.download.signed',
                                parameters: ['storage' => 'uploads-private', 'path' => $entity->get('path', '')],
                                throw: false,
                            )->sign(new Dater()->addMinutes($this->signedUrlExpiresInMinutes));
                        })
                        ->raw()
                ),
            
            new Action\Delete(),
            
            new Action\BulkDelete(),
            
            new Action\BulkDownloadZip(
                name: 'download-zip',
                title: trans('Download ZIP'),
            )
                ->modalPosition('top'),
        ];
    }
    
    /**
     * Returns the configured filters.
     *
     * @param ActionInterface $action
     * @return iterable<FilterInterface>|FiltersInterface
     */
    protected function configureFilters(ActionInterface $action): iterable|FiltersInterface
    {
        return [
            ...new Filter\Fields()->fields($action->fields())->toFilters(),
            
            new Filter\FieldsSortOrder(),
            
            new Filter\ModalButton()->group('header'),
            
            new Filter\Group(name: 'group-columns')->group('modal')->label(trans('Columns'))->open(false),
            
            new Filter\Columns()->group('group-columns'),
            
            new Filter\Group(name: 'group-pagination')->group('modal')->label(trans('Pagination'))->open(false),
            
            new Filter\PaginationItemsPerPage()
                ->group('group-pagination')
                ->open(false),
            
            new Filter\Pagination(maxItemsPerPage: 2000)->group('footer'),
        ];
    }
}