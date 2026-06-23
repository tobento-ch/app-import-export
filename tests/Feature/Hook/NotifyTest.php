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

namespace Tobento\App\ImportExport\Test\Feature\Hook;

use DateTimeImmutable;
use Tobento\App\AppInterface;
use Tobento\App\ImportExport\Hook\Notify;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\Service\Notifier\ChannelMessagesInterface;
use Tobento\Service\Notifier\Notification;
use Tobento\Service\Notifier\Recipient;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Result;
use Tobento\Service\ReadWrite\Writer\NullWriter;

class NotifyTest extends \Tobento\App\Testing\TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;
    
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);
        return $app;
    }

    public function testNameMethod()
    {
        $app = $this->bootingApp();
        
        $recipient = new Recipient(email: 'dev@example.com');
        
        $this->assertSame('Notify', new Notify(name: 'Notify', recipient: $recipient)->name());
    }
    
    public function testGroupMethod()
    {
        $app = $this->bootingApp();
        
        $recipient = new Recipient(email: 'dev@example.com');
        
        $this->assertSame('Notify', new Notify(name: 'Notify', recipient: $recipient)->group());
        $this->assertSame('bar', new Notify(name: 'Notify', recipient: $recipient, group: 'bar')->group());
    }
    
    public function testDefaultSelectedMethod()
    {
        $app = $this->bootingApp();
        
        $recipient = new Recipient(email: 'dev@example.com');
        
        $this->assertFalse(new Notify(name: 'Notify', recipient: $recipient)->defaultSelected());
        $this->assertFalse(new Notify(name: 'Notify', recipient: $recipient, defaultSelected: false)->defaultSelected());
        $this->assertTrue(new Notify(name: 'Notify', recipient: $recipient, defaultSelected: true)->defaultSelected());
    }
    
    public function testProcessStartedNotifiesRecipient()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);
        
        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);
        $hook = new Notify(name: 'Notify', recipient: $recipient)->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 0,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([['id' => 1], ['id' => 2]]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processStarted($result);

        $notifier
            ->assertSent(Notification::class, static function(ChannelMessagesInterface $messages): bool {
                // correct channel
                if ($messages->successful()->channelNames() !== ['mail']) {
                    return false;
                }
                // correct recipient
                return $messages
                    ->recipient()
                    ->getAddressForChannel('mail', $messages->notification())
                    ?->email() === 'dev@example.com';
            })
            ->assertSentTimes(Notification::class, 1);
    }
    
    public function testProcessStartedSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);
        
        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);
        $hook = new Notify(
            name: 'Notify',
            recipient: $recipient,
            notifyOn: ['completed', 'failed'],
        )->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 0,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([['id' => 1], ['id' => 2]]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processStarted($result);

        $notifier->assertNothingSent();
    }
    
    public function testPartialProcessNotifiesRecipient()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);

        $hook = new Notify(
            name: 'Notify',
            recipient: $recipient,
            notifyOn: ['partialProcess'],
        )->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 0,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->partialProcess($result);

        $notifier
            ->assertSent(Notification::class, static function(ChannelMessagesInterface $messages): bool {
                return $messages->successful()->channelNames() === ['mail']
                    && $messages->recipient()->getAddressForChannel('mail', $messages->notification())?->email() === 'dev@example.com';
            })
            ->assertSentTimes(Notification::class, 1);
    }
    
    public function testPartialProcessSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);

        $hook = new Notify(
            name: 'Notify',
            recipient: $recipient,
            notifyOn: ['started', 'completed'], // partialProcess NOT included
        )->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 0,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->partialProcess($result);

        $notifier->assertNothingSent();
    }
    
    public function testProcessCompletedNotifiesRecipient()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);

        $hook = new Notify(
            name: 'Notify',
            recipient: $recipient,
            notifyOn: ['completed'],
        )->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 2,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processCompleted($result);

        $notifier
            ->assertSent(Notification::class, static function(ChannelMessagesInterface $messages): bool {
                return $messages->successful()->channelNames() === ['mail']
                    && $messages->recipient()->getAddressForChannel('mail', $messages->notification())?->email() === 'dev@example.com';
            })
            ->assertSentTimes(Notification::class, 1);
    }
    
    public function testProcessCompletedSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);

        $hook = new Notify(
            name: 'Notify',
            recipient: $recipient,
            notifyOn: ['started', 'failed'], // completed NOT included
        )->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 2,
            failedRows: 0,
            skippedRows: 0,
            reader: new IterableReader([]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processCompleted($result);

        $notifier->assertNothingSent();
    }
    
    public function testProcessFailedNotifiesRecipient()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);

        $hook = new Notify(
            name: 'Notify',
            recipient: $recipient,
            notifyOn: ['failed'],
        )->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 0,
            failedRows: 1,
            skippedRows: 0,
            reader: new IterableReader([]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processFailed($result, new \RuntimeException('fail'));

        $notifier
            ->assertSent(Notification::class, static function(ChannelMessagesInterface $messages): bool {
                return $messages->successful()->channelNames() === ['mail']
                    && $messages->recipient()->getAddressForChannel('mail', $messages->notification())?->email() === 'dev@example.com';
            })
            ->assertSentTimes(Notification::class, 1);
    }
    
    public function testProcessFailedSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $recipient = new Recipient(email: 'dev@example.com', channels: ['mail']);

        $hook = new Notify(
            name: 'Notify',
            recipient: $recipient,
            notifyOn: ['started', 'completed'], // failed NOT included
        )->createHookHandler($job, $app->container());

        $result = new Result(
            successfulRows: 0,
            failedRows: 1,
            skippedRows: 0,
            reader: new IterableReader([]),
            writer: new NullWriter(),
            modifiers: new Modifiers(),
            startedAt: new DateTimeImmutable(),
        );

        $hook->processFailed($result, new \RuntimeException('fail'));

        $notifier->assertNothingSent();
    }
}