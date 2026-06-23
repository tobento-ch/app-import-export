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

namespace Tobento\App\ImportExport\Test\App\Migration;

use Tobento\Service\Migration\MigrationInterface;
use Tobento\Service\Migration\ActionsInterface;
use Tobento\Service\Migration\Actions;
use Tobento\Service\Migration\Action\DirCopy;
use Tobento\Service\Migration\Action\DirDelete;
use Tobento\Service\Dir\DirsInterface;

class Resources implements MigrationInterface
{
    public function __construct(
        protected DirsInterface $dirs,
    ) {}
    
    public function description(): string
    {
        return 'Test files';
    }

    public function install(): ActionsInterface
    {
        $resources = realpath(__DIR__.'/../../').'/resources/';
        
        return new Actions(
            new DirCopy(
                dir: $resources.'uploads-private/',
                destDir: $this->dirs->get('app').'storage/uploads-private/',
                name: 'Media upload files',
                type: 'uploads',
                description: 'Media upload files.',
            ),
            new DirCopy(
                dir: $resources.'uploads-public/',
                destDir: $this->dirs->get('app').'storage/uploads-public/',
                name: 'Media upload files',
                type: 'uploads',
                description: 'Media upload files.',
            ),
        );
    }

    public function uninstall(): ActionsInterface
    {
        return new Actions();
    }
}