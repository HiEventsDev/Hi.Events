<?php

namespace HiEvents\Repository\Interfaces;

use HiEvents\DomainObjects\OrganizerSpamCheckDomainObject;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * @extends RepositoryInterface<OrganizerSpamCheckDomainObject>
 */
interface OrganizerSpamCheckRepositoryInterface extends RepositoryInterface
{
    public function getFlaggedOrganizersForAdmin(int $perPage): LengthAwarePaginator;
}
