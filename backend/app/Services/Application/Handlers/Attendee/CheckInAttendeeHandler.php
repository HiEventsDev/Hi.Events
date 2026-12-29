<?php

namespace HiEvents\Services\Application\Handlers\Attendee;

use Carbon\Carbon;
use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\Enums\CheckInAction;
use HiEvents\DomainObjects\Generated\AttendeeDomainObjectAbstract;
use HiEvents\DomainObjects\Status\AttendeeStatus;
use HiEvents\Exceptions\CannotCheckInException;
use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Repository\Interfaces\AttendeeRepositoryInterface;
use HiEvents\Repository\Interfaces\UserRepositoryInterface;
use HiEvents\Services\Application\Handlers\Attendee\DTO\CheckInAttendeeDTO;
use HiEvents\Services\Domain\TicketResale\TicketResaleClosureService;
use Illuminate\Database\DatabaseManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Throwable;

class CheckInAttendeeHandler
{
    public function __construct(
        private readonly AttendeeRepositoryInterface $attendeeRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly LoggerInterface $logger,
        private readonly TicketResaleClosureService $resaleClosureService,
        private readonly DatabaseManager $databaseManager,
    ) {}

    /**
     * @throws CannotCheckInException
     * @throws ResourceNotFoundException
     * @throws Throwable
     */
    public function handle(CheckInAttendeeDTO $checkInAttendeeDTO): AttendeeDomainObject
    {
        $attendee = $this->fetchAttendee($checkInAttendeeDTO);

        $this->validateAttendeeStatus($attendee);
        $this->validateAction($attendee, $checkInAttendeeDTO);

        $this->databaseManager->transaction(function () use ($attendee, $checkInAttendeeDTO): void {
            if ($checkInAttendeeDTO->action === CheckInAction::CHECK_IN) {
                $this->validateAttendeeStatus($this->resaleClosureService->lockForCheckIn($attendee->getId()));
                $this->releaseResaleListing($attendee);
            }

            $this->updateCheckInStatus($checkInAttendeeDTO);
        });

        return $this->fetchAttendee($checkInAttendeeDTO);
    }

    private function fetchAttendee(CheckInAttendeeDTO $checkInAttendeeDTO): AttendeeDomainObject
    {
        $criteria = [
            AttendeeDomainObjectAbstract::PUBLIC_ID => $checkInAttendeeDTO->attendee_public_id,
            AttendeeDomainObjectAbstract::EVENT_ID => $checkInAttendeeDTO->event_id,
        ];

        $attendee = $this->attendeeRepository->findFirstWhere($criteria);

        if (! $attendee) {
            throw new ResourceNotFoundException;
        }

        return $attendee;
    }

    /**
     * @throws CannotCheckInException
     */
    private function validateAttendeeStatus(AttendeeDomainObject $attendee): void
    {
        if ($attendee->getStatus() !== AttendeeStatus::ACTIVE->name) {
            $this->logger->info(
                'Attempted to check in attendee that is not active',
                [
                    'attendee_public_id' => $attendee->getPublicId(),
                    'event_id' => $attendee->getEventId(),
                ]
            );

            throw new CannotCheckInException(__('Cannot check in attendee as they are not active.'));
        }
    }

    /**
     * @throws CannotCheckInException
     */
    private function releaseResaleListing(AttendeeDomainObject $attendee): void
    {
        try {
            $this->resaleClosureService->releaseForCheckIn($attendee->getId());
        } catch (ResourceConflictException $exception) {
            throw new CannotCheckInException($exception->getMessage());
        }
    }

    /**
     * @throws CannotCheckInException
     */
    private function validateAction(AttendeeDomainObject $attendee, CheckInAttendeeDTO $checkInAttendeeDTO): void
    {
        $actionName = $checkInAttendeeDTO->action === CheckInAction::CHECK_IN ? __('in') : __('out');
        $isInvalidCheckIn = $attendee->getCheckedInAt() !== null && $checkInAttendeeDTO->action === CheckInAction::CHECK_IN;
        $isInvalidCheckOut = $attendee->getCheckedInAt() === null && $checkInAttendeeDTO->action === CheckInAction::CHECK_OUT;

        if ($isInvalidCheckOut && $attendee->getCheckedOutBy() === null) {
            throw new CannotCheckInException(__('This attendee is not checked in'));
        }

        if ($isInvalidCheckIn || $isInvalidCheckOut) {
            $user = $this->userRepository->findById(
                $checkInAttendeeDTO->action === CheckInAction::CHECK_IN ? $attendee->getCheckedInBy() : $attendee->getCheckedOutBy()
            );

            throw new CannotCheckInException(
                __(
                    'Cannot check :actionName attendee as they were already checked :actionName by :fullName :time.',
                    [
                        'actionName' => $actionName,
                        'fullName' => $user->getFullName(),
                        'time' => $checkInAttendeeDTO->action === CheckInAction::CHECK_IN
                            ? Carbon::createFromTimeString($attendee->getCheckedInAt())->ago()
                            : '',
                    ]
                )
            );
        }
    }

    private function updateCheckInStatus(CheckInAttendeeDTO $checkInAttendeeDTO): void
    {
        $updateData = [
            AttendeeDomainObjectAbstract::CHECKED_IN_AT => $checkInAttendeeDTO->action === CheckInAction::CHECK_IN
                ? now()
                : null,
            AttendeeDomainObjectAbstract::CHECKED_IN_BY => $checkInAttendeeDTO->action === CheckInAction::CHECK_IN
                ? $checkInAttendeeDTO->checked_in_by_user_id
                : null,
            AttendeeDomainObjectAbstract::CHECKED_OUT_BY => $checkInAttendeeDTO->action === CheckInAction::CHECK_OUT
                ? $checkInAttendeeDTO->checked_in_by_user_id
                : null,
        ];

        $criteria = [
            AttendeeDomainObjectAbstract::PUBLIC_ID => $checkInAttendeeDTO->attendee_public_id,
            AttendeeDomainObjectAbstract::EVENT_ID => $checkInAttendeeDTO->event_id,
        ];

        $this->attendeeRepository->updateWhere($updateData, $criteria);

        $this->logger->info(
            'Attendee checked '.$checkInAttendeeDTO->action.' by user '.$checkInAttendeeDTO->checked_in_by_user_id,
            [
                'attendee_public_id' => $checkInAttendeeDTO->attendee_public_id,
                'event_id' => $checkInAttendeeDTO->event_id,
            ]
        );
    }
}
