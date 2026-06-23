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
 
namespace Tobento\App\ImportExport\Repo;

use Tobento\Service\Collection\Arr;
use Tobento\Service\Collection\Collection;

class JobEntity implements JobEntityInterface
{
    /**
     * @var Collection
     */
    protected Collection $attributes;
    
    /**
     * Create a new instance.
     *
     * @param array $attributes
     */
    public function __construct(
        array $attributes = [],
    ) {
        $this->attributes = new Collection($attributes);
    }

    /**
     * Returns the id.
     *
     * @return int
     */
    public function id(): int
    {
        return (int)$this->get('id');
    }
    
    /**
     * Returns the status.
     *
     * @return string
     */
    public function status(): string
    {
        return $this->get('status', '');
    }
    
    /**
     * Returns the name.
     *
     * @return string
     */
    public function name(): string
    {
        return $this->get('name', '');
    }

    /**
     * Returns the reader id.
     *
     * @return string
     */
    public function readerId(): string
    {
        return $this->get('reader_id', '');
    }
    
    /**
     * Returns the writer id.
     *
     * @return string
     */
    public function writerId(): string
    {
        return $this->get('writer_id', '');
    }
    
    /**
     * Returns the user id.
     *
     * @return null|int|string
     */
    public function userId(): null|int|string
    {
        return $this->get('user_id');
    }
    
    /**
     * Returns the rows.
     *
     * @return array<string, mixed>
     */
    public function rows(): array
    {
        return $this->get('rows', []);
    }

    /**
     * Returns the column map.
     *
     * @return array<string, string>
     */
    public function columnMap(): array
    {
        return array_flip($this->get('mapping.readers', []));
    }
    
    /**
     * Returns the column modes.
     *
     * @return array<string, string>
     */
    public function columnModes(): array
    {
        return $this->get('mapping.modes', []);
    }
    
    /**
     * Returns the hooks.
     *
     * @return array<int, string>
     */
    public function hooks(): array
    {
        return Arr::flatten($this->get('options.hooks', []));
    }

    /**
     * Returns whether an attribute exists or not.
     *
     * @param string $name
     * @return bool
     */
    public function has(string $name): bool
    {
        return $this->attributes->has($name);
    }
    
    /**
     * Returns an attribute value by name.
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public function get(string $name, mixed $default = null): mixed
    {
        return $this->attributes->get($name, $default);
    }
    
    /**
     * Object to array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return $this->attributes->toArray();
    }
}