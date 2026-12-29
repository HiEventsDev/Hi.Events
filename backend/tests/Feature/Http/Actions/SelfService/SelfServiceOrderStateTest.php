<?php

namespace Tests\Feature\Http\Actions\SelfService;

use HiEvents\DomainObjects\Status\AttendeeStatus;
use HiEvents\DomainObjects\Status\EventOccurrenceStatus;
use HiEvents\DomainObjects\Status\OrderStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Support\InsertsRecurringEventRows;
use Tests\TestCase;

class SelfServiceOrderStateTest extends TestCase
{
    use DatabaseTransactions;
    use InsertsRecurringEventRows;

    private int $orderId;

    private int $occurrenceId;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->insertAccountAndOrganizer();
        $this->eventId = $this->insertEvent();
        DB::table('event_settings')->insert([
            'event_id' => $this->eventId,
            'allow_attendee_self_edit' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->occurrenceId = $this->insertOccurrence(daysAhead: 10);
        $productId = $this->insertProduct();
        $priceId = $this->insertPrice($productId, null);
        $this->orderId = $this->insertOrder(OrderStatus::COMPLETED->name);
        DB::table('orders')->where('id', $this->orderId)->update([
            'email' => 'buyer@example.test',
            'first_name' => 'Robin',
            'last_name' => 'Buyer',
            'locale' => 'en',
        ]);
        $this->insertOrderItem($this->orderId, $productId, $priceId, $this->occurrenceId, 1);
        $this->insertAttendee($this->orderId, $productId, $priceId, $this->occurrenceId);
        DB::table('attendees')->where('order_id', $this->orderId)->update(['email' => 'guest@example.test']);
    }

    #[TestWith([OrderStatus::RESERVED])]
    #[TestWith([OrderStatus::ABANDONED])]
    #[TestWith([OrderStatus::CANCELLED])]
    public function test_an_order_that_was_not_placed_cannot_be_changed_or_emailed(OrderStatus $status): void
    {
        DB::table('orders')->where('id', $this->orderId)->update(['status' => $status->name]);

        $this->editOrder()->assertConflict();
        $this->resendOrder()->assertConflict();
        $this->editAttendee()->assertConflict();
        $this->resendTicket()->assertConflict();

        $this->assertSame('Robin', DB::table('orders')->where('id', $this->orderId)->value('first_name'));
        Queue::assertNothingPushed();
    }

    public function test_a_cancelled_ticket_cannot_be_changed_or_emailed(): void
    {
        DB::table('attendees')->where('order_id', $this->orderId)->update(['status' => AttendeeStatus::CANCELLED->name]);

        $this->editAttendee()->assertConflict();
        $this->resendTicket()->assertConflict();

        Queue::assertNothingPushed();
    }

    public function test_an_order_or_ticket_for_a_cancelled_date_cannot_be_changed_or_emailed(): void
    {
        DB::table('event_occurrences')->where('id', $this->occurrenceId)->update(['status' => EventOccurrenceStatus::CANCELLED->name]);

        $this->editOrder()->assertConflict();
        $this->resendOrder()->assertConflict();
        $this->editAttendee()->assertConflict();
        $this->resendTicket()->assertConflict();

        Queue::assertNothingPushed();
    }

    public function test_an_order_with_another_date_still_running_can_be_changed_and_emailed(): void
    {
        $item = DB::table('order_items')->where('order_id', $this->orderId)->first();
        $this->insertOrderItem($this->orderId, $item->product_id, $item->product_price_id, $this->insertOccurrence(daysAhead: 20), 1);
        DB::table('event_occurrences')->where('id', $this->occurrenceId)->update(['status' => EventOccurrenceStatus::CANCELLED->name]);

        $this->editOrder()->assertOk();
        $this->resendOrder()->assertOk();
    }

    #[TestWith([OrderStatus::COMPLETED])]
    #[TestWith([OrderStatus::AWAITING_OFFLINE_PAYMENT])]
    public function test_a_placed_order_can_still_be_changed_and_emailed(OrderStatus $status): void
    {
        DB::table('orders')->where('id', $this->orderId)->update(['status' => $status->name]);

        $this->editOrder()->assertOk();
        $this->resendOrder()->assertOk();
        $this->editAttendee()->assertOk();
        $this->resendTicket()->assertOk();
    }

    private function editOrder(): TestResponse
    {
        return $this->patchJson($this->orderUrl(), ['first_name' => 'Alex']);
    }

    private function resendOrder(): TestResponse
    {
        return $this->postJson($this->orderUrl().'/resend-confirmation');
    }

    private function editAttendee(): TestResponse
    {
        return $this->patchJson($this->attendeeUrl(), ['first_name' => 'Alex']);
    }

    private function resendTicket(): TestResponse
    {
        return $this->postJson($this->attendeeUrl().'/resend-ticket');
    }

    private function orderUrl(): string
    {
        return "/public/events/{$this->eventId}/order/".DB::table('orders')->where('id', $this->orderId)->value('short_id');
    }

    private function attendeeUrl(): string
    {
        return $this->orderUrl().'/attendees/'.DB::table('attendees')->where('order_id', $this->orderId)->value('short_id');
    }
}
