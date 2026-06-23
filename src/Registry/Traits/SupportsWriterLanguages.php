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
use Tobento\App\ImportExport\Modifier\LanguageModifier;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\ModifiersInterface;
use Tobento\Service\Language\AreaLanguagesInterface;
use Tobento\Service\Language\LanguagesInterface;
use function Tobento\App\Translation\trans;

trait SupportsWriterLanguages
{
    /**
     * Returns the configured language fields.
     *
     * @param ActionInterface $action
     * @return Generator<FieldInterface>
     */
    protected function configureLanguageFields(ActionInterface $action): Generator
    {
        // Use explicit string keys to avoid generator key collisions.
        // Without keys, PHP assigns numeric keys (0,1,2...), and `yield from`
        // would overwrite earlier fields in configureFields() that use the same keys.
        
        yield 'writer.language_mode' => new Field\Select(
            name: 'writer.language_mode',
            label: trans('Language Mode'),
        )
            ->group(trans('Writer'))
            ->options([
                'raw' => trans('Raw (no changes)'),
                'single' => trans('Single language'),
                'all-in-one' => trans('All languages in one field'),
                'split' => trans('Split rows per language'),
            ]);

        yield 'writer.languages' => new Field\Checkboxes(
            name: 'writer.languages',
            label: trans('Languages'),
        )
            ->group(trans('Writer'))
            ->options(fn(ContainerInterface $container): array =>
                $this->resolveLanguages($container)->column('name', 'key')
            )
            ->selected(
                value: function (ActionInterface $action, FieldInterface $field, ContainerInterface $container): null|array {
                    $language = $this->resolveLanguages($container)->first();
                    
                    if ($language) {
                        return [$language->key()];
                    }
                    
                    return null;
                },
                action: 'create|edit',
            );
    }

    /**
     * Returns the resolved languages for the language field.
     *
     * @param ContainerInterface $container
     * @return LanguagesInterface
     */
    protected function resolveLanguages(ContainerInterface $container): LanguagesInterface
    {
        $areaLanguages = $container->get(AreaLanguagesInterface::class);
        
        if ($areaLanguages->has('resources')) {
            return $areaLanguages->get('resources');
        }
        
        return $container->get(LanguagesInterface::class);
    }
    
    /**
     * Adds language modifiers.
     *
     * @param ModifiersInterface $modifiers
     * @param ContainerInterface $container
     * @param JobEntityInterface $jobEntity
     * @return ModifiersInterface
     */
    protected function addLanguageModifiers(
        ModifiersInterface $modifiers,
        ContainerInterface $container,
        JobEntityInterface $jobEntity
    ): ModifiersInterface {
        $mode = $jobEntity->get('writer.language_mode', 'raw');
        $languages = $jobEntity->get('writer.languages', []);

        if ($mode !== 'raw') {
            $modifiers->add(new LanguageModifier(
                mode: $mode,
                selectedLanguages: $languages,
                languages: $this->resolveLanguages($container),
            ));
        }
        
        return $modifiers;
    }
}