<?php

declare(strict_types=1);

namespace HiEvents\Repository\Interfaces;

use HiEvents\DomainObjects\EventCategoryDomainObject;
use Illuminate\Support\Collection;

/**
 * @extends RepositoryInterface<EventCategoryDomainObject>
 */
interface EventCategoryRepositoryInterface extends RepositoryInterface
{
    public function getAllOrdered(bool $onlyActive): Collection;

    public function getNextSortOrder(): int;

    public function isUsedByEvents(string $key): bool;
}
