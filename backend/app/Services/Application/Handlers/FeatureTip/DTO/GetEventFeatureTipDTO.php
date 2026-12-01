<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\FeatureTip\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;
use HiEvents\Services\Domain\Auth\Access\AccountUserAccess;

class GetEventFeatureTipDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $eventId,
        public readonly int $accountId,
        public readonly int $userId,
        public readonly AccountUserAccess $access,
    ) {}
}
