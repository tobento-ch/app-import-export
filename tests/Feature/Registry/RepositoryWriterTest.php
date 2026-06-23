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

namespace Tobento\App\ImportExport\Test\Feature\Registry;

use Tobento\App\AppInterface;
use Tobento\App\ImportExport\Registry\RepositoryWriter;
use Tobento\App\ImportExport\Exception\WriterCreateException;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\Repository\WriteRepositoryInterface;
use Tobento\Service\Repository\NullRepository;
use Tobento\Service\ReadWrite\Writer\RepositoryWriter as RWRepositoryWriter;
use Tobento\Service\ReadWrite\Modifier;
use Tobento\App\Testing\TestCase;

class RepositoryWriterTest extends TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        return $app;
    }

    public function testNameReturnsRepositoryIfNameIsNull()
    {
        $app = $this->bootingApp();

        $writer = new RepositoryWriter(
            repository: NullRepository::class,
            idName: 'id',
            withFields: ['name']
        );

        $this->assertSame(NullRepository::class, $writer->name());
    }

    public function testCreateWriterThrowsIfRepositoryIsInvalid()
    {
        $app = $this->bootingApp();

        $app->container()->set('invalid.repo', new \stdClass());

        $writer = new RepositoryWriter(
            repository: 'invalid.repo',
            idName: 'id',
            withFields: ['name']
        );

        $this->expectException(WriterCreateException::class);

        $writer->createWriter($app->container(), new JobEntity());
    }

    public function testCreateWriterReturnsRepositoryWriter()
    {
        $app = $this->bootingApp();

        $app->container()->set(NullRepository::class, new NullRepository());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'repo.reader',
            'writer_id' => 'repo.writer',
        ]);

        $writer = new RepositoryWriter(
            repository: NullRepository::class,
            idName: 'id',
            withFields: ['name']
        );

        $rwWriter = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(RWRepositoryWriter::class, $rwWriter);
    }

    public function testDryRunReplacesRepositoryWithNullRepository()
    {
        $app = $this->bootingApp();

        $app->container()->set(NullRepository::class, new NullRepository());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'repo.reader',
            'writer_id' => 'repo.writer',
            'writer' => [
                'dry_run' => '1',
            ],
        ]);

        $writer = new RepositoryWriter(
            repository: NullRepository::class,
            idName: 'id',
            withFields: ['name']
        );

        $rwWriter = $writer->createWriter($app->container(), $job);

        $this->assertInstanceOf(RWRepositoryWriter::class, $rwWriter);
        $this->assertInstanceOf(NullRepository::class, $rwWriter->repository());
    }

    public function testCreateModifiersReturnsColumnMapModifiers()
    {
        $app = $this->bootingApp();

        $writer = new RepositoryWriter(
            repository: NullRepository::class,
            idName: 'id',
            withFields: ['name']
        );

        $job = new JobEntity([
            'mapping' => [
                'writers' => ['name'],
                'readers' => ['name' => 'name'],
            ],
        ]);

        $modifiers = $writer->createModifiers($app->container(), $job);

        $this->assertInstanceOf(Modifier\Modifiers::class, $modifiers);

        $all = $modifiers->all();
        $this->assertNotEmpty($all);
        $this->assertInstanceOf(Modifier\ColumnMap::class, $all[0]);
    }
}