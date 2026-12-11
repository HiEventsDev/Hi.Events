<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Admin\SpamOrganizers;

use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\Admin\ApproveSpamOrganizerHandler;
use Illuminate\Http\JsonResponse;

class ApproveSpamOrganizerAction extends BaseAction
{
    public function __construct(
        private readonly ApproveSpamOrganizerHandler $handler,
    ) {}

    public function __invoke(int $organizerId): JsonResponse
    {
        $this->requireSuperAdmin();

        $this->handler->handle($organizerId, $this->getAuthenticatedUser()->getId());

        return $this->jsonResponse([
            'message' => __('Organizer page approved and published'),
        ]);
    }
}
