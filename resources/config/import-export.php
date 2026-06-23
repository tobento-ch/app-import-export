<?php

/**
 * TOBENTO
 *
 * @copyright   Tobias Strub, TOBENTO
 * @license     MIT License, see LICENSE file distributed with this source code.
 * @author      Tobias Strub
 * @link        https://www.tobento.ch
 */

use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Tobento\App\ImportExport\Feature;
use Tobento\App\ImportExport\Hook;
use Tobento\App\ImportExport\Queue;
use Tobento\App\ImportExport\Registry;
use Tobento\App\ImportExport\Repo;
use Tobento\Service\Database\DatabasesInterface;
use Tobento\Service\FileStorage\StoragesInterface;
use Tobento\Service\Queue\QueueInterface;
use function Tobento\App\{directory};

return [

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    |
    | Enable or disable the import‑export features you want to use.
    | Each feature can be turned on or removed depending on your needs.
    |
    | See: https://github.com/tobento-ch/app-import-export#features
    |
    */
    
    'features' => [
        // CRUD for defining import/export jobs (reader + writer):
        new Feature\ImportExport(
            // A menu name to show the link or null if none.
            menu: 'main',
            menuLabel: 'Import & Export Jobs',
            // A menu parent name (e.g. 'system') or null if none.
            menuParent: null,

            // you may disable the ACL while testing for instance,
            // otherwise only users with the right permissions can access the page.
            withAcl: true,
        ),
        
        // Display a table of logged results from those import/export jobs:
        new Feature\JobResults(
            // A menu name to show the link or null if none.
            menu: 'main',
            menuLabel: 'Job Results',
            // A menu parent name (e.g. 'system') or null if none.
            menuParent: null,

            // you may disable the ACL while testing for instance,
            // otherwise only users with the right permissions can access the page.
            withAcl: true,
        ),
        
        // Display a table of generated/exported files:
        new Feature\ExportedFiles(
            // A menu name to show the link or null if none.
            menu: 'main',
            menuLabel: 'Exported Files',
            // A menu parent name (e.g. 'system') or null if none.
            menuParent: null,

            // Automatically register the signed media features required
            // for displaying and downloading exported files.
            autoRegisterMediaFeatures: true,

            // The number of minutes signed URLs remain valid.
            // Used for both display and download links.
            signedUrlExpiresInMinutes: 5,

            // you may disable the ACL while testing for instance,
            // otherwise only users with the right permissions can access the page.
            withAcl: true,
        ),
        
        // Display a table of imported files:
        new Feature\ImportedFiles(
            // A menu name to show the link or null if none.
            menu: 'main',
            menuLabel: 'Imported Files',
            // A menu parent name (e.g. 'system') or null if none.
            menuParent: null,

            // Automatically register the signed media features required
            // for displaying and downloading imported files.
            autoRegisterMediaFeatures: true,

            // The number of minutes signed URLs remain valid.
            // Used for both display and download links.
            signedUrlExpiresInMinutes: 5,

            // Disable ACL during development if needed.
            // When enabled, only users with the correct permissions
            // can access the Imported Files page.
            withAcl: true,
        ),
    ],
    
    /*
    |--------------------------------------------------------------------------
    | Registries
    |--------------------------------------------------------------------------
    |
    | Define the registries that provide the available readers and writers
    | for import and export operations.
    |
    | See: https://github.com/tobento-ch/app-import-export#available-registries
    |
    */
    
    'registries' => [
        // Readers --------------------------------------------------------------
        'csv.file.reader' => new Registry\CsvFileUploadReader(
            name: 'CSV File Upload',
        ),
        
        'file.storage.exports.reader' => new Registry\FileStorageReader(
            name: 'Exported Files',
            storageName: 'uploads-private',
            storageFolder: 'exports',
        ),
        'file.storage.imports.reader' => new Registry\FileStorageReader(
            name: 'Imported Files',
            storageName: 'uploads-private',
            storageFolder: 'imports',
        ),
        
        'json.file.reader' => new Registry\JsonFileUploadReader(
            name: 'JSON File Upload',
        ),
        
        'ndjson.file.reader' => new Registry\JsonFileUploadReader(
            name: 'ND JSON File Upload',
            allowedFileExtensions: ['ndjson'],
        ),
        
        // Writers --------------------------------------------------------------
        'csv.file.storage.writer' => new Registry\CsvFileStorageWriter(
            name: 'CSV File',
        ),
        
        'html.file.storage.writer' => new Registry\HtmlFileStorageWriter(
            name: 'HTML File',
        ),
        
        'json.file.storage.writer' => new Registry\JsonFileStorageWriter(
            name: 'JSON File',
            allowedFileExtensions: ['json', 'ndjson'],
        ),
        
        'pdf.file.storage.writer' => new Registry\PdfFileStorageWriter(
            name: 'PDF File',
        ),
        
        'xml.file.storage.writer' => new Registry\XmlFileStorageWriter(
            name: 'XML File',
        ),
    ],
    
    /*
    |--------------------------------------------------------------------------
    | Hooks
    |--------------------------------------------------------------------------
    |
    | Configure the hooks available for import and export processing.
    | Hooks allow you to extend job behavior by adding notifications,
    | lifecycle listeners, result handling, and other custom logic.
    |
    | See: https://github.com/tobento-ch/app-import-export#available-hooks
    |
    */
    
    'hooks' => [
        'save.result.successful' => new Hook\SaveJobResult(
            name: 'Save Successful Rows',
            mode: 'successful',
        ),
        
        'save.result.skipped' => new Hook\SaveJobResult(
            name: 'Save Skipped Rows',
            mode: 'skipped',
        ),
        
        'save.result.failed' => new Hook\SaveJobResult(
            name: 'Save Failed Rows',
            mode: 'failed',
            defaultSelected: true,
        ),
        
        'notify.current-user' => new Hook\NotifyCurrentUser(
            name: 'Keep me updated about this job',
            channels: ['browser'],
            defaultSelected: true,
        ),
        
        'notify.administrators' => new Hook\NotifyUsers(
            name: 'Notify Administrators via Account and Browser',
            roles: ['administrator'],
            channels: ['storage', 'browser'],
            defaultSelected: false,
        ),
    ],
    
    /*
    |--------------------------------------------------------------------------
    | Interfaces
    |--------------------------------------------------------------------------
    |
    | Do not change the interface's names as it may be used in other app bundles!
    |
    */
    
    'interfaces' => [
        Repo\JobRepositoryInterface::class =>
        static function(
            DatabasesInterface $databases,
            Repo\JobEntityFactory $entityFactory,
            null|ServerRequestInterface $request,
        ): Repo\JobRepositoryInterface {
            return new Repo\JobStorageRepository(
                storage: $databases->default('storage')->storage()->new(),
                table: 'import_export_jobs',
                entityFactory: $entityFactory,
                request: $request,
            );
        },
        
        Repo\JobResultRepositoryInterface::class =>
        static function(DatabasesInterface $databases): Repo\JobResultRepositoryInterface {
            return new Repo\JobResultStorageRepository(
                storage: $databases->default('storage')->storage()->new(),
                table: 'import_export_job_results',
            );
        },
        
        Repo\ExportedFileRepositoryInterface::class =>
        static function(StoragesInterface $storages): Repo\ExportedFileRepositoryInterface {
            return new Repo\ExportedFileRepository(
                storage: $storages->get('uploads-private'),
                rootFolder: 'exports',
            );
        },
        
        Repo\ImportedFileRepositoryInterface::class =>
        static function(StoragesInterface $storages): Repo\ImportedFileRepositoryInterface {
            return new Repo\ImportedFileRepository(
                storage: $storages->get('uploads-private'),
                rootFolder: 'imports',
            );
        },
        
        Queue\QueueHandlerInterface::class =>
        static function(QueueInterface $queue): Queue\QueueHandlerInterface {
            return new Queue\TimeBudgetQueueHandler(
                queue: $queue,
                queueName: 'database', // or null (default used)
                timeBudget: 20, // in seconds
            );
        },
    ],
    
];