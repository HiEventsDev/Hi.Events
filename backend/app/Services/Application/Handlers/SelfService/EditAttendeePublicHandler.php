<?php

namespace HiEvents\Services\Application\Handlers\SelfService;

use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\SelfServiceDisabledException;
use HiEvents\Exceptions\SelfServiceVerificationRequiredException;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\OrderRepositoryInterface;
use HiEvents\Services\Application\Handlers\SelfService\DTO\EditAttendeePublicDTO;
use HiEvents\Services\Domain\SelfService\DTO\EditAttendeeResultDTO;
use HiEvents\Services\Domain\SelfService\SelfServiceEditAttendeeService;
use HiEvents\Services\Domain\SelfService\VerifiedTicketAccessService;

class EditAttendeePublicHandler
{
    use SelfServiceValidationTrait;

    public function __construct(
        private readonly AttendeeRepositoryInterface $attendeeRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly EventRepositoryInterface $eventRepository,
        private readonly SelfServiceEditAttendeeService $selfServiceEditAttendeeService,
        private readonly VerifiedTicketAccessService $verifiedTicketAccessService,
    ) {}

    /**
     * @throws ResourceConflictException
     * @throws SelfServiceDisabledException
     * @throws SelfServiceVerificationRequiredException
     */
    public function handle(EditAttendeePublicDTO $dto): EditAttendeeResultDTO
    {
        $this->loadAndValidateEvent($dto->eventId);
        $order = $this->loadAndValidateOrder($dto->orderShortId, $dto->eventId);
        $attendee = $this->loadAndValidateAttendee($dto->attendeeShortId, $order);

        if ($dto->email !== null && $dto->email !== $attendee->getEmail()) {
            $this->verifiedTicketAccessService->assertControlsTicket($dto->sessionToken, $attendee, $order);
        }

        return $this->selfServiceEditAttendeeService->editAttendee(
            attendee: $attendee,
            firstName: $dto->firstName,
            lastName: $dto->lastName,
            email: $dto->email,
            ipAddress: $dto->ipAddress,
            userAgent: $dto->userAgent
        );
    }
}
