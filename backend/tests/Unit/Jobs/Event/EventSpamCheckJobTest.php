<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs\Event;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSpamCheckDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\Status\EventSpamCheckStatus;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Jobs\Event\EventSpamCheckJob;
use HiEvents\Mail\Admin\EventFlaggedAsSpamMail;
use HiEvents\Mail\Event\EventPendingManualReviewMail;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\EventSpamCheckRepositoryInterface;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckContentDTO;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckResultDTO;
use HiEvents\Services\Domain\Event\EventSpamCheckContentService;
use HiEvents\Services\Domain\Event\EventSpamCheckService;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Database\DatabaseManager;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class EventSpamCheckJobTest extends TestCase
{
    private const CONTENT_HASH = 'matching-hash';

    private EventRepositoryInterface|MockInterface $eventRepository;

    private EventSpamCheckRepositoryInterface|MockInterface $eventSpamCheckRepository;

    private AccountRepositoryInterface|MockInterface $accountRepository;

    private EventSpamCheckService|MockInterface $eventSpamCheckService;

    private EventSpamCheckContentService|MockInterface $eventSpamCheckContentService;

    private Mailer|MockInterface $mailer;

    private DatabaseManager|MockInterface $databaseManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->eventRepository = Mockery::mock(EventRepositoryInterface::class);
        $this->eventRepository->shouldReceive('loadRelation')->andReturnSelf();
        $this->eventSpamCheckRepository = Mockery::mock(EventSpamCheckRepositoryInterface::class);
        $this->accountRepository = Mockery::mock(AccountRepositoryInterface::class);
        $this->eventSpamCheckService = Mockery::mock(EventSpamCheckService::class);
        $this->eventSpamCheckContentService = Mockery::mock(EventSpamCheckContentService::class);
        $this->eventSpamCheckContentService->shouldReceive('buildForEvent')->andReturn(
            new EventSpamCheckContentDTO(title: 'Event Title', description: 'Event description'),
        );
        $this->mailer = Mockery::mock(Mailer::class);
        $this->databaseManager = Mockery::mock(DatabaseManager::class);
        $this->databaseManager->shouldReceive('transaction')->andReturnUsing(fn ($cb) => $cb());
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
        $this->eventRepository->shouldNotReceive('findFirstWhere');

        $this->runJob();
    }

    public function test_skips_when_event_not_found(): void
    {
        $this->expectNotToPerformAssertions();

        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnTrue();
        $this->eventSpamCheckContentService->shouldReceive('loadEvent')->andReturnNull();
        $this->eventSpamCheckService->shouldNotReceive('checkContent');

        $this->runJob();
    }

    public function test_skips_when_event_is_neither_live_nor_archived(): void
    {
        $this->expectNotToPerformAssertions();

        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnTrue();
        $this->eventSpamCheckContentService->shouldReceive('loadEvent')->andReturn(
            $this->makeEvent(EventStatus::DRAFT->name),
        );
        $this->eventSpamCheckService->shouldNotReceive('checkContent');

        $this->runJob();
    }

    public function test_skips_llm_call_for_previously_vetted_content(): void
    {
        $this->expectNotToPerformAssertions();

        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnTrue();
        $this->eventSpamCheckContentService->shouldReceive('loadEvent')->andReturn(
            $this->makeEvent(EventStatus::LIVE->name),
        );
        $this->eventSpamCheckService->shouldReceive('hashContent')->andReturn(self::CONTENT_HASH);
        $this->eventSpamCheckRepository->shouldReceive('findFirstWhere')->andReturn(
            (new EventSpamCheckDomainObject)->setStatus(EventSpamCheckStatus::APPROVED->name),
        );
        $this->eventSpamCheckService->shouldNotReceive('checkContent');

        $this->runJob();
    }

    public function test_stores_clean_result_without_demoting_event(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeCheckableEvent();
        $this->eventSpamCheckService->shouldReceive('checkContent')->andReturn(
            $this->makeResult(isSpam: false),
        );

        $this->eventSpamCheckRepository
            ->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($attrs): bool => $attrs['status'] === EventSpamCheckStatus::CLEAN->name));

        $this->eventRepository->shouldNotReceive('updateWhere');
        $this->mailer->shouldNotReceive('to');

        $this->runJob();
    }

    public function test_flags_spam_demotes_event_and_sends_both_mails(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeCheckableEvent();
        $this->eventSpamCheckService->shouldReceive('checkContent')->andReturn(
            $this->makeResult(isSpam: true),
        );

        $this->expectDemotionFrom(EventStatus::LIVE->name);
        $this->accountRepository->shouldReceive('findByEventId')->andReturn($this->makeAccount());

        $this->expectMail('owner@example.com', EventPendingManualReviewMail::class);
        $this->expectMail('support@example.com', EventFlaggedAsSpamMail::class);

        $this->runJob();
    }

    public function test_flags_spam_on_an_archived_event_and_demotes_it_from_archived(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeCheckableEvent(status: EventStatus::ARCHIVED->name);
        $this->eventSpamCheckService->shouldReceive('checkContent')->andReturn(
            $this->makeResult(isSpam: true),
        );

        $this->expectDemotionFrom(EventStatus::ARCHIVED->name);
        $this->accountRepository->shouldReceive('findByEventId')->andReturn($this->makeAccount());

        $this->expectMail('owner@example.com', EventPendingManualReviewMail::class);
        $this->expectMail('support@example.com', EventFlaggedAsSpamMail::class);

        $this->runJob();
    }

    public function test_admin_approved_event_stays_live_and_only_support_is_alerted(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangePreviouslyApprovedEvent(existingCheckForHash: null);
        $this->eventSpamCheckService->shouldReceive('checkContent')->once()->andReturn(
            $this->makeResult(isSpam: true),
        );

        $this->eventRepository->shouldNotReceive('updateWhere');
        $this->eventSpamCheckRepository
            ->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($attrs): bool => $attrs['status'] === EventSpamCheckStatus::FLAGGED->name));
        $this->accountRepository->shouldReceive('findByEventId')->andReturn(new AccountDomainObject);

        $this->expectMail('support@example.com', EventFlaggedAsSpamMail::class);

        $this->runJob();
    }

    public function test_admin_approved_event_is_not_rechecked_for_already_flagged_content(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangePreviouslyApprovedEvent(
            existingCheckForHash: (new EventSpamCheckDomainObject)->setStatus(EventSpamCheckStatus::FLAGGED->name),
        );
        $this->eventSpamCheckService->shouldNotReceive('checkContent');
        $this->mailer->shouldNotReceive('to');

        $this->runJob();
    }

    public function test_lost_demotion_race_skips_row_and_mails(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeCheckableEvent();
        $this->eventSpamCheckService->shouldReceive('checkContent')->andReturn(
            $this->makeResult(isSpam: true),
        );

        $this->eventRepository->shouldReceive('updateWhere')->once()->andReturn(0);
        $this->eventSpamCheckRepository->shouldNotReceive('create');
        $this->mailer->shouldNotReceive('to');

        $this->runJob();
    }

    public function test_sends_only_the_account_mail_when_support_email_unset(): void
    {
        $this->expectNotToPerformAssertions();

        $this->arrangeCheckableEvent(supportEmail: null);
        $this->eventSpamCheckService->shouldReceive('checkContent')->andReturn(
            $this->makeResult(isSpam: true),
        );

        $this->eventRepository->shouldReceive('updateWhere')->once()->andReturn(1);
        $this->eventSpamCheckRepository->shouldReceive('create')->once();
        $this->accountRepository->shouldReceive('findByEventId')->andReturn($this->makeAccount());

        $this->expectMail('owner@example.com', EventPendingManualReviewMail::class);

        $this->runJob();
    }

    private function arrangeCheckableEvent(
        ?string $supportEmail = 'support@example.com',
        string $status = EventStatus::LIVE->name,
    ): void {
        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnTrue();
        $this->eventSpamCheckContentService->shouldReceive('loadEvent')->andReturn(
            $this->makeEvent($status),
        );
        $this->eventSpamCheckService->shouldReceive('hashContent')->andReturn(self::CONTENT_HASH);
        $this->eventSpamCheckRepository->shouldReceive('findFirstWhere')->andReturnNull();
        $this->supportEmail = $supportEmail;
    }

    private function arrangePreviouslyApprovedEvent(?EventSpamCheckDomainObject $existingCheckForHash): void
    {
        $this->eventSpamCheckService->shouldReceive('isEnabled')->andReturnTrue();
        $this->eventSpamCheckContentService->shouldReceive('loadEvent')->andReturn(
            $this->makeEvent(EventStatus::LIVE->name),
        );
        $this->eventSpamCheckService->shouldReceive('hashContent')->andReturn(self::CONTENT_HASH);
        $this->eventSpamCheckRepository
            ->shouldReceive('findFirstWhere')
            ->with(['event_id' => 1, 'content_hash' => self::CONTENT_HASH])
            ->andReturn($existingCheckForHash);
        $this->eventSpamCheckRepository
            ->shouldReceive('findFirstWhere')
            ->with(['event_id' => 1, 'status' => EventSpamCheckStatus::APPROVED->name])
            ->andReturn((new EventSpamCheckDomainObject)->setStatus(EventSpamCheckStatus::APPROVED->name));
    }

    private ?string $supportEmail = 'support@example.com';

    private function runJob(): void
    {
        $job = new EventSpamCheckJob(1);

        $job->handle(
            $this->eventRepository,
            $this->eventSpamCheckRepository,
            $this->accountRepository,
            $this->eventSpamCheckService,
            $this->eventSpamCheckContentService,
            $this->mailer,
            new Repository(['app' => ['platform_support_email' => $this->supportEmail]]),
            $this->databaseManager,
        );
    }

    private function makeEvent(string $status): EventDomainObject
    {
        return (new EventDomainObject)
            ->setId(1)
            ->setStatus($status)
            ->setTitle('Event Title')
            ->setDescription('Event description')
            ->setOrganizer((new OrganizerDomainObject)->setEmail('organizer@example.com'));
    }

    private function expectDemotionFrom(string $status): void
    {
        $this->eventRepository
            ->shouldReceive('updateWhere')
            ->once()
            ->with(
                ['status' => EventStatus::PENDING_MANUAL_REVIEW->name],
                ['id' => 1, 'status' => $status],
            )
            ->andReturn(1);

        $this->eventSpamCheckRepository
            ->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($attrs): bool => $attrs['status'] === EventSpamCheckStatus::FLAGGED->name
                && $attrs['previous_event_status'] === $status));
    }

    private function makeAccount(): AccountDomainObject
    {
        return (new AccountDomainObject)->setId(9)->setEmail('owner@example.com');
    }

    private function makeResult(bool $isSpam): EventSpamCheckResultDTO
    {
        return new EventSpamCheckResultDTO(
            isSpam: $isSpam,
            confidence: $isSpam ? 0.95 : 0.1,
            reasons: $isSpam ? ['Scam content'] : [],
            model: 'claude-haiku-4-5',
        );
    }

    private function expectMail(string $recipient, string $mailableClass): void
    {
        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->once()
            ->with(Mockery::type($mailableClass));

        $this->mailer->shouldReceive('to')->once()->with($recipient)->andReturn($pendingMail);
    }
}
