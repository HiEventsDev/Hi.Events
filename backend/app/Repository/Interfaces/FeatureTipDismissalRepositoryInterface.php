<?php

namespace HiEvents\Repository\Interfaces;

use HiEvents\DomainObjects\Enums\FeatureTip;
use HiEvents\DomainObjects\FeatureTipDismissalDomainObject;

/**
 * @extends RepositoryInterface<FeatureTipDismissalDomainObject>
 */
interface FeatureTipDismissalRepositoryInterface extends RepositoryInterface
{
    public function dismiss(int $userId, FeatureTip $tip): void;
}
