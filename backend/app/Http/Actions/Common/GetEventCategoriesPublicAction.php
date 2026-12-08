<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Common;

use HiEvents\Http\Actions\BaseAction;
use HiEvents\Resources\EventCategory\EventCategoryResourcePublic;
use HiEvents\Services\Application\Handlers\EventCategory\GetEventCategoriesHandler;
use Illuminate\Http\JsonResponse;

class GetEventCategoriesPublicAction extends BaseAction
{
    public function __construct(
        private readonly GetEventCategoriesHandler $handler,
    ) {}

    public function __invoke(): JsonResponse
    {
        return $this->resourceResponse(
            resource: EventCategoryResourcePublic::class,
            data: $this->handler->handle(onlyActive: true),
        );
    }
}
