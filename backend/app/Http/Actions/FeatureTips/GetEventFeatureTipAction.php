<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\FeatureTips;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\FeatureTip\DTO\GetEventFeatureTipDTO;
use HiEvents\Services\Application\Handlers\FeatureTip\GetEventFeatureTipHandler;
use Illuminate\Http\JsonResponse;

class GetEventFeatureTipAction extends BaseAction
{
    public function __construct(
        private readonly GetEventFeatureTipHandler $handler,
    ) {}

    public function __invoke(int $eventId): JsonResponse
    {
        $this->isActionAuthorized($eventId, EventDomainObject::class);

        if ($this->isImpersonating()) {
            return $this->jsonResponse(['data' => null]);
        }

        $tip = $this->handler->handle(new GetEventFeatureTipDTO(
            eventId: $eventId,
            accountId: $this->getAuthenticatedAccountId(),
            userId: $this->getAuthenticatedUser()->getId(),
            access: $this->getAuthenticatedAccess(),
        ));

        return $this->jsonResponse(['data' => $tip?->toArray()]);
    }
}
