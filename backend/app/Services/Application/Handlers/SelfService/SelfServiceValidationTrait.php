<?php

namespace HiEvents\Services\Application\Handlers\SelfService;

use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventOccurrenceDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\Generated\AttendeeDomainObjectAbstract;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrderItemDomainObject;
use HiEvents\DomainObjects\Status\AttendeeStatus;
use HiEvents\Exceptions\ResourceConflictException;
use HiEvents\Exceptions\SelfServiceDisabledException;
use HiEvents\Repository\Eloquent\Value\Relationship;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

trait SelfServiceValidationTrait
{
    private function validateSelfServiceEnabled(EventDomainObject $event): void
    {
        if (! $event->getEventSettings()?->getAllowAttendeeSelfEdit()) {
            throw new SelfServiceDisabledException;
        }
    }

    /**
     * @throws SelfServiceDisabledException
     */
    private function loadAndValidateEvent(int $eventId): EventDomainObject
    {
        $event = $this->eventRepository
            ->loadRelation(EventSettingDomainObject::class)
            ->findById($eventId);

        if (! $event) {
            throw new ResourceNotFoundException(__('Event not found'));
        }

        $this->validateSelfServiceEnabled($event);

        return $event;
    }

    /**
     * @throws ResourceConflictException
     */
    private function loadAndValidateOrder(string $orderShortId, int $eventId): OrderDomainObject
    {
        $order = $this->orderRepository->findByShortId($orderShortId);

        if (! $order || $order->getEventId() !== $eventId) {
            throw new ResourceNotFoundException(__('Order not found'));
        }

        if ($order->isOrderCancelled()) {
            throw new ResourceConflictException(__('Your order has been cancelled'));
        }

        if (! $order->isOrderCompleted() && ! $order->isOrderAwaitingOfflinePayment()) {
            throw new ResourceConflictException(__('This order isn\'t complete, so its details can\'t be changed or resent.'));
        }

        return $order;
    }

    /**
     * @throws ResourceConflictException
     */
    private function assertEmailCanBeChanged(OrderDomainObject $order): void
    {
        if ($order->hasPaymentLink()) {
            throw new ResourceConflictException(__('This order has a payment link, so its email addresses can\'t be changed here. Please contact the organizer.'));
        }
    }

    /**
     * @throws ResourceConflictException
     */
    private function assertOrderHasAnActiveDate(OrderDomainObject $order): void
    {
        $dates = $this->orderRepository
            ->loadRelation(new Relationship(domainObject: OrderItemDomainObject::class, nested: [
                new Relationship(EventOccurrenceDomainObject::class, name: 'event_occurrence'),
            ]))
            ->findById($order->getId())
            ->getOrderItems()
            ?->map(fn (OrderItemDomainObject $item) => $item->getEventOccurrence())
            ->filter();

        if ($dates?->isNotEmpty() && $dates->every(fn (EventOccurrenceDomainObject $date) => $date->isCancelled())) {
            throw new ResourceConflictException(__('This event date has been cancelled'));
        }
    }

    /**
     * @throws ResourceConflictException
     */
    private function loadAndValidateAttendee(?string $attendeeShortId, OrderDomainObject $order): AttendeeDomainObject
    {
        $attendee = $attendeeShortId ? $this->attendeeRepository
            ->loadRelation(new Relationship(EventOccurrenceDomainObject::class, name: 'event_occurrence'))
            ->findFirstWhere([
                AttendeeDomainObjectAbstract::SHORT_ID => $attendeeShortId,
                AttendeeDomainObjectAbstract::ORDER_ID => $order->getId(),
                AttendeeDomainObjectAbstract::EVENT_ID => $order->getEventId(),
            ]) : null;

        if (! $attendee) {
            throw new ResourceNotFoundException(__('Attendee not found'));
        }

        if ($attendee->getStatus() === AttendeeStatus::CANCELLED->name) {
            throw new ResourceConflictException(__('This ticket has been cancelled, so it can\'t be changed or resent.'));
        }

        if ($attendee->getEventOccurrence()?->isCancelled()) {
            throw new ResourceConflictException(__('This event date has been cancelled'));
        }

        return $attendee;
    }
}
