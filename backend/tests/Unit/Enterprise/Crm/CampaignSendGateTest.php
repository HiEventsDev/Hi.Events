<?php

declare(strict_types=1);

namespace Tests\Unit\Enterprise\Crm;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\AccountMessagingTierDomainObject;
use HiEvents\DomainObjects\CrmCampaignDomainObject;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmCampaignRepositoryInterface;
use HiEvents\Enterprise\Crm\Repository\Interfaces\CrmContactRepositoryInterface;
use HiEvents\Enterprise\Crm\Services\Domain\Campaign\CampaignSendGate;
use HiEvents\Enterprise\Crm\Services\Domain\Campaign\Review\CampaignAiReviewService;
use HiEvents\Enterprise\Crm\Services\Domain\Campaign\Review\CampaignSupportInbox;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Services\Domain\Message\MessagingEligibilityService;
use Illuminate\Config\Repository;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CampaignSendGateTest extends TestCase
{
    private const int ACCOUNT_ID = 7;

    private const int ORGANIZER_ID = 11;

    public static function decisions(): array
    {
        return [
            'self-hosted untrusted account sends straight away' => [false, false, 'Untrusted', false, true, false, null],
            'check off: established account sends straight away' => [true, false, 'Trusted', true, false, false, null],
            'check off: untrusted account is reviewed' => [true, false, 'Untrusted', true, false, true, CampaignSendGate::REVIEW_REASON_UNTRUSTED_ACCOUNT],
            'check off: first campaign is reviewed' => [true, false, 'Trusted', false, false, true, CampaignSendGate::REVIEW_REASON_FIRST_CAMPAIGN],
            'check off: recent import is reviewed' => [true, false, 'Trusted', true, true, true, CampaignSendGate::REVIEW_REASON_RECENT_IMPORT],
            'check on: established account is checked routinely' => [true, true, 'Premium', true, false, true, CampaignSendGate::REVIEW_REASON_ROUTINE_CHECK],
            'check on: untrusted account keeps its reason' => [true, true, 'Untrusted', true, false, true, CampaignSendGate::REVIEW_REASON_UNTRUSTED_ACCOUNT],
            'check on: first campaign keeps its reason' => [true, true, 'Trusted', false, false, true, CampaignSendGate::REVIEW_REASON_FIRST_CAMPAIGN],
            'check on: recent import keeps its reason' => [true, true, 'Trusted', true, true, true, CampaignSendGate::REVIEW_REASON_RECENT_IMPORT],
        ];
    }

    #[DataProvider('decisions')]
    public function test_it_decides_which_campaigns_are_reviewed(
        bool $isSaas,
        bool $isAiReviewEnabled,
        string $tierName,
        bool $hasSentBefore,
        bool $reachesUnreviewedImports,
        bool $expectedRequiresReview,
        ?string $expectedReason,
    ): void {
        $accountRepository = Mockery::mock(AccountRepositoryInterface::class);
        $accountRepository->shouldReceive('findById')->with(self::ACCOUNT_ID)->andReturn(
            (new AccountDomainObject)
                ->setId(self::ACCOUNT_ID)
                ->setAccountVerifiedAt(now()->subYear()->toDateTimeString())
                ->setIsManuallyVerified(true)
                ->setAccountMessagingTierId(3),
        );

        $eligibilityService = Mockery::mock(MessagingEligibilityService::class);
        $eligibilityService->shouldReceive('getAccountMessagingTier')->with(3)->andReturn(
            (new AccountMessagingTierDomainObject)
                ->setName($tierName)
                ->setMaxMessagesPer24h(100)
                ->setMaxRecipientsPerMessage(5000),
        );
        $eligibilityService->shouldReceive('checkTierLimits')->andReturnNull();

        $campaignRepository = Mockery::mock(CrmCampaignRepositoryInterface::class);
        $campaignRepository->shouldReceive('countManualStartedSince')->andReturn(0);
        $campaignRepository->shouldReceive('hasSentCampaign')->with(self::ACCOUNT_ID)->andReturn($hasSentBefore);

        $contactRepository = Mockery::mock(CrmContactRepositoryInterface::class);
        $contactRepository->shouldReceive('hasUnreviewedImportOptIns')->with(self::ORGANIZER_ID, null)->andReturn($reachesUnreviewedImports);

        $aiReviewService = Mockery::mock(CampaignAiReviewService::class);
        $aiReviewService->shouldReceive('isEnabled')->andReturn($isAiReviewEnabled);

        $config = new Repository(['app' => ['saas_mode_enabled' => $isSaas, 'platform_support_email' => 'help@platform.test']]);

        $gate = new CampaignSendGate(
            $accountRepository,
            $campaignRepository,
            $contactRepository,
            $eligibilityService,
            $config,
            new CampaignSupportInbox($config),
            $aiReviewService,
        );

        $decision = $gate->evaluate(
            (new CrmCampaignDomainObject)
                ->setId(21)
                ->setAccountId(self::ACCOUNT_ID)
                ->setOrganizerId(self::ORGANIZER_ID)
                ->setBody('<p>Doors at 7.</p>'),
            40,
            null,
        );

        $this->assertSame($expectedRequiresReview, $decision->requires_review);
        $this->assertSame($expectedReason, $decision->review_reason);
    }
}
