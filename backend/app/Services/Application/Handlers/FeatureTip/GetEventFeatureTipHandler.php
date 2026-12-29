<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\FeatureTip;

use Carbon\Carbon;
use HiEvents\DomainObjects\Enums\FeatureTip;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\FeatureTipDismissalDomainObject;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\AccountRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\FeatureTipDismissalRepositoryInterface;
use HiEvents\Repository\Interfaces\UserRepositoryInterface;
use HiEvents\Services\Application\Handlers\FeatureTip\DTO\GetEventFeatureTipDTO;
use HiEvents\Services\Domain\FeatureTip\DTO\FeatureTipDTO;
use HiEvents\Services\Domain\FeatureTip\FeatureTipSelectionService;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Collection;

class GetEventFeatureTipHandler
{
    private const DAYS_BETWEEN_TIPS = 3;

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly UserRepositoryInterface $userRepository,
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly FeatureTipDismissalRepositoryInterface $dismissalRepository,
        private readonly FeatureTipSelectionService $selectionService,
    ) {}

    public function handle(GetEventFeatureTipDTO $dto): ?FeatureTipDTO
    {
        if (! $this->config->get('app.saas_mode_enabled')) {
            return null;
        }

        if ($this->userRepository->findById($dto->userId)->getFeatureTipsHiddenAt() !== null) {
            return null;
        }

        /** @var Collection<int, FeatureTipDismissalDomainObject> $dismissals */
        $dismissals = $this->dismissalRepository->findWhere(['user_id' => $dto->userId]);

        if ($this->isCoolingDown($dismissals)) {
            return null;
        }

        /** @var EventDomainObject|null $event */
        $event = $this->eventRepository
            ->loadRelation(new Relationship(EventSettingDomainObject::class))
            ->findFirstWhere([
                'id' => $dto->eventId,
                'account_id' => $dto->accountId,
            ]);

        if ($event === null || $event->getStatus() !== EventStatus::LIVE->name) {
            return null;
        }

        return $this->selectionService->selectForEvent(
            event: $event,
            account: $this->accountRepository->findById($dto->accountId),
            access: $dto->access,
            dismissedTips: $dismissals
                ->map(static fn (FeatureTipDismissalDomainObject $dismissal) => FeatureTip::tryFrom($dismissal->getTip()))
                ->filter()
                ->values()
                ->all(),
        );
    }

    /**
     * @param  Collection<int, FeatureTipDismissalDomainObject>  $dismissals
     */
    private function isCoolingDown(Collection $dismissals): bool
    {
        $cutoff = Carbon::now()->subDays(self::DAYS_BETWEEN_TIPS);

        return $dismissals->contains(
            static fn (FeatureTipDismissalDomainObject $dismissal): bool => Carbon::parse($dismissal->getCreatedAt())->greaterThan($cutoff)
        );
    }
}
