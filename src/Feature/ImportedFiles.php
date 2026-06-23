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
use Tobento\App\ImportExport\Controller\ImportedFilesCrudController;
use Tobento\Service\Acl\AclInterface;
use Tobento\Service\Menu\MenusInterface;
use Tobento\Service\Routing\RouterInterface;
use function Tobento\App\Translation\trans;

class ImportedFiles extends Boot
{
    public const INFO = [
        'boot' => [
            'Imported files CRUD',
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
     * @param bool $autoRegisterMediaFeatures Enable auto-registration of signed media features for imported files.
     * @param int $signedUrlExpiresInMinutes The number of minutes signed URLs for imported files remain valid.
     * @param bool $withAcl
     */
    public function __construct(
        protected null|string $menu = 'main',
        protected string $menuLabel = 'Imported Files',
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
        $acl->rule('import-export.imported-files')->description('User can access imported files.');
        
        if ($this->withAcl === false) {
            $acl->addPermissions(['import-export.imported-files']);
        }
        
        // Configure bindings:
        $app->set(ImportedFilesCrudController::class)->with([
            'signedUrlExpiresInMinutes' => $this->signedUrlExpiresInMinutes,
        ]);
        
        // Routes:
        $crud->routeController(
            ImportedFilesCrudController::class,
            middleware: [
                [
                    \Tobento\App\User\Middleware\VerifyRoutePermission::class,
                    'permissions' => [
                        'imported-files.index' => 'import-export.imported-files',
                        'imported-files.delete' => 'import-export.imported-files',
                        'imported-files.bulk' => 'import-export.imported-files',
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
                    if ($acl->can('import-export.imported-files')) {
                        $menus->menu($this->menu)
                            ->link($router->url('imported-files.index'), trans($this->menuLabel))
                            ->parent($this->menuParent)
                            ->id('imported-files.index');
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