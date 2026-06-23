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
 
namespace Tobento\App\ImportExport;

use Tobento\App\ImportExport\Exception\RegistryNotFoundException;
use Tobento\App\ImportExport\Registry\RegistryReaderInterface;
use Tobento\App\ImportExport\Registry\RegistryWriterInterface;
use Tobento\App\ImportExport\Registry\RegistryInterface;

interface RegistriesInterface
{
    /**
     * Add a registry.
     *
     * @param string $id A unique identifier.
     * @param string|RegistryInterface $registry
     * @return static $this
     */
    public function add(string $id, string|RegistryInterface $registry): static;
    
    /**
     * Indicates whether the given registry ID represents a dynamic registry.
     * Dynamic registries are not statically registered; they are resolved
     * at runtime based on their identifier and may be created on demand.
     *
     * Dynamic registries typically originate from controller‑based CRUD
     * readers or writers, or from other runtime‑generated sources such as
     * job‑result reprocessing.
     *
     * @param string $id Registry identifier
     * @return bool True if the registry is resolved dynamically at runtime
     */
    public function isDynamic(string $id): bool;
    
    /**
     * Returns true if regsitry exists, otherwise false.
     *
     * @param string $id
     * @return bool
     */
    public function has(string $id): bool;
    
    /**
     * Returns a registry by id.
     *
     * @param string $id
     * @return RegistryInterface
     * @throws RegistryNotFoundException
     */
    public function get(string $id): RegistryInterface;
    
    /**
     * Returns a reader registry by id.
     *
     * @param string $id
     * @return RegistryInterface&RegistryReaderInterface
     * @throws RegistryNotFoundException
     */
    public function getReader(string $id): RegistryInterface&RegistryReaderInterface;
    
    /**
     * Returns a writer registry by id.
     *
     * @param string $id
     * @return RegistryInterface&RegistryWriterInterface
     * @throws RegistryNotFoundException
     */
    public function getWriter(string $id): RegistryInterface&RegistryWriterInterface;
    
    /**
     * Returns the first found registry or null if none found.
     *
     * @return null|RegistryInterface
     */
    public function first(): null|RegistryInterface;
    
    /**
     * Returns the first found registry id or null if none found.
     *
     * @return null|string
     */
    public function firstId(): null|string;
    
    /**
     * Returns a new instance with the registries filtered.
     *
     * @param callable $callback
     * @return static
     */
    public function filter(callable $callback): static;
    
    /**
     * Returns a new instance with readers only.
     *
     * @return static
     */
    public function readers(): static;
    
    /**
     * Returns a new instance with writers only.
     *
     * @return static
     */
    public function writers(): static;
    
    /**
     * Returns all registry names indexed by id.
     *
     * @return array<string, string>
     */
    public function names(): array;
    
    /**
     * Returns all registries.
     *
     * @return array<string, RegistryInterface>
     */
    public function all(): array;
}