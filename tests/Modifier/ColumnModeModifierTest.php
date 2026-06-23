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
use Tobento\App\ImportExport\Modifier\ColumnModeModifier;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\Writer\NullWriter;

class ColumnModeModifierTest extends TestCase
{
    private function reader(): IterableReader
    {
        return new IterableReader([]);
    }

    private function writer(): NullWriter
    {
        return new NullWriter();
    }

    public function testJsonModeEncodesArray(): void
    {
        $modifier = new ColumnModeModifier([
            'attributes' => 'json',
        ]);

        $row = new Row(1, [
            'attributes' => ['color' => 'red', 'size' => 'L'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['attributes' => '{"color":"red","size":"L"}'],
            $modified->all()
        );
    }

    public function testJsonModeLeavesScalarAsJson(): void
    {
        $modifier = new ColumnModeModifier([
            'value' => 'json',
        ]);

        $row = new Row(1, ['value' => 123]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(['value' => '123'], $modified->all());
    }

    public function testCommaSeparatedModeFlattensArray(): void
    {
        $modifier = new ColumnModeModifier([
            'colors' => 'comma-separated',
        ]);

        $row = new Row(1, [
            'colors' => ['red', 'green', 'blue'],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['colors' => 'red, green, blue'],
            $modified->all()
        );
    }

    public function testCommaSeparatedModeJsonEncodesNonScalar(): void
    {
        $modifier = new ColumnModeModifier([
            'items' => 'comma-separated',
        ]);

        $row = new Row(1, [
            'items' => ['foo', ['bar' => 'baz']],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            ['items' => 'foo, {"bar":"baz"}'],
            $modified->all()
        );
    }

    public function testCommaSeparatedModeSkipsNonArray(): void
    {
        $modifier = new ColumnModeModifier([
            'items' => 'comma-separated',
        ]);

        $row = new Row(1, ['items' => 'not-an-array']);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(['items' => 'not-an-array'], $modified->all());
    }

    public function testSplitDotModeFlattensNestedArray(): void
    {
        $modifier = new ColumnModeModifier([
            'image' => 'split-dot',
        ]);

        $row = new Row(1, [
            'image' => [
                'src' => [
                    'en' => 'image-en.jpg',
                    'de' => 'image-de.jpg',
                ],
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            [
                'image.src.en' => 'image-en.jpg',
                'image.src.de' => 'image-de.jpg',
            ],
            $modified->all()
        );
    }

    public function testSplitDotModeSkipsNonArray(): void
    {
        $modifier = new ColumnModeModifier([
            'image' => 'split-dot',
        ]);

        $row = new Row(1, ['image' => 'foo']);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(['image' => 'foo'], $modified->all());
    }

    public function testSplitUnderlinedModeFlattensNestedArray(): void
    {
        $modifier = new ColumnModeModifier([
            'image.src' => 'split-underlined',
        ]);

        $row = new Row(1, [
            'image.src' => [
                'en' => 'image-en.jpg',
                'de' => 'image-de.jpg',
            ],
        ]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(
            [
                'image_src_en' => 'image-en.jpg',
                'image_src_de' => 'image-de.jpg',
            ],
            $modified->all()
        );
    }

    public function testSplitUnderlinedModeSkipsNonArray(): void
    {
        $modifier = new ColumnModeModifier([
            'image' => 'split-underlined',
        ]);

        $row = new Row(1, ['image' => 'foo']);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(['image' => 'foo'], $modified->all());
    }

    public function testNullValuesAreSkipped(): void
    {
        $modifier = new ColumnModeModifier([
            'items' => 'json',
        ]);

        $row = new Row(1, ['items' => null]);

        $modified = $modifier->modify($row, $this->reader(), $this->writer());

        $this->assertSame(['items' => null], $modified->all());
    }
}