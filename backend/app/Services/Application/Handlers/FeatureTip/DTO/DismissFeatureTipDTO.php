<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\FeatureTip\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;
use HiEvents\DomainObjects\Enums\FeatureTip;

class DismissFeatureTipDTO extends BaseDataObject
{
    public function __construct(
        public readonly int $userId,
        public readonly FeatureTip $tip,
    ) {}
}
