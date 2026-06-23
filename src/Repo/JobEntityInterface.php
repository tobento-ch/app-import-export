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

interface JobEntityInterface
{
    /**
     * Returns the id.
     *
     * @return int
     */
    public function id(): int;
    
    /**
     * Returns the status.
     *
     * @return string
     */
    public function status(): string;
    
    /**
     * Returns the name.
     *
     * @return string
     */
    public function name(): string;

    /**
     * Returns the reader id.
     *
     * @return string
     */
    public function readerId(): string;
    
    /**
     * Returns the writer id.
     *
     * @return string
     */
    public function writerId(): string;
    
    /**
     * Returns the user id.
     *
     * @return null|int|string
     */
    public function userId(): null|int|string;
    
    /**
     * Returns the rows.
     *
     * @return array<string, mixed>
     */
    public function rows(): array;
    
    /**
     * Returns the column map.
     *
     * @return array<string, string>
     */
    public function columnMap(): array;
    
    /**
     * Returns the column modes.
     *
     * @return array<string, string>
     */
    public function columnModes(): array;
    
    /**
     * Returns the hooks.
     *
     * @return array<int, string>
     */
    public function hooks(): array;

    /**
     * Returns whether an attribute exists or not.
     *
     * @param string $name
     * @return bool
     */
    public function has(string $name): bool;
    
    /**
     * Returns an attribute value by name.
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public function get(string $name, mixed $default = null): mixed;
    
    /**
     * Object to array.
     *
     * @return array
     */
    public function toArray(): array;
}