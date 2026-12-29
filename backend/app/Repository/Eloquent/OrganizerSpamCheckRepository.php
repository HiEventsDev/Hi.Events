<?php

namespace HiEvents\Repository\Eloquent;

use HiEvents\DomainObjects\AccountDomainObject;
use HiEvents\DomainObjects\Generated\OrganizerSpamCheckDomainObjectAbstract;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\OrganizerSpamCheckDomainObject;
use HiEvents\DomainObjects\Status\EventSpamCheckStatus;
use HiEvents\DomainObjects\Status\OrganizerStatus;
use HiEvents\Models\OrganizerSpamCheck;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\OrganizerSpamCheckRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * @extends BaseRepository<OrganizerSpamCheckDomainObject>
 */
class OrganizerSpamCheckRepository extends BaseRepository implements OrganizerSpamCheckRepositoryInterface
{
    protected function getModel(): string
    {
        return OrganizerSpamCheck::class;
    }

    public function getDomainObject(): string
    {
        return OrganizerSpamCheckDomainObject::class;
    }

    public function getFlaggedOrganizersForAdmin(int $perPage): LengthAwarePaginator
    {
        $this->model = $this->model
            ->where(OrganizerSpamCheckDomainObjectAbstract::STATUS, EventSpamCheckStatus::FLAGGED->name)
            ->whereHas('organizer', function ($query): void {
                $query
                    ->where('status', OrganizerStatus::DRAFT->name)
                    ->whereHas('account', fn ($accountQuery) => $accountQuery->whereNull('suspended_at'));
            })
            ->orderBy(OrganizerSpamCheckDomainObjectAbstract::CHECKED_AT, 'desc');

        $this->loadRelation(new Relationship(domainObject: OrganizerDomainObject::class, nested: [
            new Relationship(domainObject: AccountDomainObject::class, name: 'account'),
        ], name: 'organizer'));

        return $this->paginate($perPage);
    }
}
