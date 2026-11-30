<?php

namespace HiEvents\Mail\Organizer;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\Helper\Currency;
use HiEvents\Helper\Url;
use HiEvents\Mail\BaseMail;
use HiEvents\Mail\Concerns\ContainsEventContent;
use HiEvents\Mail\Concerns\ProvidesEventContent;
use HiEvents\Services\Domain\Email\DTO\RenderedEmailTemplateDTO;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

class OrderSummaryForOrganizer extends BaseMail implements ContainsEventContent
{
    use ProvidesEventContent;

    private OrderDomainObject $order;

    private EventDomainObject $event;

    private ?RenderedEmailTemplateDTO $renderedTemplate = null;

    public function __construct(OrderDomainObject $order, EventDomainObject $event, ?RenderedEmailTemplateDTO $renderedTemplate = null)
    {
        parent::__construct();

        $this->order = $order;
        $this->event = $event;
        $this->renderedTemplate = $renderedTemplate;
    }

    public function isSentToBuyers(): bool
    {
        return false;
    }

    public function envelope(): Envelope
    {
        $subject = $this->renderedTemplate?->subject ?? ($this->order->getTotalGross() > 0
            ? __('New order for :amount for :event 🎉', [
                'amount' => Currency::format($this->order->getTotalGross(), $this->event->getCurrency()),
                'event' => Str::limit($this->event->getTitle(), 75)]
            )
            : __('New order for :event 🎉', ['event' => Str::limit($this->event->getTitle(), 75)]));

        return new Envelope(
            subject: $subject,
        );
    }

    public function withheldEventContentReplacement(): BaseMail
    {
        return new UnpublishedEventNewOrderMail($this->orderUrl());
    }

    public function content(): Content
    {
        if ($this->renderedTemplate !== null) {
            return new Content(
                markdown: 'emails.custom-template',
                with: [
                    'renderedBody' => $this->renderedTemplate->body,
                    'renderedCta' => $this->renderedTemplate->cta,
                    'eventSettings' => $this->event->getEventSettings(),
                ],
            );
        }

        return new Content(
            markdown: 'emails.orders.organizer.summary-for-organizer',
            with: [
                'event' => $this->event,
                'order' => $this->order,
                'orderUrl' => $this->orderUrl(),
            ]
        );
    }

    private function orderUrl(): string
    {
        return sprintf(
            Url::getFrontEndUrlFromConfig(Url::ORGANIZER_ORDER_SUMMARY),
            $this->event->getId(),
            $this->order->getId(),
        );
    }
}
