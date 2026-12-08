<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Admin\EventCategories;

use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\EventCategory\DeleteEventCategoryHandler;
use Symfony\Component\HttpFoundation\Response;

class DeleteEventCategoryAction extends BaseAction
{
    public function __construct(
        private readonly DeleteEventCategoryHandler $handler,
    ) {}

    public function __invoke(int $eventCategoryId): Response
    {
        $this->requireSuperAdmin();

        try {
            $this->handler->handle($eventCategoryId);
        } catch (ResourceNotFoundException) {
            return $this->notFoundResponse();
        } catch (ResourceConflictException $e) {
            return $this->errorResponse($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->deletedResponse();
    }
}
