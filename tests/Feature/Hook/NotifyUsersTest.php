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
use Tobento\App\ImportExport\Hook\NotifyUsers;
use Tobento\App\ImportExport\Repo\JobRepositoryInterface;
use Tobento\App\Seeding\User\UserFactory;
use Tobento\Service\Notifier\ChannelMessagesInterface;
use Tobento\Service\Notifier\Notification;
use Tobento\Service\Notifier\Recipient;
use Tobento\Service\ReadWrite\Modifier\Modifiers;
use Tobento\Service\ReadWrite\Reader\IterableReader;
use Tobento\Service\ReadWrite\Result;
use Tobento\Service\ReadWrite\Writer\NullWriter;

class NotifyUsersTest extends \Tobento\App\Testing\TestCase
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
        
        $hook = new NotifyUsers(name: 'Notify', roles: ['admin']);
        $this->assertSame('Notify', $hook->name());
    }
    
    public function testGroupMethod()
    {
        $app = $this->bootingApp();
        
        $this->assertSame('Notify', new NotifyUsers(name: 'Notify', roles: ['admin'])->group());
        $this->assertSame('bar', new NotifyUsers(name: 'Notify', roles: ['admin'], group: 'bar')->group());
    }
    
    public function testDefaultSelectedMethod()
    {
        $app = $this->bootingApp();
        
        $this->assertFalse(new NotifyUsers(name: 'Notify Users', roles: ['admin'])->defaultSelected());
        $this->assertFalse(new NotifyUsers(name: 'Notify Users', roles: ['admin'], defaultSelected: false)->defaultSelected());
        $this->assertTrue(new NotifyUsers(name: 'Notify Users', roles: ['admin'], defaultSelected: true)->defaultSelected());
    }
    
    public function testProcessStartedNotifiesRecipient()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);
        
        $hook = new NotifyUsers(name: 'Notify', roles: ['administrator'])->createHookHandler($job, $app->container());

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

        $notifier->assertSentTimes(Notification::class, 2);
    }
    
    public function testProcessStartedSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
        $repo = $app->get(JobRepositoryInterface::class);
        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);
        
        $hook = new NotifyUsers(
            name: 'Notify',
            roles: ['administrator'],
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
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new NotifyUsers(
            name: 'Notify',
            roles: ['administrator'],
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

        $notifier->assertSentTimes(Notification::class, 2);
    }
    
    public function testPartialProcessSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new NotifyUsers(
            name: 'Notify',
            roles: ['administrator'],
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
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new NotifyUsers(
            name: 'Notify',
            roles: ['administrator'],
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

        $notifier->assertSentTimes(Notification::class, 2);
    }
    
    public function testProcessCompletedSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new NotifyUsers(
            name: 'Notify',
            roles: ['administrator'],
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
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
        $repo = $app->get(JobRepositoryInterface::class);

        $job = $repo->create([
            'status' => 'queued',
            'reader_id' => 'json.file.reader',
            'writer_id' => 'json.file.storage.writer',
        ]);

        $hook = new NotifyUsers(
            name: 'Notify',
            roles: ['administrator'],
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

        $notifier->assertSentTimes(Notification::class, 2);
    }
    
    public function AtestProcessFailedSkipsNotifyingIfDisabled()
    {
        $notifier = $this->fakeNotifier();
        $app = $this->bootingApp();
        
        UserFactory::new(['role_key' => 'administrator'])->times(2)->create();
        UserFactory::new(['role_key' => 'editor'])->times(1)->create();
        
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