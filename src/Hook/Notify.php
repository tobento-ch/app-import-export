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
use Tobento\Service\Notifier\Message;
use Tobento\Service\Notifier\Notification;
use Tobento\Service\Notifier\NotifierInterface;
use Tobento\Service\Notifier\Parameter\Queue;
use Tobento\Service\Notifier\RecipientInterface;
use Tobento\Service\ReadWrite\ResultInterface;
use function Tobento\App\Translation\trans;

final class Notify implements HookInterface
{
    /**
     * Create a new instance.
     *
     * @param string $name The display name of the hook.
     * @param RecipientInterface $recipient
     * @param string $notificationSubject
     * @param null|string $queueName
     * @param array<int, string> $notifyOn Options: ['started', 'partialProcess', 'completed', 'failed']
     * @param string $group The group of the hook.
     * @param bool $defaultSelected Whether the hook should be selected by default in the UI.
     */
    public function __construct(
        private string $name,
        private RecipientInterface $recipient,
        private string $notificationSubject = 'Job :name :event',
        private ?string $queueName = null,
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
        $notifier = $container->get(NotifierInterface::class);

        return new class(
            $notifier,
            $jobEntity,
            $this->recipient,
            $this->notifyOn,
            $this->notificationSubject,
            $this->queueName,
        ) extends AbstractHookHandler {

            public function __construct(
                private NotifierInterface $notifier,
                private JobEntityInterface $jobEntity,
                private RecipientInterface $recipient,
                private array $notifyOn,
                private string $notificationSubject,
                private ?string $queueName,
            ) {}

            public function processStarted(ResultInterface $result): void
            {
                $this->notifyIf('started', $result);
            }

            public function partialProcess(ResultInterface $result): void
            {
                $this->notifyIf('partialProcess', $result);
            }

            public function processCompleted(ResultInterface $result): void
            {
                $this->notifyIf('completed', $result);
            }

            public function processFailed(ResultInterface $result, Throwable $exception): void
            {
                $this->notifyIf('failed', $result);
            }

            private function notifyIf(string $event, ResultInterface $result): void
            {
                if (!in_array($event, $this->notifyOn)) {
                    return;
                }

                $notification = $this->createNotification($event, $result);

                $this->notifier->send($notification, $this->recipient);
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

                $notification = new Notification(
                    subject: $subject,
                    content: $content,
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