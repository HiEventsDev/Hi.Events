<?php

namespace HiEvents\Resources\Admin;

use HiEvents\DomainObjects\OrganizerSpamCheckDomainObject;
use HiEvents\Resources\BaseResource;
use Illuminate\Http\Request;

/**
 * @mixin OrganizerSpamCheckDomainObject
 */
class AdminSpamOrganizerResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        $organizer = $this->getOrganizer();

        return [
            'id' => $this->getId(),
            'organizer_id' => $this->getOrganizerId(),
            'organizer_name' => $organizer?->getName(),
            'account_name' => $organizer?->getAccount()?->getName(),
            'account_email' => $organizer?->getAccount()?->getEmail(),
            'account_id' => $organizer?->getAccountId(),
            'verdict' => (object) ($this->getVerdict() ?? []),
            'checked_at' => $this->getCheckedAt(),
        ];
    }
}
