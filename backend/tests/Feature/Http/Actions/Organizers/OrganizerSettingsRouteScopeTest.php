<?php

namespace Tests\Feature\Http\Actions\Organizers;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsAsAccountUsers;
use Tests\TestCase;

class OrganizerSettingsRouteScopeTest extends TestCase
{
    use ActsAsAccountUsers;
    use DatabaseTransactions;

    public function test_ids_in_the_payload_cannot_target_another_accounts_organizer(): void
    {
        [$owner, $accountId] = $this->createAccountOwner();
        $organizerId = $this->createOrganizerWithSettings($accountId);
        [, $otherAccountId] = $this->createAccountOwner();
        $otherOrganizerId = $this->createOrganizerWithSettings($otherAccountId);
        DB::table('organizer_settings')->where('organizer_id', $otherOrganizerId)->update(['homepage_password' => 'other-secret']);

        foreach (['organizer_id' => 'account_id', 'organizerId' => 'accountId'] as $organizerKey => $accountKey) {
            $response = $this->patchJson("/organizers/$organizerId/settings", [
                $organizerKey => $otherOrganizerId,
                $accountKey => (string) $otherAccountId,
                'seo_title' => "Changed via $organizerKey",
            ], $this->headersFor($owner, $accountId));

            $response->assertOk()->assertJsonPath('data.organizer_id', $organizerId);
            $this->assertNotSame('other-secret', $response->json('data.homepage_password'));
        }

        $this->assertSame('Changed via organizerId', DB::table('organizer_settings')->where('organizer_id', $organizerId)->value('seo_title'));
        $this->assertNull(DB::table('organizer_settings')->where('organizer_id', $otherOrganizerId)->value('seo_title'));
    }

    public function test_restricted_member_cannot_reach_a_sibling_organizer_through_the_payload(): void
    {
        [, $accountId] = $this->createAccountOwner();
        $grantedOrganizerId = $this->createOrganizerWithSettings($accountId);
        $siblingOrganizerId = $this->createOrganizerWithSettings($accountId);
        $member = $this->addRestrictedAccountUser($accountId, organizerIds: [$grantedOrganizerId]);

        $this->patchJson("/organizers/$grantedOrganizerId/settings", [
            'organizer_id' => $siblingOrganizerId,
            'seo_title' => 'Sibling edit',
        ], $this->headersFor($member, $accountId));

        $this->assertNull(DB::table('organizer_settings')->where('organizer_id', $siblingOrganizerId)->value('seo_title'));
    }

    private function createOrganizerWithSettings(int $accountId): int
    {
        $organizerId = $this->createOrganizer($accountId);
        DB::table('organizer_settings')->insert([
            'organizer_id' => $organizerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $organizerId;
    }
}
