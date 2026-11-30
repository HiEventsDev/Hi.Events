<?php

namespace HiEvents\Services\Application\Handlers\Message;

use Carbon\Carbon;
use HiEvents\DomainObjects\Enums\MessageTypeEnum;
use HiEvents\DomainObjects\MessageDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\Status\MessageStatus;
use HiEvents\Exceptions\AccountNotVerifiedException;
use HiEvents\Exceptions\MessagingTierLimitExceededException;
use HiEvents\Helper\DateHelper;
use HiEvents\Jobs\Event\SendMessagesJob;
use HiEvents\Jobs\Message\MessagePendingReviewJob;
use HiEvents\Jobs\Message\ReviewMessageWithAiJob;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\MessageRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Repository\Interfaces\ProductRepositoryInterface;
use HiEvents\Services\Application\Handlers\Message\DTO\SendMessageDTO;
use HiEvents\Services\Domain\Message\MessagingEligibilityService;
use HiEvents\Services\Domain\Message\Review\MessageAiReviewService;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use Illuminate\Config\Repository;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SendMessageHandler
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly AttendeeRepositoryInterface $attendeeRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly MessageRepositoryInterface $messageRepository,
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly HtmlPurifierService $purifier,
        private readonly Repository $config,
        private readonly MessagingEligibilityService $eligibilityService,
        private readonly MessageAiReviewService $aiReviewService,
    ) {}

    /**
     * @throws AccountNotVerifiedException
     * @throws MessagingTierLimitExceededException
     */
    public function handle(SendMessageDTO $messageData): MessageDomainObject
    {
        $account = $this->accountRepository->findById($messageData->account_id);

        if ($account->getAccountVerifiedAt() === null) {
            throw new AccountNotVerifiedException(__('You cannot send messages until your account is verified.'));
        }

        if ($this->config->get('app.saas_mode_enabled') && ! $account->getIsManuallyVerified()) {
            throw new AccountNotVerifiedException(
                __('Due to issues with spam, you must contact us to enable your account for sending messages. '.
                    'Please contact us at :email', [
                        'email' => $this->config->get('app.platform_support_email'),
                    ])
            );
        }

        $recipientCount = $this->estimateRecipientCount($messageData);
        $storedMessage = $this->purifier->purify($messageData->message);
        $tierViolation = $this->eligibilityService->checkTierLimits(
            $messageData->account_id,
            $recipientCount,
            $storedMessage
        );

        if ($tierViolation !== null) {
            throw new MessagingTierLimitExceededException($tierViolation);
        }

        $this->validateTargetedRecipientsAreContactable($messageData);

        $eligibilityFailure = $this->eligibilityService->checkEligibility(
            $messageData->account_id,
            $messageData->event_id
        );

        $isScheduled = $messageData->scheduled_at !== null && ! $messageData->is_test;

        $event = $this->eventRepository->findById($messageData->event_id);

        $scheduledAtUtc = $isScheduled
            ? DateHelper::convertToUTC($messageData->scheduled_at, $event->getTimezone())
            : null;

        if ($scheduledAtUtc !== null && Carbon::parse($scheduledAtUtc)->isPast()) {
            throw ValidationException::withMessages([
                'scheduled_at' => [__('The scheduled time must be in the future.')],
            ]);
        }

        $needsReview = $eligibilityFailure !== null
            || (! $messageData->is_test && $this->aiReviewService->isEnabled());

        if ($needsReview) {
            $status = MessageStatus::PENDING_REVIEW;
        } elseif ($isScheduled) {
            $status = MessageStatus::SCHEDULED;
        } else {
            $status = MessageStatus::PROCESSING;
        }

        $message = $this->messageRepository->create([
            'event_id' => $messageData->event_id,
            'subject' => $messageData->subject,
            'message' => $storedMessage,
            'type' => $messageData->type->name,
            'order_id' => $this->getOrderId($messageData),
            'event_occurrence_id' => $messageData->event_occurrence_id,
            'attendee_ids' => $this->getAttendeeIds($messageData)->toArray(),
            'product_ids' => $this->getProductIds($messageData)->toArray(),
            'sent_at' => $isScheduled ? null : Carbon::now()->toDateTimeString(),
            'sent_by_user_id' => $messageData->sent_by_user_id,
            'status' => $status->name,
            'scheduled_at' => $scheduledAtUtc,
            'eligibility_failures' => $eligibilityFailure?->getFailureValues(),
            'send_data' => [
                'is_test' => $messageData->is_test,
                'send_copy_to_current_user' => $messageData->send_copy_to_current_user,
                'order_statuses' => $messageData->order_statuses,
                'account_id' => $messageData->account_id,
                'attendee_ids' => $messageData->attendee_ids,
                'product_ids' => $messageData->product_ids,
                'event_occurrence_ids' => $messageData->event_occurrence_ids,
            ],
        ]);

        if ($status === MessageStatus::PENDING_REVIEW && $this->aiReviewService->isEnabled()) {
            ReviewMessageWithAiJob::dispatch($message->getId(), $messageData->is_test ? 1 : $recipientCount);
        } elseif ($status === MessageStatus::PENDING_REVIEW) {
            MessagePendingReviewJob::dispatch($message->getId(), $eligibilityFailure?->getFailureValues() ?? []);
        } elseif ($status === MessageStatus::PROCESSING) {
            $updatedData = SendMessageDTO::fromArray([
                'account_id' => $messageData->account_id,
                'event_id' => $messageData->event_id,
                'subject' => $messageData->subject,
                'message' => $storedMessage,
                'type' => $messageData->type,
                'is_test' => $messageData->is_test,
                'send_copy_to_current_user' => $messageData->send_copy_to_current_user,
                'sent_by_user_id' => $messageData->sent_by_user_id,
                'order_id' => $message->getOrderId(),
                'order_statuses' => $messageData->order_statuses,
                'id' => $message->getId(),
                'attendee_ids' => $message->getAttendeeIds(),
                'product_ids' => $message->getProductIds(),
                'event_occurrence_id' => $messageData->event_occurrence_id,
                'event_occurrence_ids' => $messageData->event_occurrence_ids,
            ]);

            SendMessagesJob::dispatch($updatedData);
        }

        return $message;
    }

    private function estimateRecipientCount(SendMessageDTO $messageData): int
    {
        $occurrenceCondition = $this->occurrenceWhere($messageData);

        return match ($messageData->type) {
            MessageTypeEnum::INDIVIDUAL_ATTENDEES => $this->getAttendeeIds($messageData)->count(),
            MessageTypeEnum::ORDER_OWNER => 1,
            MessageTypeEnum::ALL_ATTENDEES => $this->attendeeRepository->countWhere(array_merge([
                'event_id' => $messageData->event_id,
                ['email', 'not null', null],
            ], $occurrenceCondition)),
            MessageTypeEnum::TICKET_HOLDERS => $this->attendeeRepository->countWhere(array_merge([
                'event_id' => $messageData->event_id,
                ['product_id', 'in', $messageData->product_ids ?? []],
                ['email', 'not null', null],
            ], $occurrenceCondition)),
            MessageTypeEnum::ORDER_OWNERS_WITH_PRODUCT => $this->orderRepository->countOrdersAssociatedWithProducts(
                eventId: $messageData->event_id,
                productIds: $messageData->product_ids ?? [],
                orderStatuses: $messageData->order_statuses ?? ['COMPLETED'],
                eventOccurrenceId: $messageData->event_occurrence_id,
                eventOccurrenceIds: $messageData->event_occurrence_ids,
            ),
        };
    }

    private function occurrenceWhere(SendMessageDTO $messageData): array
    {
        if (! empty($messageData->event_occurrence_ids)) {
            return [['event_occurrence_id', 'in', $messageData->event_occurrence_ids]];
        }
        if ($messageData->event_occurrence_id) {
            return ['event_occurrence_id' => $messageData->event_occurrence_id];
        }

        return [];
    }

    private function getAttendeeIds(SendMessageDTO $messageData): Collection
    {
        $attendees = $this->attendeeRepository->findWhereIn(
            field: 'id',
            values: $messageData->attendee_ids,
            additionalWhere: [
                'event_id' => $messageData->event_id,
                ['email', 'not null', null],
            ],
            columns: ['id']
        );

        return $attendees->map(fn ($attendee) => $attendee->getId());
    }

    private function getProductIds(SendMessageDTO $messageData): Collection
    {
        $products = $this->productRepository->findWhereIn(
            field: 'id',
            values: $messageData->product_ids,
            additionalWhere: [
                'event_id' => $messageData->event_id,
            ],
            columns: ['id']
        );

        return $products->map(fn ($product) => $product->getId());
    }

    private function getOrderId(SendMessageDTO $messageData): ?int
    {
        return $this->getOrder($messageData)?->getId();
    }

    /**
     * @throws ValidationException
     */
    private function validateTargetedRecipientsAreContactable(SendMessageDTO $messageData): void
    {
        if ($messageData->type === MessageTypeEnum::INDIVIDUAL_ATTENDEES
            && ! empty($messageData->attendee_ids)
            && $this->getAttendeeIds($messageData)->isEmpty()) {
            throw ValidationException::withMessages([
                'attendee_ids' => [__('None of the selected attendees have an email address.')],
            ]);
        }

        if ($messageData->type !== MessageTypeEnum::ORDER_OWNER) {
            return;
        }

        $order = $this->getOrder($messageData);

        if ($order !== null && $order->getEmail() === null) {
            throw ValidationException::withMessages([
                'order_id' => [__('This order has no email address.')],
            ]);
        }
    }

    private function getOrder(SendMessageDTO $messageData): ?OrderDomainObject
    {
        return $this->orderRepository->findFirstWhere([
            'id' => $messageData->order_id,
            'event_id' => $messageData->event_id,
        ]);
    }
}
