<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\FeatureTip;

use HiEvents\Repository\Interfaces\FeatureTipDismissalRepositoryInterface;
use HiEvents\Services\Application\Handlers\FeatureTip\DTO\DismissFeatureTipDTO;

class DismissFeatureTipHandler
{
    public function __construct(
        private readonly FeatureTipDismissalRepositoryInterface $dismissalRepository,
    ) {}

    public function handle(DismissFeatureTipDTO $dto): void
    {
        $this->dismissalRepository->dismiss($dto->userId, $dto->tip);
    }
}
