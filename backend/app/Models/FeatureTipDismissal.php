<?php

namespace HiEvents\Models;

use HiEvents\DomainObjects\Generated\FeatureTipDismissalDomainObjectAbstract;

class FeatureTipDismissal extends BaseModel
{
    protected function getFillableFields(): array
    {
        return [
            FeatureTipDismissalDomainObjectAbstract::USER_ID,
            FeatureTipDismissalDomainObjectAbstract::TIP,
        ];
    }
}
