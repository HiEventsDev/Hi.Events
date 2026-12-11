<?php

namespace Tests\Feature\Http\Actions\Admin;

use HiEvents\Jobs\Organizer\OrganizerSpamCheckJob;
use HiEvents\Mail\Admin\OrganizerProfileFlaggedAsSpamMail;
use HiEvents\Mail\Organizer\OrganizerProfilePendingReviewMail;
use HiEvents\Models\User;
use HiEvents\Services\Domain\Event\EventSpamCheckService;
use HiEvents\Services\Domain\Organizer\OrganizerSpamCheckContentService;
use HiEvents\Services\Infrastructure\Ai\Agents\OrganizerProfileSpamDetectionAgent;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class SpamOrganizersTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private string $authToken;

    private int $accountId;

    private int $organizerId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->user, $this->authToken, $this->accountId] = $this->makeAuthenticatedUser('SUPERADMIN');
        $this->organizerId = $this->makeOrganizer('DRAFT');
        $this->makeSpamCheck('FLAGGED');
    }

    public function test_non_superadmin_cannot_access_spam_organizer_endpoints(): void
    {
        [, $adminToken] = $this->makeAuthenticatedUser('ADMIN');

        $this->getJson('/admin/spam-organizers', $this->authHeaders($adminToken))->assertStatus(403);
        $this->postJson("/admin/spam-organizers/{$this->organizerId}/approve", [], $this->authHeaders($adminToken))->assertStatus(403);
    }

    public function test_list_returns_unpublished_flagged_organizers_with_verdict(): void
    {
        $response = $this->getJson('/admin/spam-organizers', $this->authHeaders());

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
        $this->assertSame($this->organizerId, $response->json('data.0.organizer_id'));
        $this->assertSame('Display Shop', $response->json('data.0.organizer_name'));
        $this->assertSame($this->accountId, $response->json('data.0.account_id'));
        $this->assertSame(['SEO backlink spam'], $response->json('data.0.verdict.reasons'));
    }

    public function test_a_suspended_account_leaves_the_review_queue_and_cannot_be_approved(): void
    {
        DB::table('accounts')->where('id', $this->accountId)->update(['suspended_at' => now()]);
        [, $otherAdminToken] = $this->makeAuthenticatedUser('SUPERADMIN');

        $this->getJson('/admin/spam-organizers', $this->authHeaders($otherAdminToken))
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->postJson("/admin/spam-organizers/{$this->organizerId}/approve", [], $this->authHeaders($otherAdminToken))
            ->assertStatus(404);

        $this->assertSame('DRAFT', DB::table('organizers')->where('id', $this->organizerId)->value('status'));
    }

    public function test_flagging_edited_content_again_keeps_one_row_in_the_review_queue(): void
    {
        $this->enableSpamCheck();
        DB::table('organizers')->where('id', $this->organizerId)->update(['status' => 'LIVE', 'name' => 'Display Shop Deals']);

        OrganizerProfileSpamDetectionAgent::fake([
            ['is_spam' => true, 'confidence' => 0.95, 'reasons' => ['SEO backlink spam']],
        ]);

        $this->runJob();

        $this->assertSame(1, DB::table('organizer_spam_checks')
            ->where('organizer_id', $this->organizerId)
            ->where('status', 'FLAGGED')
            ->whereNull('deleted_at')
            ->count());
        $this->getJson('/admin/spam-organizers', $this->authHeaders())->assertJsonCount(1, 'data');
    }

    public function test_list_hides_a_flag_once_the_organizer_is_live_again(): void
    {
        DB::table('organizers')->where('id', $this->organizerId)->update(['status' => 'LIVE']);

        $this->getJson('/admin/spam-organizers', $this->authHeaders())
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_approve_publishes_the_organizer_and_vets_its_current_content(): void
    {
        $this->postJson("/admin/spam-organizers/{$this->organizerId}/approve", [], $this->authHeaders())
            ->assertStatus(200);

        $this->assertSame('LIVE', DB::table('organizers')->where('id', $this->organizerId)->value('status'));

        $check = DB::table('organizer_spam_checks')->where('organizer_id', $this->organizerId)->first();
        $this->assertSame('APPROVED', $check->status);
        $this->assertSame($this->user->id, $check->reviewed_by_user_id);
        $this->assertNotNull($check->reviewed_at);
        $this->assertSame($this->currentContentHash(), $check->content_hash);
    }

    public function test_an_approved_organizer_is_not_checked_again_until_its_content_changes(): void
    {
        $this->enableSpamCheck();
        $this->postJson("/admin/spam-organizers/{$this->organizerId}/approve", [], $this->authHeaders())
            ->assertStatus(200);

        OrganizerProfileSpamDetectionAgent::fake()->preventStrayPrompts();

        $this->runJob();

        $this->assertSame('LIVE', DB::table('organizers')->where('id', $this->organizerId)->value('status'));
    }

    public function test_approve_returns_not_found_without_a_flagged_check(): void
    {
        DB::table('organizer_spam_checks')->where('organizer_id', $this->organizerId)->update(['status' => 'CLEAN']);

        $this->postJson("/admin/spam-organizers/{$this->organizerId}/approve", [], $this->authHeaders())
            ->assertStatus(404);
    }

    public function test_job_unpublishes_a_live_spam_profile_and_notifies_owner_and_support(): void
    {
        Mail::fake();
        $this->enableSpamCheck();
        DB::table('organizer_spam_checks')->where('organizer_id', $this->organizerId)->delete();
        DB::table('organizers')->where('id', $this->organizerId)->update(['status' => 'LIVE']);

        OrganizerProfileSpamDetectionAgent::fake([
            ['is_spam' => true, 'confidence' => 0.95, 'reasons' => ['SEO backlink spam']],
        ]);

        $this->runJob();

        $this->assertSame('DRAFT', DB::table('organizers')->where('id', $this->organizerId)->value('status'));
        $this->assertDatabaseHas('organizer_spam_checks', [
            'organizer_id' => $this->organizerId,
            'status' => 'FLAGGED',
            'content_hash' => $this->currentContentHash(),
        ]);

        $accountEmail = DB::table('accounts')->where('id', $this->accountId)->value('email');
        Mail::assertQueued(OrganizerProfilePendingReviewMail::class, fn ($mail) => $mail->hasTo($accountEmail));
        Mail::assertQueued(OrganizerProfileFlaggedAsSpamMail::class, fn ($mail) => $mail->hasTo('support@example.com'));

        $this->getJson('/admin/spam-organizers', $this->authHeaders())->assertJsonCount(1, 'data');
    }

    public function test_job_leaves_a_clean_profile_live(): void
    {
        $this->enableSpamCheck();
        DB::table('organizer_spam_checks')->where('organizer_id', $this->organizerId)->delete();
        DB::table('organizers')->where('id', $this->organizerId)->update(['status' => 'LIVE']);

        OrganizerProfileSpamDetectionAgent::fake([
            ['is_spam' => false, 'confidence' => 0.97, 'reasons' => []],
        ]);

        $this->runJob();

        $this->assertSame('LIVE', DB::table('organizers')->where('id', $this->organizerId)->value('status'));
        $this->assertDatabaseHas('organizer_spam_checks', ['organizer_id' => $this->organizerId, 'status' => 'CLEAN']);
    }

    private function runJob(): void
    {
        $this->app->call([new OrganizerSpamCheckJob($this->organizerId), 'handle']);
    }

    private function enableSpamCheck(): void
    {
        config([
            'app.saas_mode_enabled' => true,
            'app.event_spam_check_enabled' => true,
            'app.event_spam_check_confidence_threshold' => 0.7,
            'app.platform_support_email' => 'support@example.com',
            'ai.providers.anthropic.key' => 'test-key',
        ]);
    }

    private function makeAuthenticatedUser(string $role): array
    {
        $user = User::factory()->withAccount()->create();
        $accountId = $user->accounts()->first()->id;

        DB::table('account_users')
            ->where('account_id', $accountId)
            ->where('user_id', $user->id)
            ->update(['role' => $role]);

        $token = JWTAuth::claims(['account_id' => $accountId])->fromUser($user);

        return [$user, $token, $accountId];
    }

    private function makeOrganizer(string $status): int
    {
        return DB::table('organizers')->insertGetId([
            'account_id' => $this->accountId,
            'name' => 'Display Shop',
            'description' => '<p>We sell <a href="https://shop.example/sign-holders">sign holders</a></p>',
            'email' => 'organizer-'.uniqid().'@test.com',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function currentContentHash(): string
    {
        $contentService = $this->app->make(OrganizerSpamCheckContentService::class);

        return $this->app->make(EventSpamCheckService::class)->hashContent(
            $contentService->buildForOrganizer($contentService->loadOrganizer($this->organizerId)),
        );
    }

    private function makeSpamCheck(string $status): int
    {
        return DB::table('organizer_spam_checks')->insertGetId([
            'organizer_id' => $this->organizerId,
            'status' => $status,
            'verdict' => json_encode([
                'is_spam' => true,
                'confidence' => 0.95,
                'reasons' => ['SEO backlink spam'],
                'model' => 'claude-haiku-4-5',
            ]),
            'content_hash' => hash('sha256', 'content'),
            'checked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function authHeaders(?string $token = null): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.($token ?? $this->authToken)];
    }
}
