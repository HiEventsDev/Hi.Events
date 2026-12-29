<?php

namespace HiEvents\Jobs\Organizer;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\Status\EventSpamCheckStatus;
use HiEvents\DomainObjects\Status\OrganizerStatus;
use HiEvents\Mail\Admin\OrganizerProfileFlaggedAsSpamMail;
use HiEvents\Mail\Organizer\OrganizerProfilePendingReviewMail;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerSpamCheckRepositoryInterface;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckResultDTO;
use HiEvents\Services\Domain\Event\EventSpamCheckService;
use HiEvents\Services\Domain\Organizer\OrganizerSpamCheckContentService;
use Illuminate\Bus\Queueable;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrganizerSpamCheckJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public int $uniqueFor = 600;

    public function __construct(
        private readonly int $organizerId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->organizerId;
    }

    /**
     * @throws Throwable
     */
    public function handle(
        OrganizerRepositoryInterface $organizerRepository,
        OrganizerSpamCheckRepositoryInterface $organizerSpamCheckRepository,
        AccountRepositoryInterface $accountRepository,
        EventSpamCheckService $eventSpamCheckService,
        OrganizerSpamCheckContentService $organizerSpamCheckContentService,
        Mailer $mailer,
        Repository $config,
        DatabaseManager $databaseManager,
    ): void {
        if (! $eventSpamCheckService->isEnabled()) {
            return;
        }

        $organizer = $organizerSpamCheckContentService->loadOrganizer($this->organizerId);

        if ($organizer === null || $organizer->getStatus() !== OrganizerStatus::LIVE->name) {
            return;
        }

        $content = $organizerSpamCheckContentService->buildForOrganizer($organizer);
        $contentHash = $eventSpamCheckService->hashContent($content);

        $existingCheck = $organizerSpamCheckRepository->findFirstWhere([
            'organizer_id' => $this->organizerId,
            'content_hash' => $contentHash,
        ]);

        if ($existingCheck !== null) {
            $isVetted = in_array(
                $existingCheck->getStatus(),
                [EventSpamCheckStatus::CLEAN->name, EventSpamCheckStatus::APPROVED->name],
                true,
            );

            if (! $isVetted) {
                $this->unpublish($organizerRepository);
            }

            return;
        }

        $result = $eventSpamCheckService->checkOrganizerProfile($content);

        if (! $result->isSpam) {
            $this->deleteFlaggedChecks($organizerSpamCheckRepository);
            $this->storeCheck($organizerSpamCheckRepository, $result, EventSpamCheckStatus::CLEAN, $contentHash);

            return;
        }

        $databaseManager->transaction(function () use (
            $organizerRepository,
            $organizerSpamCheckRepository,
            $accountRepository,
            $mailer,
            $config,
            $organizer,
            $result,
            $contentHash,
        ): void {
            if ($this->unpublish($organizerRepository) === 0) {
                return;
            }

            $this->deleteFlaggedChecks($organizerSpamCheckRepository);
            $this->storeCheck($organizerSpamCheckRepository, $result, EventSpamCheckStatus::FLAGGED, $contentHash);
            $this->notify($mailer, $config, $accountRepository, $organizer, $result);
        });
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Organizer spam check did not complete', [
            'organizerId' => $this->organizerId,
            'exception' => $exception->getMessage(),
        ]);
    }

    private function unpublish(OrganizerRepositoryInterface $organizerRepository): int
    {
        return $organizerRepository->updateWhere(
            attributes: ['status' => OrganizerStatus::DRAFT->name],
            where: [
                'id' => $this->organizerId,
                'status' => OrganizerStatus::LIVE->name,
            ],
        );
    }

    private function deleteFlaggedChecks(OrganizerSpamCheckRepositoryInterface $organizerSpamCheckRepository): void
    {
        $organizerSpamCheckRepository->deleteWhere([
            'organizer_id' => $this->organizerId,
            'status' => EventSpamCheckStatus::FLAGGED->name,
        ]);
    }

    private function notify(
        Mailer $mailer,
        Repository $config,
        AccountRepositoryInterface $accountRepository,
        OrganizerDomainObject $organizer,
        EventSpamCheckResultDTO $result,
    ): void {
        $account = $accountRepository->findById($organizer->getAccountId());

        if ($account->getEmail()) {
            $mailer->to($account->getEmail())->send(new OrganizerProfilePendingReviewMail($organizer));
        }

        $supportEmail = $config->get('app.platform_support_email');

        if ($supportEmail) {
            $mailer->to($supportEmail)->send(new OrganizerProfileFlaggedAsSpamMail(
                organizer: $organizer,
                account: $account,
                verdict: $result->toVerdictArray(),
            ));
        }
    }

    private function storeCheck(
        OrganizerSpamCheckRepositoryInterface $organizerSpamCheckRepository,
        EventSpamCheckResultDTO $result,
        EventSpamCheckStatus $status,
        string $contentHash,
    ): void {
        $organizerSpamCheckRepository->create([
            'organizer_id' => $this->organizerId,
            'status' => $status->name,
            'verdict' => $result->toVerdictArray(),
            'content_hash' => $contentHash,
            'checked_at' => now(),
        ]);
    }
}
