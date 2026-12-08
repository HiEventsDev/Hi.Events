<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\EventCategory;

use HiEvents\DomainObjects\EventCategoryDomainObject;
use HiEvents\DomainObjects\Generated\EventCategoryDomainObjectAbstract;
use HiEvents\Repository\Interfaces\EventCategoryRepositoryInterface;
use HiEvents\Services\Application\Handlers\EventCategory\DTO\UpsertEventCategoryDTO;

class CreateEventCategoryHandler
{
    public function __construct(
        private readonly EventCategoryRepositoryInterface $eventCategoryRepository,
    ) {}

    public function handle(UpsertEventCategoryDTO $dto): EventCategoryDomainObject
    {
        return $this->eventCategoryRepository->create([
            EventCategoryDomainObjectAbstract::KEY => $dto->key,
            EventCategoryDomainObjectAbstract::NAME => $dto->name,
            EventCategoryDomainObjectAbstract::EMOJI => $dto->emoji,
            EventCategoryDomainObjectAbstract::TERMINOLOGY => $dto->terminology,
            EventCategoryDomainObjectAbstract::SORT_ORDER => $dto->sortOrder ?? $this->eventCategoryRepository->getNextSortOrder(),
            EventCategoryDomainObjectAbstract::IS_ACTIVE => $dto->isActive,
        ]);
    }
}
