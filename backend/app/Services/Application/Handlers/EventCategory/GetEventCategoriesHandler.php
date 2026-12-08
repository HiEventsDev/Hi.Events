<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\EventCategory;

use HiEvents\Repository\Interfaces\EventCategoryRepositoryInterface;
use Illuminate\Support\Collection;

class GetEventCategoriesHandler
{
    public function __construct(
        private readonly EventCategoryRepositoryInterface $eventCategoryRepository,
    ) {}

    public function handle(bool $onlyActive): Collection
    {
        return $this->eventCategoryRepository->getAllOrdered($onlyActive);
    }
}
