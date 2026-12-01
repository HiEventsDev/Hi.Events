<?php

namespace Tests\Feature\Http\Actions\FeatureTips;

use HiEvents\DomainObjects\Enums\Role;
use HiEvents\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsAsAccountUsers;
use Tests\TestCase;

class FeatureTipsTest extends TestCase
{
    use ActsAsAccountUsers;
    use DatabaseTransactions;

    private User $owner;

    private int $accountId;

    private int $organizerId;

    private int $eventId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.saas_mode_enabled' => true]);

        [$this->owner, $this->accountId] = $this->createAccountOwner();
        DB::table('accounts')->where('id', $this->accountId)->update(['is_manually_verified' => true]);
        $this->organizerId = $this->createOrganizer($this->accountId);
        $this->eventId = $this->createLiveEvent();
    }

    public function test_returns_the_first_tip_that_fits_the_event(): void
    {
        $this->getJson($this->tipUrl(), $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data.tip', 'EMBED')
            ->assertJsonPath('data.context', []);
    }

    public function test_returns_no_tip_when_not_in_saas_mode(): void
    {
        config(['app.saas_mode_enabled' => false]);

        $this->getJson($this->tipUrl(), $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_returns_no_tip_for_a_draft_event(): void
    {
        DB::table('events')->where('id', $this->eventId)->update(['status' => 'DRAFT']);

        $this->getJson($this->tipUrl(), $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_returns_no_tip_once_every_date_has_ended(): void
    {
        DB::table('event_occurrences')->where('event_id', $this->eventId)->update([
            'start_date' => now()->subDays(3),
            'end_date' => now()->subDays(2),
        ]);

        $this->getJson($this->tipUrl(), $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_viewers_never_get_tips(): void
    {
        $viewer = $this->addAccountUser($this->accountId, Role::VIEWER);

        $this->getJson($this->tipUrl(), $this->headersFor($viewer, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_cannot_read_tips_for_another_accounts_event(): void
    {
        [$stranger, $strangerAccountId] = $this->createAccountOwner();

        $this->getJson($this->tipUrl(), $this->headersFor($stranger, $strangerAccountId))
            ->assertForbidden();
    }

    public function test_waitlist_tip_names_the_product_that_is_nearly_sold_out(): void
    {
        $productId = $this->insertTicket('Early Bird');
        $this->insertPrice($productId, initialQuantity: 100, quantitySold: 92);

        $this->getJson($this->tipUrl(), $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data.tip', 'WAITLIST')
            ->assertJsonPath('data.context.product_name', 'Early Bird')
            ->assertJsonPath('data.context.percent_sold', 92);
    }

    public function test_dismissing_a_tip_pauses_tips_then_moves_on_to_the_next_one(): void
    {
        $this->insertPrice($this->insertTicket('General Admission'), initialQuantity: 500, quantitySold: 10);
        $headers = $this->headersFor($this->owner, $this->accountId);

        $this->postJson('/feature-tips/EMBED/dismiss', [], $headers)->assertNoContent();
        $this->postJson('/feature-tips/EMBED/dismiss', [], $headers)->assertNoContent();

        $this->assertSame(1, DB::table('feature_tip_dismissals')->where('user_id', $this->owner->id)->count());

        $this->getJson($this->tipUrl(), $headers)
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->travel(4)->days();

        $this->getJson($this->tipUrl(), $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data.tip', 'ADDONS');
    }

    public function test_dismissing_an_unknown_tip_returns_not_found(): void
    {
        $this->postJson('/feature-tips/NOT_A_TIP/dismiss', [], $this->headersFor($this->owner, $this->accountId))
            ->assertNotFound();
    }

    public function test_turning_tips_off_hides_them_until_turned_back_on(): void
    {
        $headers = $this->headersFor($this->owner, $this->accountId);

        $this->putJson('/users/me', ['show_feature_tips' => false], $headers)
            ->assertOk()
            ->assertJsonPath('data.show_feature_tips', false);

        $this->getJson($this->tipUrl(), $headers)
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->putJson('/users/me', ['show_feature_tips' => true], $headers)
            ->assertOk()
            ->assertJsonPath('data.show_feature_tips', true);

        $this->getJson($this->tipUrl(), $headers)
            ->assertOk()
            ->assertJsonPath('data.tip', 'EMBED');
    }

    private function tipUrl(): string
    {
        return "/events/$this->eventId/feature-tip";
    }

    private function createLiveEvent(): int
    {
        $eventId = $this->createEvent($this->accountId, $this->organizerId);
        DB::table('events')->where('id', $eventId)->update(['status' => 'LIVE']);

        DB::table('event_settings')->insert([
            'event_id' => $eventId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('event_occurrences')->insert([
            'short_id' => 'oc_'.uniqid(),
            'event_id' => $eventId,
            'start_date' => now()->addDays(30),
            'end_date' => now()->addDays(30)->addHours(4),
            'status' => 'ACTIVE',
            'used_capacity' => 0,
            'is_overridden' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $eventId;
    }

    private function insertTicket(string $title): int
    {
        $categoryId = DB::table('product_categories')->insertGetId([
            'name' => 'Tickets',
            'event_id' => $this->eventId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('products')->insertGetId([
            'title' => $title,
            'event_id' => $this->eventId,
            'product_category_id' => $categoryId,
            'product_type' => 'TICKET',
            'type' => 'PAID',
            'order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function insertPrice(int $productId, int $initialQuantity, int $quantitySold): void
    {
        DB::table('product_prices')->insert([
            'product_id' => $productId,
            'price' => 25,
            'initial_quantity_available' => $initialQuantity,
            'quantity_sold' => $quantitySold,
            'order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
