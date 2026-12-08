<?php

declare(strict_types=1);

namespace HiEvents\Resources\EventCategory;

use HiEvents\DomainObjects\EventCategoryDomainObject;
use HiEvents\Resources\BaseResource;
use Illuminate\Http\Request;

/**
 * @mixin EventCategoryDomainObject
 */
class EventCategoryResourcePublic extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->getKey(),
            'name' => $this->getName(),
            'emoji' => $this->getEmoji(),
            'terminology' => $this->getTerminology(),
        ];
    }
}
