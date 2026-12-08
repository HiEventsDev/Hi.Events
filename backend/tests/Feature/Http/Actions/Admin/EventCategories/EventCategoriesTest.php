<?php

namespace Tests\Feature\Http\Actions\Admin\EventCategories;

use HiEvents\DomainObjects\Enums\Role;
use HiEvents\Models\EventCategory;
use HiEvents\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsAsAccountUsers;
use Tests\TestCase;

class EventCategoriesTest extends TestCase
{
    use ActsAsAccountUsers;
    use DatabaseTransactions;

    private User $superadmin;

    private int $superadminAccountId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->superadmin, $this->superadminAccountId] = $this->createAccountOwner();
        DB::table('account_users')
            ->where(['account_id' => $this->superadminAccountId, 'user_id' => $this->superadmin->id])
            ->update(['role' => Role::SUPERADMIN->name]);
    }

    private function adminHeaders(): array
    {
        return $this->headersFor($this->superadmin, $this->superadminAccountId);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'key' => 'CONCERT',
            'name' => 'Concert',
            'emoji' => '🎤',
            'terminology' => 'TICKETS',
            'is_active' => true,
        ], $overrides);
    }

    public function test_migration_seeds_the_previous_default_categories(): void
    {
        $this->assertSame(24, EventCategory::query()->count());
        $this->assertTrue(EventCategory::query()->where('key', 'OTHER')->where('is_active', true)->exists());
    }

    public function test_public_list_only_returns_active_categories(): void
    {
        EventCategory::query()->create($this->payload(['key' => 'HIDDEN', 'is_active' => false, 'sort_order' => 1]));
        EventCategory::query()->create($this->payload(['key' => 'SHOWN', 'sort_order' => 2]));

        $keys = collect($this->getJson('/public/event-categories')->assertOk()->json('data'))->pluck('key');

        $this->assertTrue($keys->contains('SHOWN'));
        $this->assertFalse($keys->contains('HIDDEN'));
    }

    public function test_only_superadmins_can_manage_categories(): void
    {
        [$admin, $accountId] = $this->createAccountOwner();
        $headers = $this->headersFor($admin, $accountId);

        $this->getJson('/admin/event-categories', $headers)->assertForbidden();
        $this->postJson('/admin/event-categories', $this->payload(), $headers)->assertForbidden();
    }

    public function test_superadmin_can_create_a_category(): void
    {
        $this->postJson('/admin/event-categories', $this->payload(), $this->adminHeaders())
            ->assertCreated()
            ->assertJsonPath('data.key', 'CONCERT')
            ->assertJsonPath('data.name', 'Concert');

        $this->assertDatabaseHas('event_categories', ['key' => 'CONCERT', 'terminology' => 'TICKETS']);
    }

    public function test_create_rejects_duplicate_and_malformed_keys(): void
    {
        $headers = $this->adminHeaders();

        $this->postJson('/admin/event-categories', $this->payload(['key' => 'MUSIC']), $headers)
            ->assertUnprocessable();
        $this->postJson('/admin/event-categories', $this->payload(['key' => 'not valid']), $headers)
            ->assertUnprocessable();
        $this->postJson('/admin/event-categories', $this->payload(['terminology' => 'NOPE']), $headers)
            ->assertUnprocessable();
    }

    public function test_update_changes_the_name_but_never_the_key(): void
    {
        $category = EventCategory::query()->create($this->payload());

        $this->putJson(
            "/admin/event-categories/{$category->id}",
            $this->payload(['key' => 'CHANGED', 'name' => 'Live Concert', 'terminology' => 'PASSES']),
            $this->adminHeaders(),
        )->assertOk()->assertJsonPath('data.key', 'CONCERT')->assertJsonPath('data.name', 'Live Concert');

        $this->assertDatabaseHas('event_categories', ['id' => $category->id, 'terminology' => 'PASSES']);
    }

    public function test_fallback_category_cannot_be_deactivated_or_deleted(): void
    {
        $other = EventCategory::query()->where('key', 'OTHER')->firstOrFail();

        $this->putJson(
            "/admin/event-categories/{$other->id}",
            $this->payload(['name' => 'Other', 'is_active' => false]),
            $this->adminHeaders(),
        )->assertStatus(409);

        $this->deleteJson("/admin/event-categories/{$other->id}", [], $this->adminHeaders())->assertStatus(409);
    }

    public function test_unused_category_can_be_deleted(): void
    {
        $category = EventCategory::query()->create($this->payload());

        $this->deleteJson("/admin/event-categories/{$category->id}", [], $this->adminHeaders())->assertNoContent();

        $this->assertDatabaseMissing('event_categories', ['id' => $category->id]);
    }

    public function test_category_used_by_events_cannot_be_deleted(): void
    {
        $music = EventCategory::query()->where('key', 'MUSIC')->firstOrFail();
        $accountId = $this->superadminAccountId;
        $organizerId = $this->createOrganizer($accountId);
        $eventId = $this->createEvent($accountId, $organizerId);
        DB::table('events')->where('id', $eventId)->update(['category' => 'MUSIC']);

        $this->deleteJson("/admin/event-categories/{$music->id}", [], $this->adminHeaders())->assertStatus(409);

        $this->assertDatabaseHas('event_categories', ['id' => $music->id]);
    }
}
