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
 
namespace Tobento\App\ImportExport\Boot;

use Psr\Container\ContainerInterface;
use Tobento\App\AppInterface;
use Tobento\App\Boot;
use Tobento\App\Boot\Config;
use Tobento\App\Migration\Boot\Migration;
use Tobento\App\ImportExport\Hooks;
use Tobento\App\ImportExport\HooksInterface;
use Tobento\App\ImportExport\Registries;
use Tobento\App\ImportExport\RegistriesInterface;

class ImportExport extends Boot
{
    public const INFO = [
        'boot' => [
            'installs and loads import-export config',
            'implements the required interfaces',
            'boots features',
        ],
    ];

    public const BOOT = [
        Config::class,
        Migration::class,
        \Tobento\App\Database\Boot\Database::class,
        \Tobento\App\Translation\Boot\Translation::class,
        \Tobento\App\Queue\Boot\Queue::class,
        \Tobento\App\Notifier\Boot\Notifier::class,
        \Tobento\App\Pdf\Boot\Pdf::class,
    ];

    /**
     * Boot application services.
     *
     * @param Config $config
     * @param Migration $migration
     * @return void
     */
    public function boot(
        Config $config,
        Migration $migration,
    ): void {
        // Migration:
        $migration->install(\Tobento\App\ImportExport\Migration\ImportExport::class);
        
        // Load the config:
        $config = $config->load('import-export.php');
        
        // Interfaces:
        foreach($config['interfaces'] ?? [] as $interface => $implementation) {
            $this->app->set($interface, $implementation);
        }
        
        $this->app->set(RegistriesInterface::class, static function (ContainerInterface $container) use ($config) {
            $registries = new Registries(container: $container);
            
            foreach($config['registries'] ?? [] as $id => $registry) {
                $registries->add(id: $id, registry: $registry);
            }
            
            return $registries;
        });
        
        $this->app->set(HooksInterface::class, static function () use ($config) {
            $hooks = new Hooks();
            
            foreach($config['hooks'] ?? [] as $id => $hook) {
                $hooks->add(id: $id, hook: $hook);
            }
            
            return $hooks;
        });
        
        // Migrate repositories:
        $migration->install(\Tobento\App\ImportExport\Migration\Repositories::class);
        
        // Features:
        foreach($config['features'] ?? [] as $feature) {
            if (is_string($feature)) {
                $feature = $this->app->make($feature);
            }
            
            $this->app->boot($feature);
        }
    }
}