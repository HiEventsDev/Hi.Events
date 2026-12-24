<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs\Organizer;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\OrganizerSpamCheckDomainObject;
use HiEvents\DomainObjects\Status\EventSpamCheckStatus;
use HiEvents\DomainObjects\Status\OrganizerStatus;
use HiEvents\Jobs\Organizer\OrganizerSpamCheckJob;
use HiEvents\Mail\Admin\OrganizerProfileFlaggedAsSpamMail;
use HiEvents\Mail\Organizer\OrganizerProfilePendingReviewMail;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSpamCheckRepositoryInterface;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckContentDTO;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckResultDTO;
use HiEvents\Services\Domain\Event\EventSpamCheckService;
use HiEvents\Services\Domain\Organizer\OrganizerSpamCheckContentService;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Database\DatabaseManager;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class OrganizerSpamCheckJobTest extends TestCase
{
    private const int ORGANIZER_ID = 7;

    private const int ACCOUNT_ID = 3;

    private const string CONTENT_HASH = 'matching-hash';

    private OrganizerRepositoryInterface|MockInterface $organizerRepository;

    private OrganizerSpamCheckRepositoryInterface|MockInterface $organizerSpamCheckRepository;

    private AccountRepositoryInterface|MockInterface $accountRepository;

    private EventSpamCheckService|MockInterface $eventSpamCheckService;

    private OrganizerSpamCheckContentService|MockInterface $organizerSpamCheckContentService;

    private Mailer|MockInterface $mailer;

    private DatabaseManager|MockInterface $databaseManager;

    private ?string $supportEmail = 'support@example.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizerRepository = Mockery::mock(OrganizerRepositoryInterface::class);
        $this->organizerSpamCheckRepository = Mockery::mock(OrganizerSpamCheckRepositoryInterface::class);
        $this->accountRepository = Mockery::mock(AccountRepositoryInterface::class);
        $this->eventSpamCheckService = Mockery::mock(EventSpamCheckService::class);
        $this->organizerSpamCheckContentService = Mockery::mock(OrganizerSpamCheckContentService::class);
        $this->organizerSpamCheckContentService->shouldReceive('buildForOrganizer')->andReturn(
            new EventSpamCheckContentDTO(title: 'Organizer', description: 'About us'),
        );
        $this->mailer = Mockery::mock(Mailer::class);
        $this->databaseManager = Mockery::mock(DatabaseManager::class);
        $this->databaseManager->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_does_nothing_when_disabled(): void
    {
        $this->expectNotToPerformAssertions();

        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnFalse();
        $this->organizerSpamCheckContentService->shouldNotReceive('loadOrganizer');

        $this->runJob();
    }

    public function test_skips_an_organizer_that_is_not_live(): void
    {
        $this->expectNotToPerformAssertions();

        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnTrue();
        $this->organizerSpamCheckContentService->shouldReceive('loadOrganizer')->andReturn(
            $this->makeOrganizer(OrganizerStatus::DRAFT->name),
        );
        $this->eventSpamCheckService->shouldNotReceive('checkOrganizerProfile');

        $this->runJob();
    }

    public function test_skips_the_llm_call_for_content_already_vetted(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeLiveOrganizer(existingCheckStatus: EventSpamCheckStatus::APPROVED);
        $this->eventSpamCheckService->shouldNotReceive('checkOrganizerProfile');
        $this->organizerRepository->shouldNotReceive('updateWhere');

        $this->runJob();
    }

    public function test_republishing_flagged_content_is_unpublished_again_without_an_llm_call_or_mail(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeLiveOrganizer(existingCheckStatus: EventSpamCheckStatus::FLAGGED);
        $this->eventSpamCheckService->shouldNotReceive('checkOrganizerProfile');
        $this->organizerSpamCheckRepository->shouldNotReceive('create');
        $this->mailer->shouldNotReceive('to');

        $this->organizerRepository->shouldReceive('updateWhere')->once()->with(
            ['status' => OrganizerStatus::DRAFT->name],
            ['id' => self::ORGANIZER_ID, 'status' => OrganizerStatus::LIVE->name],
        )->andReturn(1);

        $this->runJob();
    }

    public function test_clean_profile_stays_live_and_clears_stale_flags(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeLiveOrganizer();
        $this->eventSpamCheckService->shouldReceive('checkOrganizerProfile')->andReturn($this->makeResult(isSpam: false));

        $this->organizerSpamCheckRepository->shouldReceive('deleteWhere')->once()->with([
            'organizer_id' => self::ORGANIZER_ID,
            'status' => EventSpamCheckStatus::FLAGGED->name,
        ]);
        $this->organizerSpamCheckRepository->shouldReceive('create')->once()->with(Mockery::on(
            fn (array $attributes) => $attributes['status'] === EventSpamCheckStatus::CLEAN->name
                && $attributes['organizer_id'] === self::ORGANIZER_ID
                && $attributes['content_hash'] === self::CONTENT_HASH,
        ));
        $this->organizerRepository->shouldNotReceive('updateWhere');
        $this->mailer->shouldNotReceive('to');

        $this->runJob();
    }

    public function test_spam_profile_is_unpublished_recorded_and_reported(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeLiveOrganizer();
        $this->eventSpamCheckService->shouldReceive('checkOrganizerProfile')->andReturn($this->makeResult(isSpam: true));

        $this->organizerRepository->shouldReceive('updateWhere')->once()->with(
            ['status' => OrganizerStatus::DRAFT->name],
            ['id' => self::ORGANIZER_ID, 'status' => OrganizerStatus::LIVE->name],
        )->andReturn(1);
        $this->organizerSpamCheckRepository->shouldReceive('deleteWhere')->once()->with([
            'organizer_id' => self::ORGANIZER_ID,
            'status' => EventSpamCheckStatus::FLAGGED->name,
        ]);
        $this->organizerSpamCheckRepository->shouldReceive('create')->once()->with(Mockery::on(
            fn (array $attributes) => $attributes['status'] === EventSpamCheckStatus::FLAGGED->name
                && $attributes['verdict']['reasons'] === ['SEO backlink spam'],
        ));
        $this->accountRepository->shouldReceive('findById')->with(self::ACCOUNT_ID)->andReturn(
            (new AccountDomainObject)->setId(self::ACCOUNT_ID)->setEmail('owner@example.com'),
        );

        $this->expectMail('owner@example.com', OrganizerProfilePendingReviewMail::class);
        $this->expectMail('support@example.com', OrganizerProfileFlaggedAsSpamMail::class);

        $this->runJob();
    }

    public function test_nothing_is_recorded_or_sent_when_the_organizer_was_unpublished_meanwhile(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeLiveOrganizer();
        $this->eventSpamCheckService->shouldReceive('checkOrganizerProfile')->andReturn($this->makeResult(isSpam: true));

        $this->organizerRepository->shouldReceive('updateWhere')->once()->andReturn(0);
        $this->organizerSpamCheckRepository->shouldNotReceive('create');
        $this->mailer->shouldNotReceive('to');

        $this->runJob();
    }

    public function test_support_mail_is_skipped_without_a_support_address(): void
    {
        $this->expectNotToPerformAssertions();

        $this->supportEmail = null;
        $this->arrangeLiveOrganizer();
        $this->eventSpamCheckService->shouldReceive('checkOrganizerProfile')->andReturn($this->makeResult(isSpam: true));

        $this->organizerRepository->shouldReceive('updateWhere')->andReturn(1);
        $this->organizerSpamCheckRepository->shouldReceive('deleteWhere')->once();
        $this->organizerSpamCheckRepository->shouldReceive('create')->once();
        $this->accountRepository->shouldReceive('findById')->andReturn(
            (new AccountDomainObject)->setId(self::ACCOUNT_ID)->setEmail('owner@example.com'),
        );

        $this->expectMail('owner@example.com', OrganizerProfilePendingReviewMail::class);

        $this->runJob();
    }

    private function arrangeLiveOrganizer(?EventSpamCheckStatus $existingCheckStatus = null): void
    {
        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnTrue();
        $this->organizerSpamCheckContentService->shouldReceive('loadOrganizer')->with(self::ORGANIZER_ID)->andReturn(
            $this->makeOrganizer(OrganizerStatus::LIVE->name),
        );
        $this->eventSpamCheckService->shouldReceive('hashContent')->andReturn(self::CONTENT_HASH);
        $this->organizerSpamCheckRepository->shouldReceive('findFirstWhere')->with([
            'organizer_id' => self::ORGANIZER_ID,
            'content_hash' => self::CONTENT_HASH,
        ])->andReturn(
            $existingCheckStatus === null
                ? null
                : (new OrganizerSpamCheckDomainObject)->setStatus($existingCheckStatus->name),
        );
    }

    private function expectMail(string $recipient, string $mailable): void
    {
        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')->once()->with(Mockery::type($mailable));
        $this->mailer->shouldReceive('to')->once()->with($recipient)->andReturn($pendingMail);
    }

    private function makeOrganizer(string $status): OrganizerDomainObject
    {
        return (new OrganizerDomainObject)
            ->setId(self::ORGANIZER_ID)
            ->setAccountId(self::ACCOUNT_ID)
            ->setName('Organizer')
            ->setStatus($status);
    }

    private function makeResult(bool $isSpam): EventSpamCheckResultDTO
    {
        return new EventSpamCheckResultDTO(
            isSpam: $isSpam,
            confidence: 0.95,
            reasons: $isSpam ? ['SEO backlink spam'] : [],
            model: 'claude-haiku-4-5',
        );
    }

    private function runJob(): void
    {
        (new OrganizerSpamCheckJob(self::ORGANIZER_ID))->handle(
            $this->organizerRepository,
            $this->organizerSpamCheckRepository,
            $this->accountRepository,
            $this->eventSpamCheckService,
            $this->organizerSpamCheckContentService,
            $this->mailer,
            new Repository(['app' => ['platform_support_email' => $this->supportEmail]]),
            $this->databaseManager,
        );
    }
}
