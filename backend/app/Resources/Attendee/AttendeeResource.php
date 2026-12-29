<?php

namespace HiEvents\Resources\Attendee;

use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\Resources\CheckInList\AttendeeCheckInResource;
use HiEvents\Resources\EventOccurrence\EventOccurrenceResource;
use HiEvents\Resources\Order\OrderResource;
use HiEvents\Resources\Product\ProductResource;
use HiEvents\Resources\Question\QuestionAnswerViewResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AttendeeDomainObject
 */
class AttendeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getId(),
            'order_id' => $this->getOrderId(),
            'product_id' => $this->getProductId(),
            'product_price_id' => $this->getProductPriceId(),
            'event_id' => $this->getEventId(),
            'email' => $this->getEmail(),
            /** @var 'ACTIVE'|'AWAITING_PAYMENT'|'CANCELLED' */
            'status' => $this->getStatus(),
            'first_name' => $this->getFirstName(),
            'last_name' => $this->getLastName(),
            'public_id' => $this->getPublicId(),
            'short_id' => $this->getShortId(),
            'event_occurrence_id' => $this->getEventOccurrenceId(),
            'seat_uid' => $this->getSeatUid(),
            'seat_label' => $this->getSeatLabel(),
            'locale' => $this->getLocale(),
            'notes' => $this->getNotes(),
            'event_occurrence' => $this->when(
                ! is_null($this->getEventOccurrence()),
                fn (): EventOccurrenceResource => new EventOccurrenceResource($this->getEventOccurrence()),
            ),
            'product' => $this->when(
                ! is_null($this->getProduct()),
                fn (): ProductResource => new ProductResource($this->getProduct()),
            ),
            'check_ins' => $this->when(
                condition: $this->getCheckIns() !== null,
                value: fn () => AttendeeCheckInResource::collection($this->getCheckIns()),
            ),
            'order' => $this->when(
                condition: ! is_null($this->getOrder()),
                value: fn (): OrderResource => new OrderResource($this->getOrder())
            ),
            'question_answers' => $this->when(
                condition: $this->getQuestionAndAnswerViews() !== null,
                value: fn () => QuestionAnswerViewResource::collection(
                    $this->getQuestionAndAnswerViews()
                        ?->filter(fn ($qav): bool => $qav->getBelongsTo() === QuestionBelongsTo::PRODUCT->name)
                )
            ),
            'resale' => $this->when($this->getResaleSummary() !== null, fn (): array => [
                /** @var 'LISTED'|'SOLD'|null */
                'status' => $this->getResaleSummary()->status,
                'sold_order_id' => $this->getResaleSummary()->sold_order_id,
                'sold_order_public_id' => $this->getResaleSummary()->sold_order_public_id,
            ]),
            'created_at' => $this->getCreatedAt(),
            'updated_at' => $this->getUpdatedAt(),
        ];
    }
}
