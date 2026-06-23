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
 
namespace Tobento\App\ImportExport\Modifier;

use Tobento\Service\ReadWrite\Exception\ModifyException;
use Tobento\Service\ReadWrite\ModifierInterface;
use Tobento\Service\ReadWrite\ReaderInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\ReadWrite\WriterInterface;
use Tobento\Service\Language\LanguagesInterface;

class LanguageModifier implements ModifierInterface
{
    protected array $validLocales;
    
    /**
     * Create a new instance.
     *
     * @param string $mode 'raw', 'single', 'all-in-one', 'split'
     * @param array<int, string> $selectedLanguages
     * @param LanguagesInterface $languages
     */
    public function __construct(
        protected string $mode,
        protected array $selectedLanguages,
        protected LanguagesInterface $languages,
    ) {
        $this->validLocales = $this->languages->column('key');

        $this->selectedLanguages = array_intersect($selectedLanguages, $this->validLocales);
    }
    
    /**
     * Returns the modified row.
     *
     * @param RowInterface $row
     * @param ReaderInterface $reader
     * @param WriterInterface $writer
     * @return RowInterface
     * @throws ModifyException
     */
    public function modify(RowInterface $row, ReaderInterface $reader, WriterInterface $writer): RowInterface
    {
        return match ($this->mode) {
            'single' => $this->applySingle($row),
            'all-in-one' => $this->applyAllInOne($row),
            'split' => $this->applySplit($row),
            default => $row,
        };
    }
    
    /**
     * Keeps only the first selected language for all multilingual fields
     * and removes all other language values.
     *
     * @param RowInterface $row The row containing multilingual attributes.
     * @return RowInterface The row reduced to a single language.
     */
    protected function applySingle(RowInterface $row): RowInterface
    {
        $selected = $this->selectedLanguages ?: $this->languages->column('key');
        $lang = reset($selected); // first selected language

        $attributes = $row->all();
        
        foreach ($attributes as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            foreach ($value as $subKey => $subValue) {
                if ($subKey === $lang) {
                    $attributes[$key] = $subValue;
                    break;
                }
                
                if (!is_array($subValue)) {
                    continue;
                }
                
                foreach ($subValue as $locale => $val) {
                    if ($locale === $lang) {
                        $attributes[$key][$subKey] = $val;
                        break;
                    }
                }
            }
        }

        return new Row($row->key(), $attributes);
    }
    
    /**
     * Merges all selected language values of multilingual fields
     * into a single combined field (e.g. JSON object).
     *
     * @param RowInterface $row The row containing multilingual attributes.
     * @return RowInterface The row with merged language values.
     */
    protected function applyAllInOne(RowInterface $row): RowInterface
    {
        $selected = $this->selectedLanguages ?: $this->languages->column('key');
        $attributes = $row->all();

        foreach ($attributes as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            // Case 1: direct language map
            if ($this->isLanguageMap($value, $selected)) {
                $merged = [];

                foreach ($selected as $lang) {
                    if (isset($value[$lang])) {
                        $merged[$lang] = $value[$lang];
                    }
                }

                // Replace with merged JSON
                $attributes[$key] = json_encode($merged, JSON_UNESCAPED_UNICODE);
                continue;
            }

            // Case 2: nested structure
            foreach ($value as $subKey => $subValue) {
                if (!is_array($subValue)) {
                    continue;
                }
                
                if ($this->isLanguageMap($subValue, $selected)) {
                    $merged = [];

                    foreach ($selected as $lang) {
                        if (isset($subValue[$lang])) {
                            $merged[$lang] = $subValue[$lang];
                        }
                    }

                    // Replace nested field with merged JSON
                    $attributes[$key][$subKey] = json_encode($merged, JSON_UNESCAPED_UNICODE);
                }
            }
        }

        return new Row($row->key(), $attributes);
    }

    /**
     * Splits multilingual fields into separate fields for each selected language.
     *
     * @param RowInterface $row The row containing multilingual attributes.
     * @return RowInterface The row with language-specific fields added.
     */
    protected function applySplit(RowInterface $row): RowInterface
    {
        // split selected languages into multiple fields
        $selected = $this->selectedLanguages ?: $this->languages->column('key');
        $attributes = $row->all();
        
        foreach ($attributes as $key => $value) {
            if (!is_array($value)) {
                continue;
            }

            // detect language map
            if ($this->isLanguageMap($value, $selected)) {
                foreach ($selected as $lang) {
                    if (isset($value[$lang])) {
                        $attributes[$key.'_'.$lang] = $value[$lang];
                    }
                }
                unset($attributes[$key]);
                continue;
            }

            // go one level deeper
            foreach ($value as $subKey => $subValue) {
                if (!is_array($subValue)) {
                    continue;
                }
                
                if ($this->isLanguageMap($subValue, $selected)) {
                    foreach ($selected as $lang) {
                        if (isset($subValue[$lang])) {
                            $attributes[$key][$subKey.'_'.$lang] = $subValue[$lang];
                        }
                    }
                    unset($attributes[$key][$subKey]);
                }
            }
        }

        return new Row($row->key(), $attributes);
    }

    /**
     * Determines whether the given locale is valid
     * by checking if all keys match the allowed language codes.
     *
     * @param mixed $locale
     * @param array $languageKeys The valid language codes to match against.
     * @return bool True if valid, otherwise false.
     */
    protected function isValidLocale(mixed $locale, $languageKeys): bool
    {
        if (!is_string($locale)) {
            return false;
        }
        
        if (!in_array($locale, $this->validLocales, true)) {
            return false;
        }
        
        if (!in_array($locale, $languageKeys, true)) {
            return false;
        }        
        
        return true;
    }
    
    /**
     * Determines whether the given array represents a language map
     *
     * @param array $value The array to inspect.
     * @param array $languageKeys The valid language codes to match against.
     * @return bool True if the array is a language map.
     */
    protected function isLanguageMap(array $value, $languageKeys): bool
    {
        if ($value === []) {
            return false;
        }
        
        foreach (array_keys($value) as $key) {
            if (in_array($key, $languageKeys, true)) {
                return true;
            }
        }

        return false;
    }
}