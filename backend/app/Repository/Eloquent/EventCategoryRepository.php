<?php

declare(strict_types=1);

namespace HiEvents\Repository\Eloquent;

use HiEvents\DomainObjects\EventCategoryDomainObject;
use HiEvents\Models\Event;
use HiEvents\Models\EventCategory;
use HiEvents\Repository\Interfaces\EventCategoryRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepository<EventCategoryDomainObject>
 */
class EventCategoryRepository extends BaseRepository implements EventCategoryRepositoryInterface
{
    protected function getModel(): string
    {
        return EventCategory::class;
    }

    public function getDomainObject(): string
    {
        return EventCategoryDomainObject::class;
    }

    public function getAllOrdered(bool $onlyActive): Collection
    {
        return $this->runQuery(function () use ($onlyActive) {
            $query = $this->model->newQuery();

            if ($onlyActive) {
                $query->where('is_active', true);
            }

            return $this->handleResults($query->orderBy('sort_order')->orderBy('id')->get());
        });
    }

    public function getNextSortOrder(): int
    {
        return $this->runQuery(fn () => (int) $this->model->newQuery()->max('sort_order') + 10);
    }

    public function isUsedByEvents(string $key): bool
    {
        return $this->runQuery(fn () => Event::withTrashed()->where('category', $key)->exists());
    }
}
