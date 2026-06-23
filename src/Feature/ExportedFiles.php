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
use Tobento\App\ImportExport\Controller\ExportedFilesCrudController;
use Tobento\Service\Acl\AclInterface;
use Tobento\Service\Menu\MenusInterface;
use Tobento\Service\Routing\RouterInterface;
use function Tobento\App\Translation\trans;

class ExportedFiles extends Boot
{
    public const INFO = [
        'boot' => [
            'Exported files CRUD',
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
     * @param bool $autoRegisterMediaFeatures Enable auto-registration of signed media features for exported files.
     * @param int $signedUrlExpiresInMinutes The number of minutes signed URLs for exported files remain valid.
     * @param bool $withAcl
     */
    public function __construct(
        protected null|string $menu = 'main',
        protected string $menuLabel = 'Exported Files',
        protected null|string $menuParent = null,
        protected bool $autoRegisterMediaFeatures = true,
        protected int $signedUrlExpiresInMinutes = 5,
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
        $acl->rule('import-export.exported-files')->description('User can access exported files.');
        
        if ($this->withAcl === false) {
            $acl->addPermissions(['import-export.exported-files']);
        }
        
        // Configure bindings:
        $app->set(ExportedFilesCrudController::class)->with([
            'signedUrlExpiresInMinutes' => $this->signedUrlExpiresInMinutes,
        ]);
        
        // Routes:
        $crud->routeController(
            ExportedFilesCrudController::class,
            middleware: [
                [
                    \Tobento\App\User\Middleware\VerifyRoutePermission::class,
                    'permissions' => [
                        'exported-files.index' => 'import-export.exported-files',
                        'exported-files.delete' => 'import-export.exported-files',
                        'exported-files.bulk' => 'import-export.exported-files',
                    ],
                ]
            ],
            except: ['store', 'create', 'update', 'edit', 'copy', 'show'],
            localized: true,
            whereId: '[\pL\pN _\-%\.]+',
        );
        
        // Menu:
        if ($this->menu) {
            $app->on(
                MenusInterface::class,
                function(MenusInterface $menus, AclInterface $acl, RouterInterface $router) {
                    if ($acl->can('import-export.exported-files')) {
                        $menus->menu($this->menu)
                            ->link($router->url('exported-files.index'), trans($this->menuLabel))
                            ->parent($this->menuParent)
                            ->id('exported-files.index');
                    }
                }
            );
        }
        
        // Register signed media features to enable secure display and download of exported files
        if ($this->autoRegisterMediaFeatures) {
            $features = $app->get(\Tobento\App\Media\FeaturesInterface::class);

            if (! $features->has('file-display-signed')) {
                $app->boot(new \Tobento\App\Media\Feature\FileDisplaySigned(
                    supportedStorages: ['uploads-private'],
                ));
            }

            if (! $features->has('file-download-signed')) {
                $app->boot(new \Tobento\App\Media\Feature\FileDownloadSigned(
                    supportedStorages: ['uploads-private'],
                ));
            }
        }
    }
}