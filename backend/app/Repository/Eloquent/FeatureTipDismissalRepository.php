<?php

declare(strict_types=1);

namespace HiEvents\Repository\Eloquent;

use HiEvents\DomainObjects\Enums\FeatureTip;
use HiEvents\DomainObjects\FeatureTipDismissalDomainObject;
use HiEvents\Models\FeatureTipDismissal;
use HiEvents\Repository\Interfaces\FeatureTipDismissalRepositoryInterface;
use Illuminate\Support\Carbon;

/**
 * @extends BaseRepository<FeatureTipDismissalDomainObject>
 */
class FeatureTipDismissalRepository extends BaseRepository implements FeatureTipDismissalRepositoryInterface
{
    protected function getModel(): string
    {
        return FeatureTipDismissal::class;
    }

    public function getDomainObject(): string
    {
        return FeatureTipDismissalDomainObject::class;
    }

    public function dismiss(int $userId, FeatureTip $tip): void
    {
        $now = Carbon::now();

        $this->model->insertOrIgnore([
            'user_id' => $userId,
            'tip' => $tip->value,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
