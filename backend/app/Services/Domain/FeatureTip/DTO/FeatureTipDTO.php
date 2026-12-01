<?php

declare(strict_types=1);

namespace HiEvents\Services\Domain\FeatureTip\DTO;

use HiEvents\DataTransferObjects\BaseDataObject;
use HiEvents\DomainObjects\Enums\FeatureTip;

class FeatureTipDTO extends BaseDataObject
{
    /**
     * @param  array<string, string|int|null>  $context
     */
    public function __construct(
        public readonly FeatureTip $tip,
        public readonly array $context = [],
    ) {}
}
