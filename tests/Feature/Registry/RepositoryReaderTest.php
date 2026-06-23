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
use Tobento\App\ImportExport\Registry\RepositoryReader;
use Tobento\App\ImportExport\Exception\ReaderCreateException;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\ImportExport\Repo\JobEntity;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\Service\ReadWrite\Reader\RepositoryReader as RWRepositoryReader;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\Repository\NullRepository;
use Tobento\Service\Repository\ReadRepositoryInterface;
use Tobento\App\Testing\TestCase;
use InvalidArgumentException;

class RepositoryReaderTest extends TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;

    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        return $app;
    }

    public function testConstructorThrowsForInvalidCallable()
    {
        $this->expectException(InvalidArgumentException::class);
        
        $app = $this->bootingApp();
        
        new RepositoryReader(
            repository: NullRepository::class,
            objectToArray: 'not-callable'
        );
    }

    public function testNameReturnsRepositoryIfNameIsNull()
    {
        $app = $this->bootingApp();
        
        $reader = new RepositoryReader(repository: NullRepository::class);
        
        $this->assertSame(NullRepository::class, $reader->name());
    }

    public function testCreateReaderThrowsIfRepositoryIsInvalid()
    {
        $app = $this->bootingApp();

        $app->container()->set('invalid.repo', new \stdClass());

        $reader = new RepositoryReader(repository: 'invalid.repo');

        $this->expectException(ReaderCreateException::class);

        $reader->createReader($app->container(), new JobEntity());
    }

    public function testCreateReaderReturnsRepositoryReader()
    {
        $app = $this->bootingApp();

        $app->container()->set(NullRepository::class, new NullRepository());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'repo.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $reader = new RepositoryReader(repository: NullRepository::class);

        $rwReader = $reader->createReader($app->container(), $job);

        $this->assertInstanceOf(RWRepositoryReader::class, $rwReader);
    }

    public function testDefaultWhereOrderByPreviewRows()
    {
        $app = $this->bootingApp();

        $app->container()->set(NullRepository::class, new NullRepository());

        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'reader_id' => 'repo.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $reader = new RepositoryReader(
            repository: NullRepository::class,
            defaultWhere: ['active' => true],
            defaultOrderBy: ['name' => 'asc'],
            previewRows: 5
        );

        $rwReader = $reader->createReader($app->container(), $job);

        $this->assertSame(['active' => true], $rwReader->where());
        $this->assertSame(['name' => 'asc'], $rwReader->orderBy());
        $this->assertSame(5, $rwReader->previewRows());
    }

    public function testCreateModifiersReturnsModifiers()
    {
        $app = $this->bootingApp();

        $reader = new RepositoryReader(repository: NullRepository::class);

        $modifiers = $reader->createModifiers($app->container(), new JobEntity());

        $this->assertInstanceOf(Modifiers::class, $modifiers);
    }
}