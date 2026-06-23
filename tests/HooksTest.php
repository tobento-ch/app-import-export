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

namespace Tobento\App\ImportExport\Test;

use PHPUnit\Framework\TestCase;
use Tobento\App\ImportExport\Hooks;
use Tobento\App\ImportExport\Hook;
use Tobento\App\ImportExport\HookInterface;
use Tobento\App\ImportExport\Exception\HookNotFoundException;

require 'function-trans.php';

class HooksTest extends TestCase
{
    private function createHooks(): Hooks
    {
        $hooks = new Hooks();

        $hooks->add('save.result.sussessful', new Hook\SaveJobResult(
            name: 'Save Successful Rows',
            mode: 'successful'
        ));

        $hooks->add('save.result.skipped', new Hook\SaveJobResult(
            name: 'Save Skipped Rows',
            mode: 'skipped'
        ));

        $hooks->add('save.result.failed', new Hook\SaveJobResult(
            name: 'Save Failed Rows',
            mode: 'failed'
        ));

        return $hooks;
    }

    public function testAddAndGetHook(): void
    {
        $hooks = $this->createHooks();

        $this->assertTrue($hooks->has('save.result.sussessful'));
        $hook = $hooks->get('save.result.sussessful');

        $this->assertInstanceOf(HookInterface::class, $hook);
        $this->assertSame('Save Successful Rows', $hook->name());
    }

    public function testGetThrowsIfHookNotFound(): void
    {
        $this->expectException(HookNotFoundException::class);

        $hooks = $this->createHooks();
        $hooks->get('missing.hook');
    }

    public function testGroupFiltersByGroup(): void
    {
        $hooks = $this->createHooks();

        // All SaveJobResult hooks use group "Row"
        $grouped = $hooks->group('Row');

        $this->assertFalse($grouped === $hooks);
        $this->assertCount(3, $grouped->all());
    }

    public function testGroupNames(): void
    {
        $hooks = $this->createHooks();

        $names = $hooks->groupNames();

        $this->assertSame(['Row'], $names);
    }

    public function testOnlyFiltersByIds(): void
    {
        $hooks = $this->createHooks();

        $only = $hooks->only(['save.result.failed']);

        $this->assertFalse($only === $hooks);
        $this->assertCount(1, $only->all());
        $this->assertArrayHasKey('save.result.failed', $only->all());
    }

    public function testNames(): void
    {
        $hooks = $this->createHooks();

        $names = $hooks->names();

        $this->assertSame([
            'save.result.sussessful' => 'Save Successful Rows',
            'save.result.skipped' => 'Save Skipped Rows',
            'save.result.failed' => 'Save Failed Rows',
        ], $names);
    }

    public function testAll(): void
    {
        $hooks = $this->createHooks();

        $all = $hooks->all();

        $this->assertCount(3, $all);
        $this->assertArrayHasKey('save.result.sussessful', $all);
        $this->assertArrayHasKey('save.result.skipped', $all);
        $this->assertArrayHasKey('save.result.failed', $all);
    }

    public function testIterator(): void
    {
        $hooks = $this->createHooks();

        $collected = [];

        foreach ($hooks as $id => $hook) {
            $collected[$id] = $hook->name();
        }

        $this->assertSame([
            'save.result.sussessful' => 'Save Successful Rows',
            'save.result.skipped' => 'Save Skipped Rows',
            'save.result.failed' => 'Save Failed Rows',
        ], $collected);
    }
}