<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Admin\EventCategories;

use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Http\Request\EventCategory\UpsertEventCategoryRequest;
use HiEvents\Resources\EventCategory\EventCategoryResource;
use HiEvents\Services\Application\Handlers\EventCategory\DTO\UpsertEventCategoryDTO;
use HiEvents\Services\Application\Handlers\EventCategory\UpdateEventCategoryHandler;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class UpdateEventCategoryAction extends BaseAction
{
    public function __construct(
        private readonly UpdateEventCategoryHandler $handler,
    ) {}

    public function __invoke(UpsertEventCategoryRequest $request, int $eventCategoryId): JsonResponse|Response
    {
        $this->requireSuperAdmin();

        try {
            $category = $this->handler->handle(new UpsertEventCategoryDTO(
                name: $request->validated('name'),
                terminology: $request->validated('terminology'),
                isActive: $request->validated('is_active'),
                emoji: $request->validated('emoji'),
                sortOrder: $request->validated('sort_order'),
                eventCategoryId: $eventCategoryId,
            ));
        } catch (ResourceNotFoundException) {
            return $this->notFoundResponse();
        } catch (ResourceConflictException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->resourceResponse(
            resource: EventCategoryResource::class,
            data: $category,
        );
    }
}
