<?php

namespace Tests\Feature\Http\Actions\Orders\Public;

use HiEvents\DomainObjects\Enums\EventType;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Models\AccountConfiguration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Support\InsertsRecurringEventRows;
use Tests\TestCase;

class HiddenCategoryProductTest extends TestCase
{
    use DatabaseTransactions;
    use InsertsRecurringEventRows;

    private int $occurrenceId;

    private int $productId;

    private int $priceId;

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        AccountConfiguration::firstOrCreate(['id' => 1], [
            'id' => 1,
            'name' => 'Default',
            'is_system_default' => true,
            'application_fees' => ['percentage' => 1.5, 'fixed' => 0],
        ]);

        $this->insertAccountAndOrganizer();
        $this->eventId = $this->insertEvent(EventType::SINGLE->name);
        DB::table('events')->where('id', $this->eventId)->update(['status' => EventStatus::LIVE->name]);
        DB::table('event_settings')->insert(['event_id' => $this->eventId, 'created_at' => now(), 'updated_at' => now()]);
        $this->occurrenceId = $this->insertOccurrence();
        $this->productId = $this->insertProduct(priceType: 'FREE');
        $this->priceId = $this->insertPrice($this->productId, null);
        $this->categoryId = DB::table('product_categories')->insertGetId([
            'name' => 'Guests',
            'event_id' => $this->eventId,
            'is_hidden' => true,
            'order' => 1,
            'created_at' => now(),
        ]);
        DB::table('products')->where('id', $this->productId)->update([
            'product_category_id' => $this->categoryId,
            'waitlist_enabled' => true,
        ]);
    }

    public function test_a_product_in_a_hidden_category_cannot_be_ordered(): void
    {
        $this->postOrder()->assertNotFound();

        $this->assertSame(0, DB::table('orders')->where('event_id', $this->eventId)->count());
    }

    public function test_the_product_can_be_ordered_once_its_category_is_visible(): void
    {
        DB::table('product_categories')->where('id', $this->categoryId)->update(['is_hidden' => false]);

        $this->postOrder()->assertCreated();
    }

    public function test_the_waitlist_of_a_product_in_a_hidden_category_cannot_be_joined(): void
    {
        $this->joinWaitlist()->assertConflict();

        $this->assertSame(0, DB::table('waitlist_entries')->where('event_id', $this->eventId)->count());
    }

    public function test_the_waitlist_can_be_joined_once_the_category_is_visible(): void
    {
        DB::table('product_categories')->where('id', $this->categoryId)->update(['is_hidden' => false]);

        $this->joinWaitlist()->assertCreated();
    }

    private function postOrder(): TestResponse
    {
        return $this->postJson("/public/events/{$this->eventId}/order", [
            'products' => [[
                'product_id' => $this->productId,
                'event_occurrence_id' => $this->occurrenceId,
                'quantities' => [['price_id' => $this->priceId, 'quantity' => 1]],
            ]],
        ]);
    }

    private function joinWaitlist(): TestResponse
    {
        return $this->postJson("/public/events/{$this->eventId}/waitlist", [
            'product_price_id' => $this->priceId,
            'event_occurrence_id' => $this->occurrenceId,
            'email' => 'guest@example.test',
            'first_name' => 'Ada',
        ]);
    }
}
