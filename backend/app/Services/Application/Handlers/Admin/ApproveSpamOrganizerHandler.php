<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Admin;

use HiEvents\DomainObjects\Status\EventSpamCheckStatus;
use HiEvents\DomainObjects\Status\OrganizerStatus;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSpamCheckRepositoryInterface;
use HiEvents\Services\Domain\Event\EventSpamCheckService;
use HiEvents\Services\Domain\Organizer\OrganizerSpamCheckContentService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApproveSpamOrganizerHandler
{
    public function __construct(
        private readonly OrganizerRepositoryInterface $organizerRepository,
        private readonly OrganizerSpamCheckRepositoryInterface $organizerSpamCheckRepository,
        private readonly EventSpamCheckService $eventSpamCheckService,
        private readonly OrganizerSpamCheckContentService $organizerSpamCheckContentService,
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly DatabaseManager $databaseManager,
    ) {}

    /**
     * @throws Throwable
     */
    public function handle(int $organizerId, int $reviewedByUserId): void
    {
        $this->databaseManager->transaction(function () use ($organizerId, $reviewedByUserId): void {
            $this->approveOrganizer($organizerId, $reviewedByUserId);
        });
    }

    /**
     * @throws ResourceNotFoundException|ValidationException
     */
    private function approveOrganizer(int $organizerId, int $reviewedByUserId): void
    {
        $flaggedCheck = $this->organizerSpamCheckRepository->findFirstWhere([
            'organizer_id' => $organizerId,
            'status' => EventSpamCheckStatus::FLAGGED->name,
        ]);

        $organizer = $this->organizerSpamCheckContentService->loadOrganizer($organizerId);

        $isAccountSuspended = $organizer !== null
            && $this->accountRepository->findById($organizer->getAccountId())->getSuspendedAt() !== null;

        if ($flaggedCheck === null || $organizer === null || $isAccountSuspended) {
            throw new ResourceNotFoundException(__('No flagged spam check found for this organizer'));
        }

        $updated = $this->organizerRepository->updateWhere(
            attributes: ['status' => OrganizerStatus::LIVE->name],
            where: [
                'id' => $organizerId,
                'status' => OrganizerStatus::DRAFT->name,
            ],
        );

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'status' => [__('Organizer page must be unpublished to be approved')],
            ]);
        }

        $this->organizerSpamCheckRepository->updateWhere(
            attributes: [
                'status' => EventSpamCheckStatus::APPROVED->name,
                'content_hash' => $this->eventSpamCheckService->hashContent(
                    $this->organizerSpamCheckContentService->buildForOrganizer($organizer),
                ),
                'reviewed_by_user_id' => $reviewedByUserId,
                'reviewed_at' => now(),
            ],
            where: [
                'organizer_id' => $organizerId,
                'status' => EventSpamCheckStatus::FLAGGED->name,
            ],
        );
    }
}
