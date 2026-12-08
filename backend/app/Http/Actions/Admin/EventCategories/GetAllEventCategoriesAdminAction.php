<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Admin\EventCategories;

use HiEvents\Http\Actions\BaseAction;
use HiEvents\Resources\EventCategory\EventCategoryResource;
use HiEvents\Services\Application\Handlers\EventCategory\GetEventCategoriesHandler;
use Illuminate\Http\JsonResponse;

class GetAllEventCategoriesAdminAction extends BaseAction
{
    public function __construct(
        private readonly GetEventCategoriesHandler $handler,
    ) {}

    public function __invoke(): JsonResponse
    {
        $this->requireSuperAdmin();

        return $this->resourceResponse(
            resource: EventCategoryResource::class,
            data: $this->handler->handle(onlyActive: false),
        );
    }
}
