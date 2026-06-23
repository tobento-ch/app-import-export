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

namespace Tobento\App\ImportExport\Migration;

use Tobento\Service\Dir\DirsInterface;
use Tobento\Service\Migration\Action\DirCopy;
use Tobento\Service\Migration\Action\DirDelete;
use Tobento\Service\Migration\Action\FilesCopy;
use Tobento\Service\Migration\Action\FilesDelete;
use Tobento\Service\Migration\Actions;
use Tobento\Service\Migration\ActionsInterface;
use Tobento\Service\Migration\MigrationInterface;

class ImportExport implements MigrationInterface
{
    protected array $configFiles;
    
    protected array $transFiles;
    
    /**
     * Create a new Task instance.
     *
     * @param DirsInterface $dirs
     */
    public function __construct(
        protected DirsInterface $dirs,
    ) {
        $resources = realpath(__DIR__.'/../../').'/resources/';
        
        $this->configFiles = [
            $this->dirs->get('config') => [
                $resources.'config/import-export.php',
            ],
        ];
        
        $this->transFiles = [
            $this->dirs->get('trans').'en/' => [
                $resources.'trans/en/en-import-export.json',
                $resources.'trans/en/validator.import-export.json',
            ],
            $this->dirs->get('trans').'de/' => [
                $resources.'trans/de/de-import-export.json',
                $resources.'trans/de/validator.import-export.json',
            ],
        ];
    }
    
    /**
     * Return a description of the migration.
     *
     * @return string
     */
    public function description(): string
    {
        return 'Import/Export config and translation files.';
    }
        
    /**
     * Return the actions to be processed on install.
     *
     * @return ActionsInterface
     */
    public function install(): ActionsInterface
    {
        $resources = realpath(__DIR__.'/../../').'/resources/';
        
        return new Actions(
            new FilesCopy(
                files: $this->configFiles,
                type: 'config',
                description: 'Import/Export config file.',
            ),
            new FilesCopy(
                files: $this->transFiles,
                type: 'trans',
                description: 'Translation files.',
            ),
            new DirCopy(
                dir: $resources.'views/import-export/',
                destDir: $this->dirs->get('views').'import-export/',
                name: 'Import/Export views',
                type: 'views',
                description: 'Import/Export view files.',
            ),
            new DirCopy(
                dir: $resources.'assets/import-export/',
                destDir: $this->dirs->get('public').'assets/import-export/',
                name: 'Import/Export assets',
                type: 'assets',
                description: 'Import/Export assets.',
            ),
        );
    }

    /**
     * Return the actions to be processed on uninstall.
     *
     * @return ActionsInterface
     */
    public function uninstall(): ActionsInterface
    {
        return new Actions(
            new FilesDelete(
                files: $this->configFiles,
                type: 'config',
                description: 'Import/Export config file.',
            ),
            new FilesDelete(
                files: $this->transFiles,
                type: 'trans',
                description: 'Translation files.',
            ),
            new DirDelete(
                dir: $this->dirs->get('views').'import-export/',
                name: 'Import/Export views',
                type: 'views',
                description: 'View files.',
            ),
            new DirDelete(
                dir: $this->dirs->get('public').'assets/import-export/',
                name: 'Import/Export assets',
                type: 'assets',
                description: 'Import/Export assets.',
            ),
        );
    }
}