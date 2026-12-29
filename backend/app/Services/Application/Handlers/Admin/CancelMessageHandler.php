<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Admin;

use HiEvents\DomainObjects\MessageDomainObject;
use HiEvents\DomainObjects\Status\MessageStatus;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use Illuminate\Validation\ValidationException;

class CancelMessageHandler
{
    private const CANCELLABLE_STATUSES = [
        MessageStatus::PENDING_REVIEW,
        MessageStatus::SCHEDULED,
    ];

    public function __construct(
        private readonly MessageRepositoryInterface $messageRepository,
    ) {}

    public function handle(int $messageId): MessageDomainObject
    {
        $message = $this->messageRepository->findFirst($messageId);

        if ($message === null) {
            throw new ResourceNotFoundException(__('Message not found'));
        }

        $cancellableStatusNames = array_map(
            static fn (MessageStatus $status): string => $status->name,
            self::CANCELLABLE_STATUSES,
        );

        if (! in_array($message->getStatus(), $cancellableStatusNames, true)) {
            throw ValidationException::withMessages([
                'status' => [__('Only messages pending review or scheduled can be cancelled')],
            ]);
        }

        $updated = $this->messageRepository->updateWhere(
            ['status' => MessageStatus::CANCELLED->name],
            ['id' => $messageId, ['status', 'in', $cancellableStatusNames]],
        );

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'status' => [__('This message can no longer be cancelled')],
            ]);
        }

        return $this->messageRepository->findFirst($messageId);
    }
}
