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
use Tobento\App\ImportExport\Hook\NotifyCurrentUser;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\Seeding\User\UserFactory;
use Tobento\Service\Notifier\ChannelMessagesInterface;
use Tobento\Service\Notifier\Notification;
use Tobento\Service\Notifier\Recipient;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Result;
use Tobento\Service\ReadWrite\Writer\NullWriter;

class NotifyCurrentUserTest extends \Tobento\App\Testing\TestCase
{
    use \Tobento\App\Testing\Database\RefreshDatabases;
    
    public function createApp(): AppInterface
    {
        $app = $this->createTmpApp(rootDir: __DIR__.'/../../..');
        $app->boot(\Tobento\App\ImportExport\Boot\ImportExport::class);
        $app->boot(\Tobento\App\ImportExport\Boot\HttpErrorHandler::class);
        $app->boot(\Tobento\App\Seeding\Boot\Seeding::class);
        return $app;
    }

    public function testNameMethod()
    {
        $app = $this->bootingApp();
        
        $this->assertSame('Notify', new NotifyCurrentUser(name: 'Notify', channels: ['mail'])->name());
    }
    
    public function testGroupMethod()
    {
        $app = $this->bootingApp();

        $this->assertSame('Notify', new NotifyCurrentUser(name: 'Notify', channels: ['mail'])->group());
        $this->assertSame('bar', new NotifyCurrentUser(name: 'Notify', channels: ['mail'], group: 'bar')->group());
    }
    
    public function testDefaultSelectedMethod()
    {
        $app = $this->bootingApp();
        
        $this->assertFalse(new NotifyCurrentUser(name: 'Notify', channels: ['mail'])->defaultSelected());
        $this->assertFalse(new NotifyCurrentUser(name: 'Notify', channels: ['mail'], defaultSelected: false)->defaultSelected());
        $this->assertTrue(new NotifyCurrentUser(name: 'Notify', channels: ['mail'], defaultSelected: true)->defaultSelected());
    }
    
    public function testProcessStartedNotifiesRecipient()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);
        
        $hook = new NotifyCurrentUser(name: 'Notify', channels: ['mail'])->createHookHandler($job, $app->container());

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
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);
        
        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);

        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);

        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);

        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);

        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);

        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
        
        UserFactory::new(['email' => 'dev@example.com'])->createOne();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
            'user_id' => 1,
        ]);

        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
    
    public function testSkipsNotifyingWithoutUser()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);
        
        $hook = new NotifyCurrentUser(
            name: 'Notify',
            channels: ['mail'],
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
}