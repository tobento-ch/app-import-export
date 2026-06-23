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

namespace Tobento\App\ImportExport\Test\Modifier;

use PHPUnit\Framework\TestCase;
use Tobento\App\ImportExport\Modifier\DotNotationToArrayModifier;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\Writer\NullWriter;

class DotNotationToArrayModifierTest extends TestCase
{
    private function reader(): IterableReader
    {
        return new IterableReader([]);
    }

    private function writer(): NullWriter
    {
        return new NullWriter();
    }

    public function testConvertsFlatDotNotationToNestedArray(): void
    {
        $modifier = new DotNotationToArrayModifier();

        $row = new Row(1, [
            'meta.title.en' => 'Title',
            'meta.title.de' => 'Titel',
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            [
                'meta' => [
                    'title' => [
                        'en' => 'Title',
                        'de' => 'Titel',
                    ],
                ],
            ],
            $modified->all()
        );
    }

    public function testLeavesNonDotNotationValuesUntouched(): void
    {
        $modifier = new DotNotationToArrayModifier();

        $row = new Row(1, [
            'name' => 'John',
            'age' => 30,
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            [
                'name' => 'John',
                'age' => 30,
            ],
            $modified->all()
        );
    }

    public function testHandlesMixedDotAndNonDotNotation(): void
    {
        $modifier = new DotNotationToArrayModifier();

        $row = new Row(1, [
            'name' => 'John',
            'meta.info.version' => '1.0',
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            [
                'name' => 'John',
                'meta' => [
                    'info' => [
                        'version' => '1.0',
                    ],
                ],
            ],
            $modified->all()
        );
    }

    public function testEmptyRowReturnsEmptyArray(): void
    {
        $modifier = new DotNotationToArrayModifier();

        $row = new Row(1, []);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame([], $modified->all());
    }
}