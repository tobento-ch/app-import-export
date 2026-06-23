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
 
namespace Tobento\App\ImportExport\Hook;

use Psr\Container\ContainerInterface;
use Throwable;
use Tobento\App\ImportExport\HookHandlerInterface;
use Tobento\App\ImportExport\HookInterface;
use Tobento\App\ImportExport\Repo\JobEntityInterface;
use Tobento\App\User\UserRepositoryInterface;
use Tobento\Service\Notifier\Message;
use Tobento\Service\Notifier\Notification;
use Tobento\Service\Notifier\NotifierInterface;
use Tobento\Service\Notifier\Parameter\Queue;
use Tobento\Service\Notifier\UserRecipient;
use Tobento\Service\ReadWrite\ResultInterface;
use function Tobento\App\Translation\trans;

final class NotifyCurrentUser implements HookInterface
{
    /**
     * Create a new instance.
     *
     * @param string $name The display name of the hook.
     * @param array<array-key, string> $channels E.g. ['mail', 'storage']
     * @param string $notificationSubject
     * @param null|string $queueName
     * @param array<int, string> $notifyOn Options: ['started', 'partialProcess', 'completed', 'failed']
     * @param string $group The group of the hook.
     * @param bool $defaultSelected Whether the hook should be selected by default in the UI.
     */
    public function __construct(
        private string $name,
        private array $channels,
        private string $notificationSubject = 'Job :name :event',
        private null|string $queueName = null,
        private array $notifyOn = ['started', 'completed', 'failed'],
        private string $group = 'Notify',
        private bool $defaultSelected = false,
    ) {}
    
    /**
     * Returns the hook name.
     *
     * @return string
     */
    public function name(): string
    {
        return trans($this->name);
    }
    
    /**
     * Returns the hook group.
     *
     * @return string
     */
    public function group(): string
    {
        return trans($this->group);
    }
    
    /**
     * Whether the hook should be selected by default in the UI.
     *
     * @return bool
     */
    public function defaultSelected(): bool
    {
        return $this->defaultSelected;
    }
    
    /**
     * Create hook handler.
     *
     * @param JobEntityInterface $jobEntity
     * @param ContainerInterface $container
     * @return HookHandlerInterface
     */
    public function createHookHandler(JobEntityInterface $jobEntity, ContainerInterface $container): HookHandlerInterface
    {
        $userRepository = $container->get(UserRepositoryInterface::class);
        $notifier = $container->get(NotifierInterface::class);
        
        return new class(
            $userRepository,
            $notifier,
            $jobEntity,
            $this->channels,
            $this->notifyOn,
            $this->notificationSubject,
            $this->queueName,
        ) extends AbstractHookHandler {
            public function __construct(
                private UserRepositoryInterface $userRepository,
                private NotifierInterface $notifier,
                private JobEntityInterface $jobEntity,
                private array $channels,
                private array $notifyOn,
                private string $notificationSubject,
                private null|string $queueName,
            ) {}
            
            public function processStarted(ResultInterface $result): void
            {
                if (!in_array('started', $this->notifyOn)) {
                    return;
                }

                if (is_null($recipient = $this->createRecipient())) {
                    return;
                }
                
                $notification = $this->createNotification(event: 'started', result: $result);
                
                $this->notifier->send($notification, $recipient);
            }

            public function partialProcess(ResultInterface $result): void
            {
                if (!in_array('partialProcess', $this->notifyOn)) {
                    return;
                }

                if (is_null($recipient = $this->createRecipient())) {
                    return;
                }
                
                $notification = $this->createNotification(event: 'partialProcess', result: $result);
                
                $this->notifier->send($notification, $recipient);
            }

            public function processCompleted(ResultInterface $result): void
            {
                if (!in_array('completed', $this->notifyOn)) {
                    return;
                }

                if (is_null($recipient = $this->createRecipient())) {
                    return;
                }
                
                $notification = $this->createNotification(event: 'completed', result: $result);
                
                $this->notifier->send($notification, $recipient);
            }

            public function processFailed(ResultInterface $result, Throwable $exception): void
            {
                if (!in_array('failed', $this->notifyOn)) {
                    return;
                }

                if (is_null($recipient = $this->createRecipient())) {
                    return;
                }
                
                $notification = $this->createNotification(event: 'failed', result: $result);
                
                $this->notifier->send($notification, $recipient);
            }

            private function createRecipient(): null|UserRecipient
            {
                if (is_null($userId = $this->jobEntity->userId())) {
                    return null;
                }
                
                $user = $this->userRepository->findById($userId);
                
                if (is_null($user)) {
                    return null;
                }
                
                return new UserRecipient(user: $user);
            }
            
            private function createNotification(string $event, ResultInterface $result): Notification
            {
                $subject = trim(strtr($this->notificationSubject, [
                    ':event' => $event,
                    ':id' => $this->jobEntity->id(),
                    ':name' => $this->jobEntity->name(),
                    ':status' => $this->jobEntity->status(),
                ]));
                
                $content = sprintf(
                    "Job Name: %s\n\nJob ID: %s\n\nJob Event: %s\n\nJob Status: %s",
                    $this->jobEntity->name(),
                    $this->jobEntity->id(),
                    $event,
                    $this->jobEntity->status(),
                );
                
                $browserStatus = match ($event) {
                    'started' => 'info',
                    'partialProcess' => 'info',
                    'completed' => 'success',
                    'failed' => 'error',
                    default => 'info',
                };
                
                // Create a Notification to be sent using multiple channels
                $notification = new Notification(
                    subject: $subject,
                    content: $content,
                    channels: $this->channels,
                )
                    ->addMessage('browser', new Message\Browser([
                        'title' => $subject,
                        'message' => $content,
                        'status' => $browserStatus,
                        'autotimeout' => 10000,
                    ]));
                
                if ($this->queueName) {
                    $notification->parameter(new Queue(name: $this->queueName));
                }
                
                return $notification;
            }
        };
    }
}