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

use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use Tobento\App\ImportExport\Exception\RegistryNotFoundException;
use Tobento\App\ImportExport\Registry;
use Tobento\App\ImportExport\Registry\RegistryInterface;
use Tobento\App\ImportExport\Registry\RegistryReaderInterface;
use Tobento\App\ImportExport\Registry\RegistryWriterInterface;
use Tobento\Service\Autowire\Autowire;

final class Registries implements RegistriesInterface
{
    /**
     * @var array<string, RegistryInterface>
     */
    private array $registries = [];
    
    /**
     * @var Autowire
     */
    private Autowire $autowire;
    
    /**
     * Create a new Registries instance.
     *
     * @param ContainerInterface $container
     */
    public function __construct(
        ContainerInterface $container,
    ) {
        $this->autowire = new Autowire($container);
    }
    
    /**
     * Add a registry.
     *
     * @param string $id A unique identifier.
     * @param string|RegistryInterface $registry
     * @return static $this
     */
    public function add(string $id, string|RegistryInterface $registry): static
    {
        if (is_string($registry)) {
            $registry = $this->autowire->resolve($registry);
            
            if (! $registry instanceof RegistryInterface) {
                throw new InvalidArgumentException(
                    sprintf('Registry %s should be an instanceof %s', $registry::class, RegistryInterface::class)
                );
            }
        }
        
        $this->registries[$id] = $registry;
        return $this;
    }
    
    /**
     * Determines whether the given registry ID refers to a dynamic (runtime‑resolved)
     * registry rather than a statically registered one. Dynamic registries are created
     * on demand and identified by specific prefixes such as:
     *  - "crud_export_reader:"   Readers generated from CRUD controllers
     *  - "crud_import_writer:"   Writers generated from CRUD controllers
     *  - "reprocess.reader" Reader used for reprocessing job results
     *
     * Dynamic registries bypass default import/export mapping behavior.
     *
     * @param string $id Registry identifier
     * @return bool True if the registry is dynamically resolved
     */
    public function isDynamic(string $id): bool
    {
        return str_starts_with($id, 'crud_export_reader:')
            || str_starts_with($id, 'crud_import_writer:')
            || str_starts_with($id, 'reprocess.reader');
    }

    /**
     * Returns true if regsitry exists, otherwise false.
     *
     * @param string $id
     * @return bool
     */
    public function has(string $id): bool
    {
        if (array_key_exists($id, $this->registries)) {
            return true;
        }
        
        if ($this->isDynamic($id)) {
            return true;    
        }
        
        return false;
    }
    
    /**
     * Resolves and returns a registry instance for the given ID. Static registries
     * are returned directly from the internal registry list. Dynamic registries
     * (identified by prefixes such as "crud_export_reader:", "crud_import_writer:" or the
     * special "reprocess.reader") are created on demand and cached for reuse.
     *
     * @param string $id Registry identifier
     * @return RegistryInterface
     * @throws RegistryNotFoundException If the registry cannot be resolved
     */
    public function get(string $id): RegistryInterface
    {
        if (isset($this->registries[$id])) {
            return $this->registries[$id];
        }
        
        if (str_starts_with($id, 'crud_export_reader:')) {
            [, , $controllerClass] = explode(':', $id, 3);
            
            $registry = new Registry\CrudControllerExportReader($controllerClass);
            
            $this->add(id: $id, registry: $registry);
            
            return $registry;
        }
        
        if (str_starts_with($id, 'crud_import_writer:')) {
            [, , $controllerClass] = explode(':', $id, 3);
            
            $registry = new Registry\CrudControllerImportWriter($controllerClass);
            
            $this->add(id: $id, registry: $registry);
            
            return $registry;
        }
        
        if ($id === 'reprocess.reader') {
            $registry = $this->autowire->resolve(Registry\ReprocessJobResultsReader::class);

            $this->add(id: $id, registry: $registry);

            return $registry;
        }
        
        throw new RegistryNotFoundException(registry: $id);
    }
    
    /**
     * Returns a reader registry by id.
     *
     * @param string $id
     * @return RegistryInterface&RegistryReaderInterface
     * @throws RegistryNotFoundException
     */
    public function getReader(string $id): RegistryInterface&RegistryReaderInterface
    {
        $registry = $this->get($id);
        
        if ($registry instanceof RegistryReaderInterface) {
            return $registry;
        }
        
        throw new RegistryNotFoundException(registry: $id);
    }
    
    /**
     * Returns a writer registry by id.
     *
     * @param string $id
     * @return RegistryInterface&RegistryWriterInterface
     * @throws RegistryNotFoundException
     */
    public function getWriter(string $id): RegistryInterface&RegistryWriterInterface
    {
        $registry = $this->get($id);
        
        if ($registry instanceof RegistryWriterInterface) {
            return $registry;
        }
        
        throw new RegistryNotFoundException(registry: $id);
    }
    
    /**
     * Returns the first found registry or null if none found.
     *
     * @return null|RegistryInterface
     */
    public function first(): null|RegistryInterface
    {
        $key = array_key_first($this->registries);
        
        if (!is_null($key)) {
            return $this->registries[$key];
        }
        
        return null;
    }
    
    /**
     * Returns the first found registry id or null if none found.
     *
     * @return null|string
     */
    public function firstId(): null|string
    {
        return array_key_first($this->registries);
    }
    
    /**
     * Returns a new instance with the registries filtered.
     *
     * @param callable $callback
     * @return static
     */
    public function filter(callable $callback): static
    {
        $new = clone $this;
        $new->registries = array_filter($this->registries, $callback);
        return $new;
    }
    
    /**
     * Returns a new instance with readers only.
     *
     * @return static
     */
    public function readers(): static
    {
        return $this->filter(
            fn(RegistryInterface $r): bool => $r instanceof RegistryReaderInterface
        );
    }
    
    /**
     * Returns a new instance with writers only.
     *
     * @return static
     */
    public function writers(): static
    {
        return $this->filter(
            fn(RegistryInterface $r): bool => $r instanceof RegistryWriterInterface
        );
    }
    
    /**
     * Returns all registry names indexed by id.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        $names = [];
        
        foreach($this->all() as $id => $registry) {
            $names[$id] = $registry->name();
        }
        
        return $names;
    }
    
    /**
     * Returns all registries.
     *
     * @return array<string, RegistryInterface>
     */
    public function all(): array
    {
        return $this->registries;
    }
}