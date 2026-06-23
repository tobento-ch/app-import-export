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
 
namespace Tobento\App\ImportExport\Feature;

use Tobento\App\AppInterface;
use Tobento\App\Boot;
use Tobento\App\Crud\Boot\Crud;
use Tobento\App\ImportExport\Controller\JobResultCrudController;
use Tobento\Service\Acl\AclInterface;
use Tobento\Service\Menu\MenusInterface;
use Tobento\Service\Routing\RouterInterface;
use function Tobento\App\Translation\trans;

class JobResults extends Boot
{
    public const INFO = [
        'boot' => [
            'Import/export job results CRUD',
        ],
    ];

    public const BOOT = [
        \Tobento\App\User\Boot\Acl::class,
        \Tobento\App\User\Boot\User::class,
        \Tobento\App\User\Boot\HttpUserErrorHandler::class,
        Crud::class,
    ];
    
    /**
     * Create a new instance.
     *
     * @param null|string $menu The menu name or null if none.
     * @param string $menuLabel The menu label.
     * @param null|string $menuParent The menu parent or null if none.
     * @param bool $withAcl
     */
    public function __construct(
        protected null|string $menu = 'main',
        protected string $menuLabel = 'Job Results',
        protected null|string $menuParent = null,
        protected bool $withAcl = true,
    ) {}

    /**
     * Boot application services.
     *
     * @param AppInterface $app
     * @param Crud $crud
     * @return void
     */
    public function boot(AppInterface $app, Crud $crud): void
    {
        // Acl:
        $acl = $app->get(AclInterface::class);
        $acl->rule('import-export.results')->description('User can view job results, edit stored rows, export or download them, and trigger reprocessing.');
        
        if ($this->withAcl === false) {
            $acl->addPermissions(['import-export.results']);
        }
        
        // Routes:
        $crud->routeController(
            JobResultCrudController::class,
            middleware: [
                [
                    \Tobento\App\User\Middleware\VerifyRoutePermission::class,
                    'permissions' => [
                        'import-export-results.index' => 'import-export.results',
                        'import-export-results.show' => 'import-export.results',
                        'import-export-results.edit' => 'import-export.results',
                        'import-export-results.update' => 'import-export.results',
                        'import-export-results.delete' => 'import-export.results',
                        'import-export-results.bulk' => 'import-export.results',
                    ],
                ]
            ],
            except: ['copy'],
            localized: true,
        );
        
        // Menu:
        if ($this->menu) {
            $app->on(
                MenusInterface::class,
                function(MenusInterface $menus, AclInterface $acl, RouterInterface $router) {
                    if ($acl->can('import-export.results')) {
                        $menus->menu($this->menu)
                            ->link($router->url('import-export-results.index'), trans($this->menuLabel))
                            ->parent($this->menuParent)
                            ->id('import-export.results.index');
                    }
                }
            );
        }
    }
}