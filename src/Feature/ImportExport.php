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
use Tobento\App\ImportExport\Controller\ImportExportCrudController;
use Tobento\App\Language\RouteLocalizerInterface;
use Tobento\Service\Acl\AclInterface;
use Tobento\Service\Menu\MenusInterface;
use Tobento\Service\Routing\RouterInterface;
use function Tobento\App\Translation\trans;

class ImportExport extends Boot
{
    public const INFO = [
        'boot' => [
            'implements task repository interfaces',
            'routes import-export',
            'schedules import-export',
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
        protected string $menuLabel = 'Import & Export',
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
        $acl = $app->get(AclInterface::class);
        $acl->rule('import-export')->description('User can access import/export.');
        $acl->rule('import-export.create')->description('User can create import/export.');
        $acl->rule('import-export.edit')->description('User can edit import/export.');
        $acl->rule('import-export.delete')->description('User can delete import/export.');
        $acl->rule('import-export.run')->description('User can run import/export.');
        
        if ($this->withAcl === false) {
            $acl->addPermissions([
                'import-export', 'import-export.create', 'import-export.edit', 'import-export.delete', 'import-export.run',
            ]);
        }

        // Routes:
        $router = $app->get(RouterInterface::class);
        
        $crud->routeController(
            ImportExportCrudController::class,
            middleware: [
                [
                    \Tobento\App\User\Middleware\VerifyRoutePermission::class,
                    'permissions' => [
                        'import-export.index' => 'import-export',
                        'import-export.show' => 'import-export',
                        'import-export.create' => 'import-export.create',
                        'import-export.store' => 'import-export.create',
                        'import-export.copy' => 'import-export.create',
                        'import-export.edit' => 'import-export.edit',
                        'import-export.update' => 'import-export.edit',
                        'import-export.delete' => 'import-export.delete',
                        'import-export.bulk' => 'import-export.edit|import-export.delete',
                    ],
                ]
            ],
            except: ['show', 'copy'],
            localized: true,
        );
        
        $route = $router->post(
            uri: '{?locale}/import-export/{id}/run',
            handler: \Tobento\App\ImportExport\Action\JobRunAction::class,
        )->name('import-export.run')
         ->middleware(['can', 'permission' => 'import-export.run']);
        
        $app->get(RouteLocalizerInterface::class)->localizeRoute($route);
        
        // Menu:
        if ($this->menu) {
            $app->on(
                MenusInterface::class,
                function(MenusInterface $menus, AclInterface $acl, RouterInterface $router) {
                    if ($acl->can('import-export')) {
                        $menus->menu($this->menu)
                            ->link($router->url('import-export.index'), trans($this->menuLabel))
                            ->parent($this->menuParent)
                            ->id('import-export.index');
                    }
                }
            );
        }
    }
}