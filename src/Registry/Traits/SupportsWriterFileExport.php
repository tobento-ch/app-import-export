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
 
namespace Tobento\App\ImportExport\Registry\Traits;

use Generator;
use Psr\Container\ContainerInterface;
use Tobento\App\Crud\Action\ActionInterface;
use Tobento\App\Crud\Field;
use Tobento\App\Crud\Field\FieldInterface;
use Tobento\App\ImportExport\Modifier\FileExportModifier;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\ModifiersInterface;
use function Tobento\App\Translation\trans;

trait SupportsWriterFileExport
{
    /**
     * Returns the configured file export fields.
     *
     * @param ActionInterface $action
     * @return Generator<FieldInterface>
     */
    protected function configureFileExportFields(ActionInterface $action): Generator
    {
        // Use explicit string keys to avoid generator key collisions.
        // Without keys, PHP assigns numeric keys (0,1,2...), and `yield from`
        // would overwrite earlier fields in configureFields() that use the same keys.
        
        yield 'writer.file_output_mode' => new Field\Select(
            name: 'writer.file_output_mode',
            label: trans('File Output Mode'),
        )
            ->group(trans('Writer'))
            ->options([
                'raw' => trans('Raw (no changes)'),
                'url' => trans('URL (public or signed)'),
                'base64' => trans('Base64 (embedded)'),
            ])
            ->infoText(trans('Controls how file fields appear in exported files.'));

        yield 'writer.signed_url_expires_in' => new Field\Text(
            name: 'writer.signed_url_expires_in',
            label: trans('Signed URL Expiration (minutes)'),
        )
            ->group(trans('Writer'))
            ->type('number')
            ->defaultValue('10')
            ->validate('numeric|minNum:1|maxNum:1440')
            ->infoText(trans('Only used when file output mode is "URL" and storage is private.'));
    }
    
    /**
     * Adds file export specific modifiers.
     *
     * @param ModifiersInterface $modifiers
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ModifiersInterface
     */
    protected function addFileExportModifiers(
        ModifiersInterface $modifiers,
        ContainerInterface $container,
        JobEntityInterface $jobEntity
    ): ModifiersInterface {
        $outputMode = $jobEntity->get('writer.file_output_mode', 'raw');
        $expires = (int)($jobEntity->get('writer.signed_url_expires_in', '10'));

        $modifiers->add(new FileExportModifier(
            outputMode: $outputMode,
            signedUrlsExpiresInMinutes: $expires,
            container: $container,
        ));

        return $modifiers;
    }
}