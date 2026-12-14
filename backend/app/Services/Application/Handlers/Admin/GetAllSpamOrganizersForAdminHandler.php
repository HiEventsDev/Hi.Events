<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\Admin;

use HiEvents\Repository\Interfaces\OrganizerSpamCheckRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetAllSpamOrganizersForAdminHandler
{
    public function __construct(
        private readonly OrganizerSpamCheckRepositoryInterface $organizerSpamCheckRepository,
    ) {}

    public function handle(int $perPage): LengthAwarePaginator
    {
        return $this->organizerSpamCheckRepository->getFlaggedOrganizersForAdmin($perPage);
    }
}
