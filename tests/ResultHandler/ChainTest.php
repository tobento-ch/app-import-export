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

namespace Tobento\App\ImportExport\Test\ResultHandler;

use PHPUnit\Framework\TestCase;
use Tobento\App\ImportExport\ResultHandler\Chain;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\ResultHandlerInterface;
use Tobento\Service\ReadWrite\Row\Row;
use Tobento\Service\ReadWrite\Row\SkipRow;
use Tobento\Service\ReadWrite\RowInterface;
use Tobento\Service\ReadWrite\Row\SkippableInterface;
use Tobento\Service\ReadWrite\Result;
use Tobento\Service\ReadWrite\ResultInterface;
use Tobento\Service\ReadWrite\Writer\NullWriter;
use Throwable;

class ChainTest extends TestCase
{
    public function testHandleRowSuccessIsForwardedToAllHandlers(): void
    {
        $spy1 = new SpyHandler();
        $spy2 = new SpyHandler();

        $chain = new Chain($spy1, $spy2);

        $row = new Row(key: '1', attributes: []);

        $chain->handleRowSuccess($row);

        $this->assertSame(['success'], $spy1->calls);
        $this->assertSame(['success'], $spy2->calls);
    }

    public function testHandleRowSkipIsForwardedToAllHandlers(): void
    {
        $spy1 = new SpyHandler();
        $spy2 = new SpyHandler();

        $chain = new Chain($spy1, $spy2);

        $row = new SkipRow(key: '1', attributes: [], reason: 'reason');

        $chain->handleRowSkip($row);

        $this->assertSame(['skip'], $spy1->calls);
        $this->assertSame(['skip'], $spy2->calls);
    }

    public function testHandleRowFailureIsForwardedToAllHandlers(): void
    {
        $spy1 = new SpyHandler();
        $spy2 = new SpyHandler();

        $chain = new Chain($spy1, $spy2);

        $row = new Row(key: '1', attributes: []);
        $exception = new \RuntimeException('fail');

        $chain->handleRowFailure($row, $exception);

        $this->assertSame(['failure'], $spy1->calls);
        $this->assertSame(['failure'], $spy2->calls);
    }

    public function testHandleResultIsForwardedToAllHandlers(): void
    {
        $spy1 = new SpyHandler();
        $spy2 = new SpyHandler();

        $chain = new Chain($spy1, $spy2);

        $chain->handleResult(new Result(
            successfulRows: 0,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new \DateTimeImmutable(),
        ));

        $this->assertSame(['result'], $spy1->calls);
        $this->assertSame(['result'], $spy2->calls);
    }
}

/**
 * Spy handler that records which methods were called.
 */
class SpyHandler implements ResultHandlerInterface
{
    public array $calls = [];

    public function handleRowSuccess(RowInterface $row): void
    {
        $this->calls[] = 'success';
    }

    public function handleRowSkip(SkippableInterface $row): void
    {
        $this->calls[] = 'skip';
    }

    public function handleRowFailure(RowInterface $row, Throwable $exception): void
    {
        $this->calls[] = 'failure';
    }

    public function handleResult(ResultInterface $result): void
    {
        $this->calls[] = 'result';
    }
}