<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\EventCategory;

use HiEvents\DomainObjects\EventCategoryDomainObject;
use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Repository\Interfaces\EventCategoryRepositoryInterface;

class DeleteEventCategoryHandler
{
    public function __construct(
        private readonly EventCategoryRepositoryInterface $eventCategoryRepository,
    ) {}

    /**
     * @throws ResourceNotFoundException
     * @throws ResourceConflictException
     */
    public function handle(int $eventCategoryId): void
    {
        /** @var EventCategoryDomainObject|null $category */
        $category = $this->eventCategoryRepository->findFirstWhere(['id' => $eventCategoryId]);

        if ($category === null) {
            throw new ResourceNotFoundException(__('Event category not found'));
        }

        if ($category->getKey() === EventCategoryDomainObject::FALLBACK_KEY) {
            throw new ResourceConflictException(__('The fallback category cannot be deleted'));
        }

        if ($this->eventCategoryRepository->isUsedByEvents($category->getKey())) {
            throw new ResourceConflictException(
                __('This category is used by existing events. Deactivate it instead of deleting it'),
            );
        }

        $this->eventCategoryRepository->deleteById($eventCategoryId);
    }
}
