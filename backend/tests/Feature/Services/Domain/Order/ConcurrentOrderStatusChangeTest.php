<?php

namespace Tests\Feature\Services\Domain\Order;

use Closure;
use HiEvents\DomainObjects\Enums\AttendeeCheckInActionType;
use HiEvents\DomainObjects\Enums\EventType;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\Status\AttendeeStatus;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Services\Application\Handlers\CheckInList\Public\DTO\AttendeeAndActionDTO;
use HiEvents\Services\Application\Handlers\Order\CancelOrderHandler;
use HiEvents\Services\Application\Handlers\Order\DTO\CancelOrderDTO;
use HiEvents\Services\Application\Handlers\Order\DTO\TransitionOrderToOfflinePaymentPublicDTO;
use HiEvents\Services\Application\Handlers\Order\TransitionOrderToOfflinePaymentHandler;
use HiEvents\Services\Domain\CheckInList\CreateAttendeeCheckInService;
use HiEvents\Services\Domain\Order\MarkOrderAsPaidService;
use HiEvents\Services\Infrastructure\Lock\TransactionLockService;
use HiEvents\Services\Infrastructure\Session\CheckoutSessionManagementService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Feature\Support\InsertsRecurringEventRows;
use Tests\TestCase;

class ConcurrentOrderStatusChangeTest extends TestCase
{
    use DatabaseTransactions;
    use InsertsRecurringEventRows;

    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->app->instance(
            CheckoutSessionManagementService::class,
            Mockery::mock(CheckoutSessionManagementService::class, ['verifySession' => true, 'getSessionId' => 'buyer']),
        );

        $this->insertAccountAndOrganizer();
        $this->eventId = $this->insertEvent(EventType::SINGLE->name);
        DB::table('event_settings')->insert([
            'event_id' => $this->eventId,
            'payment_providers' => json_encode(['OFFLINE']),
            'allow_orders_awaiting_offline_payment_to_check_in' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $occurrenceId = $this->insertOccurrence(daysAhead: 10);
        $ticketId = $this->insertProduct();
        $ticketPriceId = $this->insertPrice($ticketId, null);
        $addonId = $this->insertProduct(productType: ProductType::GENERAL->name);
        $addonPriceId = $this->insertPrice($addonId, 10);

        $this->orderId = $this->insertOrder(OrderStatus::AWAITING_OFFLINE_PAYMENT->name, now()->addHour());
        DB::table('orders')->where('id', $this->orderId)->update([
            'session_id' => 'buyer',
            'email' => 'buyer@example.test',
            'total_gross' => 100,
        ]);
        $this->insertOrderItem($this->orderId, $ticketId, $ticketPriceId, $occurrenceId, 1);
        $this->insertOrderItem($this->orderId, $addonId, $addonPriceId, $occurrenceId, 3, ProductType::GENERAL->name);
        $this->insertAttendee($this->orderId, $ticketId, $ticketPriceId, $occurrenceId, AttendeeStatus::AWAITING_PAYMENT->name);
    }

    public function test_an_order_cancelled_while_this_request_waited_is_not_cancelled_again(): void
    {
        $this->whileWaitingForTheEventLock(fn () => $this->cancel());

        $this->expectException(ResourceConflictException::class);

        $this->cancel();
    }

    public function test_an_order_marked_as_paid_while_this_request_waited_is_not_marked_as_paid_again(): void
    {
        $this->whileWaitingForTheEventLock(fn () => $this->markAsPaid());

        $this->expectException(ResourceConflictException::class);

        $this->markAsPaid();
    }

    public function test_an_order_cancelled_while_this_request_waited_is_not_marked_as_paid(): void
    {
        $this->whileWaitingForTheEventLock(fn () => $this->cancel());

        $this->expectException(ResourceConflictException::class);

        $this->markAsPaid();
    }

    public function test_an_order_cancelled_while_the_buyer_chose_to_pay_later_stays_cancelled(): void
    {
        DB::table('orders')->where('id', $this->orderId)->update(['status' => OrderStatus::RESERVED->name]);
        $this->whileWaitingForTheEventLock(fn () => $this->cancel());

        $this->expectException(ResourceConflictException::class);

        $this->payLater();
    }

    public function test_choosing_to_pay_later_for_a_placed_order_is_refused_without_waiting_for_the_event_lock(): void
    {
        DB::table('orders')->where('id', $this->orderId)->update(['status' => OrderStatus::COMPLETED->name]);
        $this->whileWaitingForTheEventLock(fn (): never => $this->fail('The event lock must not be taken'));

        $this->expectException(ResourceConflictException::class);

        $this->payLater();
    }

    public function test_an_order_cancelled_while_the_door_marked_it_as_paid_is_not_checked_in(): void
    {
        DB::table('check_in_lists')->insert(['name' => 'Door', 'short_id' => 'cil_race', 'event_id' => $this->eventId, 'created_at' => now()]);
        $attendee = DB::table('attendees')->where('order_id', $this->orderId)->first();
        $this->whileWaitingForTheEventLock(fn () => $this->cancel());

        $result = app(CreateAttendeeCheckInService::class)->checkInAttendees('cil_race', '127.0.0.1', collect([
            new AttendeeAndActionDTO(public_id: $attendee->public_id, action: AttendeeCheckInActionType::CHECK_IN_AND_MARK_ORDER_AS_PAID),
        ]));

        $this->assertStringContainsString('ticket is cancelled', json_encode($result->errors->toArray()));
        $this->assertSame(0, DB::table('attendee_check_ins')->where('attendee_id', $attendee->id)->count());
        $this->assertSame(OrderStatus::CANCELLED->name, DB::table('orders')->where('id', $this->orderId)->value('status'));
    }

    private function whileWaitingForTheEventLock(Closure $otherRequest): void
    {
        $this->app->instance(TransactionLockService::class, new class(app(DatabaseManager::class), $otherRequest) extends TransactionLockService
        {
            public function __construct(DatabaseManager $databaseManager, private ?Closure $otherRequest)
            {
                parent::__construct($databaseManager);
            }

            public function lockEvent(int $eventId): void
            {
                $otherRequest = $this->otherRequest;
                $this->otherRequest = null;

                if ($otherRequest !== null) {
                    $otherRequest();
                }

                parent::lockEvent($eventId);
            }
        });
    }

    private function cancel(): void
    {
        app(CancelOrderHandler::class)->handle(new CancelOrderDTO(eventId: $this->eventId, orderId: $this->orderId, refund: false));
    }

    private function payLater(): void
    {
        app(TransitionOrderToOfflinePaymentHandler::class)->handle(
            new TransitionOrderToOfflinePaymentPublicDTO(orderShortId: DB::table('orders')->where('id', $this->orderId)->value('short_id')),
        );
    }

    private function markAsPaid(): void
    {
        app(MarkOrderAsPaidService::class)->markOrderAsPaid($this->orderId, $this->eventId);
    }
}
