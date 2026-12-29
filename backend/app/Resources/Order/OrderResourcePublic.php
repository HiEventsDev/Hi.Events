<?php

namespace HiEvents\Resources\Order;

use Carbon\Carbon;
use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\SeatClaimDomainObject;
use HiEvents\DomainObjects\Status\OrderStatus;
use HiEvents\Enterprise\BoxOffice\Http\Middleware\AuthenticateBoxOfficeSession;
use HiEvents\Helper\EmailMasker;
use HiEvents\Resources\Attendee\AttendeeResourcePublic;
use HiEvents\Resources\BaseResource;
use HiEvents\Resources\Event\EventResourcePublic;
use HiEvents\Resources\Order\Invoice\InvoiceResourcePublic;
use Illuminate\Http\Request;

/**
 * @mixin OrderDomainObject
 */
class OrderResourcePublic extends BaseResource
{
    public function toArray(Request $request): array
    {
        $viewedByPayer = $this->isAccessedViaPaymentLink();
        $includePostCheckoutData = $this->getStatus() === OrderStatus::COMPLETED->name && ! $viewedByPayer;

        return [
            'short_id' => $this->getShortId(),
            'total_before_additions' => $this->getTotalBeforeAdditions(),
            'total_tax' => $this->getTotalTax(),
            'total_gross' => $this->getTotalGross(),
            'total_fee' => $this->getTotalFee(),
            /** @var 'RESERVED'|'CANCELLED'|'COMPLETED'|'AWAITING_OFFLINE_PAYMENT'|'ABANDONED' */
            'status' => $this->getStatus(),
            /** @var 'REFUND_PENDING'|'REFUND_FAILED'|'REFUNDED'|'PARTIALLY_REFUNDED'|null */
            'refund_status' => $this->getRefundStatus(),
            /** @var 'NO_PAYMENT_REQUIRED'|'AWAITING_PAYMENT'|'AWAITING_OFFLINE_PAYMENT'|'PAYMENT_FAILED'|'PAYMENT_RECEIVED'|null */
            'payment_status' => $this->getPaymentStatus(),
            'currency' => $this->getCurrency(),
            'created_at' => $this->getCreatedAt(),
            'reserved_until' => $this->getReservedUntil(),
            'is_expired' => $this->when(
                ! is_null($this->getReservedUntil()),
                fn (): bool => Carbon::createFromTimeString($this->getReservedUntil())->isPast(),
            ),
            'first_name' => $this->getFirstName(),
            'last_name' => $this->getLastName(),
            'email' => $this->getEmail(),
            'phone' => $viewedByPayer ? null : $this->getPhone(),
            'public_id' => $this->getPublicId(),
            'is_payment_required' => $this->isPaymentRequired(),
            'payment_link_created_at' => $this->getPaymentLinkCreatedAt(),
            'is_payment_link_payer' => $this->isAccessedViaPaymentLink(),
            'offline_payment_reported_at' => $this->getOfflinePaymentReportedAt(),
            'holds_resale_listing' => $this->holdsResaleListing(),
            $this->mergeWhen($this->getPaymentLinkUrl() !== null && ($this->isOrderReserved() || $this->isOrderAwaitingOfflinePayment()), fn (): array => [
                'payment_link_url' => $this->getPaymentLinkUrl(),
            ]),
            'promo_code' => $this->getPromoCode(),
            'taxes_and_fees_rollup' => $this->getTaxesAndFeesRollup(),
            'event' => $this->when(
                ! is_null($this->getEvent()),
                fn (): EventResourcePublic => new EventResourcePublic(
                    resource: $this->getEvent(),
                    includePostCheckoutData: $includePostCheckoutData,
                ),
            ),
            'latest_invoice' => $this->when(
                ! is_null($this->getLatestInvoice()),
                fn (): array => (new InvoiceResourcePublic($this->getLatestInvoice()))->toArray($request),
            ),
            'address' => $this->when(
                ! is_null($this->getAddress()),
                fn () => $this->getAddress()
            ),
            'order_items' => $this->when(
                ! is_null($this->getOrderItems()),
                fn () => $this->getOrderItems()->map(
                    fn ($orderItem): OrderItemResourcePublic => new OrderItemResourcePublic($orderItem, $includePostCheckoutData),
                )
            ),
            'attendees' => $this->when(
                ! is_null($this->getAttendees()) && ! $viewedByPayer,
                fn () => $this->getAttendees()
                    ->reject(fn (AttendeeDomainObject $attendee): bool => $attendee->hasLeftItsOrder())
                    ->map(fn ($attendee): AttendeeResourcePublic => new AttendeeResourcePublic($attendee, $includePostCheckoutData))
                    ->values(),
            ),
            'transferred_tickets' => $this->when(
                ! is_null($this->getAttendees()) && ! $viewedByPayer,
                fn () => $this->getAttendees()
                    ->filter(fn (AttendeeDomainObject $attendee): bool => $attendee->hasLeftItsOrder())
                    ->map(fn (AttendeeDomainObject $attendee): array => [
                        'product_id' => $attendee->getProductId(),
                        'product_title' => $attendee->getProduct()?->getTitle(),
                        'recipient_email' => EmailMasker::mask((string) $attendee->getEmail()),
                        'transferred_at' => $attendee->getTransferredAt(),
                    ])
                    ->values(),
            ),
            'seats' => $this->when(
                ! is_null($this->getSeatClaims()),
                fn () => $this->getSeatClaims()->map(fn (SeatClaimDomainObject $claim): array => [
                    'seat_uid' => $claim->getSeatUid(),
                    'seat_label' => $claim->getSeatLabel(),
                    'order_item_id' => $claim->getOrderItemId(),
                ])->values()
            ),
            $this->mergeWhen($this->getSessionIdentifier() !== null, fn (): array => [
                'session_identifier' => $this->getSessionIdentifier(),
            ]),
            $this->mergeWhen($this->isBoxOfficeOrder() && $request->attributes->has(AuthenticateBoxOfficeSession::SESSION_ATTRIBUTE), fn (): array => [
                'box_office_operator_name' => $this->getBoxOfficeOperatorName(),
                /** @var 'CASH'|'CARD'|'COMP'|'OTHER'|'FREE'|null */
                'box_office_tender' => $this->getBoxOfficeTender(),
                'box_office_amount_tendered' => $this->getBoxOfficeAmountTendered(),
                'box_office_change_due' => $this->getBoxOfficeChangeDue(),
                'box_office_reference' => $this->getBoxOfficeReference(),
                'box_office_card_error' => $this->cardError(),
            ]),
        ];
    }

    private function cardError(): ?array
    {
        $error = $this->getStripePayment()?->getLastError();

        if ($error === null) {
            return null;
        }

        return [
            'code' => $error['decline_code'] ?? $error['code'] ?? null,
            'message' => $error['message'] ?? null,
            'charge_id' => $error['charge_id'] ?? null,
        ];
    }
}
