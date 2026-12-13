<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Admin\SpamOrganizers;

use HiEvents\Http\Actions\BaseAction;
use HiEvents\Resources\Admin\AdminSpamOrganizerResource;
use HiEvents\Services\Application\Handlers\Admin\GetAllSpamOrganizersForAdminHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetAllSpamOrganizersAction extends BaseAction
{
    public function __construct(
        private readonly GetAllSpamOrganizersForAdminHandler $handler,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->requireSuperAdmin();

        $spamOrganizers = $this->handler->handle(
            perPage: min((int) $request->query('per_page', 20), 100),
        );

        return $this->resourceResponse(
            resource: AdminSpamOrganizerResource::class,
            data: $spamOrganizers,
        );
    }
}
