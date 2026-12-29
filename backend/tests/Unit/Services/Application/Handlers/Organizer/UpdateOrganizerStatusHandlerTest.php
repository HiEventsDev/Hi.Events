<?php

namespace Tests\Unit\Services\Application\Handlers\Organizer;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\Status\OrganizerStatus;
use HiEvents\Exceptions\CannotDeleteEntityException;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Application\Handlers\Organizer\DTO\UpdateOrganizerStatusDTO;
use HiEvents\Services\Application\Handlers\Organizer\UpdateOrganizerStatusHandler;
use HiEvents\Services\Domain\Event\EventSpamCheckDispatchService;
use Illuminate\Database\DatabaseManager;
use Mockery as m;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class UpdateOrganizerStatusHandlerTest extends TestCase
{
    private OrganizerRepositoryInterface $organizerRepository;

    private AccountRepositoryInterface $accountRepository;

    private EventRepositoryInterface $eventRepository;

    private EventSpamCheckDispatchService $eventSpamCheckDispatchService;

    private UpdateOrganizerStatusHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organizerRepository = m::mock(OrganizerRepositoryInterface::class);
        $this->accountRepository = m::mock(AccountRepositoryInterface::class);
        $this->eventRepository = m::mock(EventRepositoryInterface::class);
        $this->eventSpamCheckDispatchService = m::mock(EventSpamCheckDispatchService::class);
        $logger = m::mock(LoggerInterface::class);
        $databaseManager = m::mock(DatabaseManager::class);

        $databaseManager->shouldReceive('transaction')
            ->andReturnUsing(fn ($callback) => $callback());

        $logger->shouldReceive('info')->byDefault();

        $this->handler = new UpdateOrganizerStatusHandler(
            $this->organizerRepository,
            $this->accountRepository,
            $this->eventRepository,
            $logger,
            $databaseManager,
            $this->eventSpamCheckDispatchService,
        );
    }

    public function test_archive_last_active_organizer_fails(): void
    {
        $account = m::mock(AccountDomainObject::class);
        $account->shouldReceive('getAccountVerifiedAt')->andReturn('2024-01-01');

        $this->accountRepository->shouldReceive('findById')
            ->with(10)
            ->andReturn($account);

        $this->organizerRepository->shouldReceive('countWhere')
            ->with([
                'account_id' => 10,
                ['status', '!=', OrganizerStatus::ARCHIVED->name],
            ])
            ->andReturn(1);

        $dto = new UpdateOrganizerStatusDTO(
            status: OrganizerStatus::ARCHIVED->name,
            organizerId: 1,
            accountId: 10,
        );

        $this->expectException(CannotDeleteEntityException::class);

        $this->handler->handle($dto);
    }

    public function test_archive_organizer_succeeds_when_other_active_organizers_exist(): void
    {
        $account = m::mock(AccountDomainObject::class);
        $account->shouldReceive('getAccountVerifiedAt')->andReturn('2024-01-01');

        $this->accountRepository->shouldReceive('findById')
            ->with(10)
            ->andReturn($account);

        $this->organizerRepository->shouldReceive('countWhere')
            ->with([
                'account_id' => 10,
                ['status', '!=', OrganizerStatus::ARCHIVED->name],
            ])
            ->andReturn(3);

        $this->organizerRepository->shouldReceive('updateWhere')
            ->once()
            ->with(
                m::on(fn ($attrs): bool => $attrs['status'] === OrganizerStatus::ARCHIVED->name),
                m::on(fn ($where): bool => $where['id'] === 1 && $where['account_id'] === 10),
            )
            ->andReturn(1);

        $this->eventRepository->shouldReceive('updateWhere')
            ->once()
            ->andReturn(1);

        $updatedOrganizer = m::mock(OrganizerDomainObject::class);
        $this->organizerRepository->shouldReceive('findFirstWhere')
            ->with(['id' => 1, 'account_id' => 10])
            ->andReturn($updatedOrganizer);

        $dto = new UpdateOrganizerStatusDTO(
            status: OrganizerStatus::ARCHIVED->name,
            organizerId: 1,
            accountId: 10,
        );

        $this->eventSpamCheckDispatchService->shouldNotReceive('dispatchForOrganizer');

        $result = $this->handler->handle($dto);

        $this->assertSame($updatedOrganizer, $result);
    }

    public function test_publishing_an_organizer_dispatches_the_spam_check(): void
    {
        $this->expectNotToPerformAssertions();

        $account = m::mock(AccountDomainObject::class);
        $account->shouldReceive('getAccountVerifiedAt')->andReturn('2024-01-01');
        $this->accountRepository->shouldReceive('findById')->with(10)->andReturn($account);

        $this->organizerRepository->shouldReceive('updateWhere')
            ->once()
            ->with(['status' => OrganizerStatus::LIVE->name], ['id' => 1, 'account_id' => 10])
            ->andReturn(1);
        $this->organizerRepository->shouldReceive('findFirstWhere')->andReturn(m::mock(OrganizerDomainObject::class));

        $this->eventSpamCheckDispatchService->shouldReceive('dispatchForOrganizer')->once()->with(1);

        $this->handler->handle(new UpdateOrganizerStatusDTO(
            status: OrganizerStatus::LIVE->name,
            organizerId: 1,
            accountId: 10,
        ));
    }

    protected function tearDown(): void
    {
        m::close();
        parent::tearDown();
    }
}
