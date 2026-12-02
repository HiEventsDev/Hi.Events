<?php

namespace Tests\Feature\Http\Actions\Accounts;

use HiEvents\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\ActsAsAccountUsers;
use Tests\Concerns\ManagesLicence;
use Tests\TestCase;

class GetAccountActionTest extends TestCase
{
    use ActsAsAccountUsers;
    use DatabaseTransactions;
    use ManagesLicence;

    private User $owner;

    private int $accountId;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->accountId] = $this->createAccountOwner();
    }

    public function test_reports_hi_events_cloud_under_the_cloud_licence(): void
    {
        $this->useCloudLicence();

        $this->getJson("/accounts/{$this->accountId}", $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data.is_hi_events_cloud', true);
    }

    public function test_does_not_report_hi_events_cloud_under_another_licence(): void
    {
        $this->useLicence(expiresAt: '2099-12-31', env: config('app.env'));

        $this->getJson("/accounts/{$this->accountId}", $this->headersFor($this->owner, $this->accountId))
            ->assertOk()
            ->assertJsonPath('data.is_hi_events_cloud', false);
    }
}
