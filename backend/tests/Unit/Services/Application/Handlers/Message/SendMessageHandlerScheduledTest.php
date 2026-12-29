<?php

namespace Tests\Unit\Services\Application\Handlers\Message;

use Carbon\Carbon;
use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\Enums\MessageTypeEnum;
use HiEvents\DomainObjects\Enums\MessagingEligibilityFailureEnum;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\MessageDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\Status\MessageStatus;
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
use HiEvents\Services\Application\Handlers\Message\SendMessageHandler;
use HiEvents\Services\Domain\Message\DTO\MessagingEligibilityFailureDTO;
use HiEvents\Services\Domain\Message\MessagingEligibilityService;
use HiEvents\Services\Domain\Message\Review\MessageAiReviewService;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Bus;
use Mockery as m;
use Tests\TestCase;

class SendMessageHandlerScheduledTest extends TestCase
{
    private OrderRepositoryInterface $orderRepository;

    private AttendeeRepositoryInterface $attendeeRepository;

    private ProductRepositoryInterface $productRepository;

    private MessageRepositoryInterface $messageRepository;

    private AccountRepositoryInterface $accountRepository;

    private EventRepositoryInterface $eventRepository;

    private HtmlPurifierService $purifier;

    private Repository $config;

    private MessagingEligibilityService $eligibilityService;

    private MessageAiReviewService $aiReviewService;

    private SendMessageHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orderRepository = m::mock(OrderRepositoryInterface::class);
        $this->attendeeRepository = m::mock(AttendeeRepositoryInterface::class);
        $this->productRepository = m::mock(ProductRepositoryInterface::class);
        $this->messageRepository = m::mock(MessageRepositoryInterface::class);
        $this->accountRepository = m::mock(AccountRepositoryInterface::class);
        $this->eventRepository = m::mock(EventRepositoryInterface::class);
        $this->purifier = m::mock(HtmlPurifierService::class);
        $this->config = m::mock(Repository::class);
        $this->eligibilityService = m::mock(MessagingEligibilityService::class);
        $this->aiReviewService = m::mock(MessageAiReviewService::class);
        $this->aiReviewService->shouldReceive('isEnabled')->andReturn(false)->byDefault();

        $this->handler = new SendMessageHandler(
            $this->orderRepository,
            $this->attendeeRepository,
            $this->productRepository,
            $this->messageRepository,
            $this->accountRepository,
            $this->eventRepository,
            $this->purifier,
            $this->config,
            $this->eligibilityService,
            $this->aiReviewService,
        );
    }

    private function setupAccountMocks(?MessagingEligibilityFailureDTO $eligibilityFailure = null): void
    {
        $account = m::mock(AccountDomainObject::class);
        $account->shouldReceive('getAccountVerifiedAt')->andReturn(Carbon::now());
        $account->shouldReceive('getIsManuallyVerified')->andReturn(true);

        $event = m::mock(EventDomainObject::class);
        $event->shouldReceive('getTimezone')->andReturn('America/New_York');

        $this->accountRepository->shouldReceive('findById')->with(1)->andReturn($account);
        $this->eventRepository->shouldReceive('findById')->with(101)->andReturn($event);
        $this->config->shouldReceive('get')->with('app.saas_mode_enabled')->andReturn(false);

        $this->eligibilityService->shouldReceive('checkTierLimits')->andReturn(null);
        $this->eligibilityService->shouldReceive('checkEligibility')->andReturn($eligibilityFailure);

        $this->purifier->shouldReceive('purify')->andReturn('<p>Test</p>');
    }

    private function setupRepositoryMocks(): void
    {
        $attendee = new AttendeeDomainObject;
        $attendee->setId(10);

        $product = new ProductDomainObject;
        $product->setId(20);

        $order = new OrderDomainObject;
        $order->setId(5);

        $this->attendeeRepository->shouldReceive('findWhereIn')->andReturn(collect([$attendee]));
        $this->attendeeRepository->shouldReceive('countWhere')->andReturn(1);
        $this->productRepository->shouldReceive('findWhereIn')->andReturn(collect([$product]));
        $this->orderRepository->shouldReceive('findFirstWhere')->andReturn($order);
    }

    public function test_future_scheduled_at_sets_scheduled_status_and_does_not_dispatch_job(): void
    {
        Bus::fake();

        $this->setupAccountMocks();
        $this->setupRepositoryMocks();

        $message = m::mock(MessageDomainObject::class);
        $message->shouldReceive('getId')->andReturn(1);
        $message->shouldReceive('getOrderId')->andReturn(5);
        $message->shouldReceive('getAttendeeIds')->andReturn([10]);
        $message->shouldReceive('getProductIds')->andReturn([20]);
        $message->shouldReceive('getStatus')->andReturn(MessageStatus::SCHEDULED->name);

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(function ($data) {
                return $data['status'] === MessageStatus::SCHEDULED->name
                    && $data['scheduled_at'] !== null
                    && $data['sent_at'] === null;
            })
            ->andReturn($message);

        $dto = new SendMessageDTO(
            account_id: 1,
            event_id: 101,
            subject: 'Hello',
            message: '<p>Test</p>',
            type: MessageTypeEnum::INDIVIDUAL_ATTENDEES,
            is_test: false,
            send_copy_to_current_user: false,
            sent_by_user_id: 99,
            order_id: 5,
            order_statuses: [],
            attendee_ids: [10],
            product_ids: [20],
            scheduled_at: Carbon::now('America/New_York')->addHour()->format('Y-m-d\TH:i'),
        );

        $result = $this->handler->handle($dto);

        $this->assertSame($message, $result);
        Bus::assertNotDispatched(SendMessagesJob::class);
    }

    public function test_no_scheduled_at_dispatches_job_immediately(): void
    {
        Bus::fake();

        $this->setupAccountMocks();
        $this->setupRepositoryMocks();

        $message = m::mock(MessageDomainObject::class);
        $message->shouldReceive('getId')->andReturn(1);
        $message->shouldReceive('getOrderId')->andReturn(5);
        $message->shouldReceive('getAttendeeIds')->andReturn([10]);
        $message->shouldReceive('getProductIds')->andReturn([20]);
        $message->shouldReceive('getStatus')->andReturn(MessageStatus::PROCESSING->name);

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(function ($data) {
                return $data['status'] === MessageStatus::PROCESSING->name
                    && $data['sent_at'] !== null;
            })
            ->andReturn($message);

        $dto = new SendMessageDTO(
            account_id: 1,
            event_id: 101,
            subject: 'Hello',
            message: '<p>Test</p>',
            type: MessageTypeEnum::INDIVIDUAL_ATTENDEES,
            is_test: false,
            send_copy_to_current_user: false,
            sent_by_user_id: 99,
            order_id: 5,
            order_statuses: [],
            attendee_ids: [10],
            product_ids: [20],
        );

        $result = $this->handler->handle($dto);

        $this->assertSame($message, $result);
        Bus::assertDispatched(SendMessagesJob::class);
    }

    public function test_is_test_with_scheduled_at_sends_immediately(): void
    {
        Bus::fake();

        $this->setupAccountMocks();
        $this->setupRepositoryMocks();

        $message = m::mock(MessageDomainObject::class);
        $message->shouldReceive('getId')->andReturn(1);
        $message->shouldReceive('getOrderId')->andReturn(5);
        $message->shouldReceive('getAttendeeIds')->andReturn([10]);
        $message->shouldReceive('getProductIds')->andReturn([20]);
        $message->shouldReceive('getStatus')->andReturn(MessageStatus::PROCESSING->name);

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(function ($data) {
                return $data['status'] === MessageStatus::PROCESSING->name
                    && $data['sent_at'] !== null;
            })
            ->andReturn($message);

        $dto = new SendMessageDTO(
            account_id: 1,
            event_id: 101,
            subject: 'Hello',
            message: '<p>Test</p>',
            type: MessageTypeEnum::INDIVIDUAL_ATTENDEES,
            is_test: true,
            send_copy_to_current_user: false,
            sent_by_user_id: 99,
            order_id: 5,
            order_statuses: [],
            attendee_ids: [10],
            product_ids: [20],
            scheduled_at: Carbon::now('America/New_York')->addHour()->format('Y-m-d\TH:i'),
        );

        $result = $this->handler->handle($dto);

        $this->assertSame($message, $result);
        Bus::assertDispatched(SendMessagesJob::class);
    }

    public function test_is_test_with_scheduled_at_stores_no_schedule(): void
    {
        Bus::fake();

        $this->setupAccountMocks();
        $this->setupRepositoryMocks();

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(fn ($data): bool => $data['status'] === MessageStatus::PROCESSING->name
                && $data['scheduled_at'] === null
                && $data['send_data']['is_test'] === true)
            ->andReturn($this->makeCreatedMessage());

        $this->handler->handle($this->makeTestDto(
            Carbon::now('America/New_York')->addHour()->format('Y-m-d\TH:i'),
        ));

        Bus::assertDispatched(SendMessagesJob::class, fn (SendMessagesJob $job): bool => $job->messageData->is_test === true);
    }

    public function test_is_test_with_past_scheduled_at_is_not_rejected(): void
    {
        Bus::fake();

        $this->setupAccountMocks();
        $this->setupRepositoryMocks();

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(fn ($data): bool => $data['scheduled_at'] === null)
            ->andReturn($this->makeCreatedMessage());

        $this->handler->handle($this->makeTestDto(
            Carbon::now('America/New_York')->subHour()->format('Y-m-d\TH:i'),
        ));

        Bus::assertDispatched(SendMessagesJob::class);
    }

    public function test_scheduled_test_held_for_review_is_pending_without_schedule(): void
    {
        Bus::fake();

        $this->setupAccountMocks(new MessagingEligibilityFailureDTO(
            accountId: 1,
            eventId: 101,
            failures: [MessagingEligibilityFailureEnum::STRIPE_NOT_CONNECTED],
        ));
        $this->setupRepositoryMocks();

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(fn ($data): bool => $data['status'] === MessageStatus::PENDING_REVIEW->name
                && $data['scheduled_at'] === null)
            ->andReturn($this->makeCreatedMessage());
        $this->aiReviewService->shouldReceive('isEnabled')->andReturn(false);

        $this->handler->handle($this->makeTestDto(
            Carbon::now('America/New_York')->addDays(2)->format('Y-m-d\TH:i'),
        ));

        Bus::assertNotDispatched(SendMessagesJob::class);
        Bus::assertNotDispatched(ReviewMessageWithAiJob::class);
        Bus::assertDispatched(MessagePendingReviewJob::class);
    }

    public function test_message_held_for_review_goes_to_the_ai_check_when_it_is_enabled(): void
    {
        Bus::fake();

        $this->setupAccountMocks(new MessagingEligibilityFailureDTO(
            accountId: 1,
            eventId: 101,
            failures: [MessagingEligibilityFailureEnum::STRIPE_NOT_CONNECTED],
        ));
        $this->setupRepositoryMocks();

        $this->messageRepository->shouldReceive('create')->once()->andReturn($this->makeCreatedMessage());
        $this->aiReviewService->shouldReceive('isEnabled')->andReturn(true);

        $this->handler->handle($this->makeTestDto(
            Carbon::now('America/New_York')->addDays(2)->format('Y-m-d\TH:i'),
        ));

        Bus::assertDispatched(
            ReviewMessageWithAiJob::class,
            fn (ReviewMessageWithAiJob $job): bool => $job->messageId === 1 && $job->recipientsCount === 1,
        );
        Bus::assertNotDispatched(MessagePendingReviewJob::class);
        Bus::assertNotDispatched(SendMessagesJob::class);
    }

    public function test_established_account_message_is_held_for_the_ai_check_when_it_is_enabled(): void
    {
        Bus::fake();

        $this->setupAccountMocks();
        $this->setupRepositoryMocks();

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(fn ($data): bool => $data['status'] === MessageStatus::PENDING_REVIEW->name
                && $data['scheduled_at'] !== null
                && $data['sent_at'] === null
                && $data['eligibility_failures'] === null)
            ->andReturn($this->makeCreatedMessage());
        $this->aiReviewService->shouldReceive('isEnabled')->andReturn(true);

        $this->handler->handle($this->makeTestDto(
            Carbon::now('America/New_York')->addDays(2)->format('Y-m-d\TH:i'),
            isTest: false,
        ));

        Bus::assertDispatched(
            ReviewMessageWithAiJob::class,
            fn (ReviewMessageWithAiJob $job): bool => $job->messageId === 1 && $job->recipientsCount === 1,
        );
        Bus::assertNotDispatched(MessagePendingReviewJob::class);
        Bus::assertNotDispatched(SendMessagesJob::class);
    }

    public function test_established_account_test_send_skips_the_ai_check(): void
    {
        Bus::fake();

        $this->setupAccountMocks();
        $this->setupRepositoryMocks();

        $this->messageRepository->shouldReceive('create')
            ->once()
            ->withArgs(fn ($data): bool => $data['status'] === MessageStatus::PROCESSING->name)
            ->andReturn($this->makeCreatedMessage());
        $this->aiReviewService->shouldReceive('isEnabled')->andReturn(true);

        $this->handler->handle($this->makeTestDto(
            Carbon::now('America/New_York')->addDays(2)->format('Y-m-d\TH:i'),
        ));

        Bus::assertDispatched(SendMessagesJob::class);
        Bus::assertNotDispatched(ReviewMessageWithAiJob::class);
    }

    private function makeCreatedMessage(): MessageDomainObject
    {
        $message = m::mock(MessageDomainObject::class);
        $message->shouldReceive('getId')->andReturn(1);
        $message->shouldReceive('getOrderId')->andReturn(5);
        $message->shouldReceive('getAttendeeIds')->andReturn([10]);
        $message->shouldReceive('getProductIds')->andReturn([20]);

        return $message;
    }

    private function makeTestDto(string $scheduledAt, bool $isTest = true): SendMessageDTO
    {
        return new SendMessageDTO(
            account_id: 1,
            event_id: 101,
            subject: 'Hello',
            message: '<p>Test</p>',
            type: MessageTypeEnum::ALL_ATTENDEES,
            is_test: $isTest,
            send_copy_to_current_user: false,
            sent_by_user_id: 99,
            order_statuses: [],
            scheduled_at: $scheduledAt,
        );
    }
}
