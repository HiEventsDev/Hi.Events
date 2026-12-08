<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\EventCategory;

use HiEvents\DomainObjects\EventCategoryDomainObject;
use HiEvents\DomainObjects\Generated\EventCategoryDomainObjectAbstract;
use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\EventCategoryRepositoryInterface;
use HiEvents\Services\Application\Handlers\EventCategory\DTO\UpsertEventCategoryDTO;

class UpdateEventCategoryHandler
{
    public function __construct(
        private readonly EventCategoryRepositoryInterface $eventCategoryRepository,
    ) {}

    /**
     * @throws ResourceNotFoundException
     * @throws ResourceConflictException
     */
    public function handle(UpsertEventCategoryDTO $dto): EventCategoryDomainObject
    {
        /** @var EventCategoryDomainObject|null $category */
        $category = $this->eventCategoryRepository->findFirstWhere(['id' => $dto->eventCategoryId]);

        if ($category === null) {
            throw new ResourceNotFoundException(__('Event category not found'));
        }

        if ($category->getKey() === EventCategoryDomainObject::FALLBACK_KEY && ! $dto->isActive) {
            throw new ResourceConflictException(__('The fallback category cannot be deactivated'));
        }

        return $this->eventCategoryRepository->updateFromArray($category->getId(), [
            EventCategoryDomainObjectAbstract::NAME => $dto->name,
            EventCategoryDomainObjectAbstract::EMOJI => $dto->emoji,
            EventCategoryDomainObjectAbstract::TERMINOLOGY => $dto->terminology,
            EventCategoryDomainObjectAbstract::SORT_ORDER => $dto->sortOrder ?? $category->getSortOrder(),
            EventCategoryDomainObjectAbstract::IS_ACTIVE => $dto->isActive,
        ]);
    }
}
