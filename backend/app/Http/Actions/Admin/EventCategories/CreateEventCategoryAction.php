<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Admin\EventCategories;

use HiEvents\Http\Actions\BaseAction;
use HiEvents\Http\Request\EventCategory\UpsertEventCategoryRequest;
use HiEvents\Resources\EventCategory\EventCategoryResource;
use HiEvents\Services\Application\Handlers\EventCategory\CreateEventCategoryHandler;
use HiEvents\Services\Application\Handlers\EventCategory\DTO\UpsertEventCategoryDTO;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class CreateEventCategoryAction extends BaseAction
{
    public function __construct(
        private readonly CreateEventCategoryHandler $handler,
    ) {}

    public function __invoke(UpsertEventCategoryRequest $request): JsonResponse
    {
        $this->requireSuperAdmin();

        $category = $this->handler->handle(new UpsertEventCategoryDTO(
            name: $request->validated('name'),
            terminology: $request->validated('terminology'),
            isActive: $request->validated('is_active'),
            key: $request->validated('key'),
            emoji: $request->validated('emoji'),
            sortOrder: $request->validated('sort_order'),
        ));

        return $this->resourceResponse(
            resource: EventCategoryResource::class,
            data: $category,
            statusCode: Response::HTTP_CREATED,
        );
    }
}
