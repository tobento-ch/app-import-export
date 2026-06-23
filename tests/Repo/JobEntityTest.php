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

namespace Tobento\App\ImportExport\Test\Repo;

use PHPUnit\Framework\TestCase;
use Tobento\App\ImportExport\Repo\JobEntity;

class JobEntityTest extends TestCase
{
    public function testId(): void
    {
        $entity = new JobEntity(['id' => 5]);

        $this->assertSame(5, $entity->id());
    }

    public function testIdCastsToInt(): void
    {
        $entity = new JobEntity(['id' => '12']);

        $this->assertSame(12, $entity->id());
    }

    public function testStatus(): void
    {
        $entity = new JobEntity(['status' => 'running']);

        $this->assertSame('running', $entity->status());
    }

    public function testStatusDefaultsToEmptyString(): void
    {
        $entity = new JobEntity([]);

        $this->assertSame('', $entity->status());
    }

    public function testName(): void
    {
        $entity = new JobEntity(['name' => 'Import Users']);

        $this->assertSame('Import Users', $entity->name());
    }

    public function testNameDefaultsToEmptyString(): void
    {
        $entity = new JobEntity([]);

        $this->assertSame('', $entity->name());
    }

    public function testReaderId(): void
    {
        $entity = new JobEntity(['reader_id' => 'json.reader']);

        $this->assertSame('json.reader', $entity->readerId());
    }

    public function testReaderIdDefaultsToEmptyString(): void
    {
        $entity = new JobEntity([]);

        $this->assertSame('', $entity->readerId());
    }

    public function testWriterId(): void
    {
        $entity = new JobEntity(['writer_id' => 'json.writer']);

        $this->assertSame('json.writer', $entity->writerId());
    }

    public function testWriterIdDefaultsToEmptyString(): void
    {
        $entity = new JobEntity([]);

        $this->assertSame('', $entity->writerId());
    }
    
    public function testUserId(): void
    {
        $this->assertSame('55', new JobEntity(['user_id' => '55'])->userId());
        $this->assertSame(null, new JobEntity([])->userId());
    }

    public function testRows(): void
    {
        $rows = [
            ['id' => 1, 'name' => 'A'],
            ['id' => 2, 'name' => 'B'],
        ];

        $entity = new JobEntity(['rows' => $rows]);

        $this->assertSame($rows, $entity->rows());
    }

    public function testRowsDefaultsToEmptyArray(): void
    {
        $entity = new JobEntity([]);

        $this->assertSame([], $entity->rows());
    }

    public function testColumnMap(): void
    {
        $map = [
            'to' => 'from',
            'full_name'  => 'name',
        ];

        $entity = new JobEntity(['mapping.readers' => $map]);

        $this->assertSame(array_flip($map), $entity->columnMap());
    }

    public function testColumnMapDefaultsToEmptyArray(): void
    {
        $entity = new JobEntity([]);

        $this->assertSame([], $entity->columnMap());
    }

    public function testHooks(): void
    {
        $entity = new JobEntity([
            'options.hooks' => [
                ['save.result.successful'],
                ['save.result.failed'],
            ],
        ]);

        $this->assertSame(
            ['save.result.successful', 'save.result.failed'],
            $entity->hooks()
        );
    }

    public function testHooksDefaultsToEmptyArray(): void
    {
        $entity = new JobEntity([]);

        $this->assertSame([], $entity->hooks());
    }

    public function testHas(): void
    {
        $entity = new JobEntity(['foo' => 'bar']);

        $this->assertTrue($entity->has('foo'));
        $this->assertFalse($entity->has('missing'));
    }

    public function testGet(): void
    {
        $entity = new JobEntity(['foo' => 'bar']);

        $this->assertSame('bar', $entity->get('foo'));
        $this->assertSame('default', $entity->get('missing', 'default'));
    }

    public function testToArray(): void
    {
        $data = [
            'id' => 10,
            'name' => 'Test Job',
            'reader_id' => 'json.reader',
        ];

        $entity = new JobEntity($data);

        $this->assertSame($data, $entity->toArray());
    }
}