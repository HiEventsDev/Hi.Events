<?php

namespace HiEvents\Services\Domain\Email;

use HiEvents\DomainObjects\EmailTemplateDomainObject;
use HiEvents\DomainObjects\Enums\EmailTemplateType;
use HiEvents\Repository\Interfaces\EmailTemplateRepositoryInterface;
use HiEvents\Services\Domain\Email\DTO\RenderedEmailTemplateDTO;
use HiEvents\Services\Infrastructure\Email\LiquidTemplateRenderer;
use HiEvents\Services\Infrastructure\HtmlPurifier\HtmlPurifierService;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

class EmailTemplateService
{
    public function __construct(
        private readonly EmailTemplateRepositoryInterface $emailTemplateRepository,
        private readonly LiquidTemplateRenderer $liquidRenderer,
        private readonly EmailTokenContextBuilder $tokenBuilder,
        private readonly EmailContextHtmlEscaper $contextHtmlEscaper,
        private readonly HtmlPurifierService $purifier,
    ) {}

    public function getTemplateByType(
        EmailTemplateType $type,
        int $accountId,
        ?int $eventId = null,
        ?int $organizerId = null
    ): ?EmailTemplateDomainObject {
        return $this->emailTemplateRepository->findByTypeWithFallback(
            $type,
            $accountId,
            $eventId,
            $organizerId
        );
    }

    public function renderTemplate(EmailTemplateDomainObject $template, array $context): RenderedEmailTemplateDTO
    {
        $renderedSubject = $this->liquidRenderer->render($template->getSubject(), $context);
        $renderedBody = $this->renderBody($template->getBody(), $context);

        $cta = null;

        if ($template->getCta()) {
            $templateCta = $template->getCta();
            if (isset($templateCta['label'], $templateCta['url_token'])) {
                $ctaUrl = $this->getValueFromDotNotation($context, $templateCta['url_token']) ?? '#';
                $cta = [
                    'label' => $templateCta['label'],
                    'url' => $ctaUrl,
                ];
            }
        }

        return new RenderedEmailTemplateDTO(
            subject: $renderedSubject,
            body: $renderedBody,
            cta: $cta,
        );
    }

    public function getDefaultTemplate(EmailTemplateType $type): array
    {
        $defaults = $this->getDefaultTemplates();
        $ctaDefaults = $this->getDefaultCTAs();

        $template = $defaults[$type->value] ?? throw new ResourceNotFoundException('No default template for type '.$type->value);

        $template['cta'] = $ctaDefaults[$type->value] ?? null;

        return $template;
    }

    public function previewTemplate(string $subject, string $body, EmailTemplateType $type, ?array $cta = null): array
    {
        $context = $this->tokenBuilder->buildPreviewContext($type->value);

        $renderedBody = $this->renderBody($body, $context);

        if ($cta && isset($cta['label'])) {
            $ctaUrl = $this->getValueFromDotNotation($context, $cta['url_token'] ?? '') ?? '#';
            $ctaHtml = sprintf(
                '<div style="text-align: center; margin: 30px 0;">
                    <a href="%s" style="display: inline-block; padding: 12px 30px; background-color: #213850; color: white; text-decoration: none; border-radius: 5px; font-weight: bold;">%s</a>
                </div>',
                htmlspecialchars($ctaUrl),
                htmlspecialchars($cta['label'])
            );
            $renderedBody .= $ctaHtml;
        }

        return [
            'subject' => $this->liquidRenderer->render($subject, $context),
            'body' => $renderedBody,
            'context' => $context,
        ];
    }

    private function renderBody(string $body, array $context): string
    {
        return (string) $this->purifier->purify(
            $this->liquidRenderer->render($body, $this->contextHtmlEscaper->escape($context)),
        );
    }

    public function validateTemplate(string $subject, string $body): array
    {
        $errors = [];

        $subjectError = $this->liquidRenderer->getValidationErrors($subject);
        if ($subjectError) {
            $errors['subject'] = $subjectError;
        }

        $bodyError = $this->liquidRenderer->getValidationErrors($body);
        if ($bodyError) {
            $errors['body'] = $bodyError;
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    private function getValueFromDotNotation(array $array, string $key)
    {
        $keys = explode('.', $key);
        $value = $array;

        foreach ($keys as $k) {
            if (! isset($value[$k])) {
                return null;
            }
            $value = $value[$k];
        }

        return $value;
    }

    private function getDefaultCTAs(): array
    {
        return [
            EmailTemplateType::ORDER_CONFIRMATION->value => [
                'label' => __('View Order & Tickets'),
                'url_token' => 'order.url',
            ],
            EmailTemplateType::ATTENDEE_TICKET->value => [
                'label' => __('View Ticket'),
                'url_token' => 'ticket.url',
            ],
            EmailTemplateType::OCCURRENCE_CANCELLATION->value => [
                'label' => __('View Event'),
                'url_token' => 'event.url',
            ],
        ];
    }

    /**
     * The organizer edits these, so the text comes in the language they use the dashboard in. The
     * Liquid tokens are passed as placeholders to keep them out of the translations.
     */
    private function getDefaultTemplates(): array
    {
        $event = '{{ event.title }}';
        $supportEmail = '<a href="mailto:{{ settings.support_email }}">{{ settings.support_email }}</a>';
        $strong = static fn (string $text): string => "<strong>$text</strong>";

        $t = [
            'paymentNeeded' => __('Order placed: payment needed'),
            'orderConfirmed' => __('Your Order is Confirmed!'),
            'pendingPayment' => __('Your order is pending payment. Tickets have been issued but will not be valid until payment is received.'),
            'howToPay' => __('How to pay'),
            'amountDue' => __('Amount due'),
            'paymentReference' => __('Payment reference'),
            'includeReference' => __('Include this reference with your payment so the organizer can match it to your order.'),
            'orderSuccessful' => __('Congratulations! Your order for :eventTitle on :eventDate at :eventTime was successful. Please find your order details below.', [
                'eventTitle' => $strong($event),
                'eventDate' => $strong('{{ event.date }}'),
                'eventTime' => $strong('{{ event.time }}'),
            ]),
            'eventDetails' => __('Event Details'),
            'eventName' => __('Event Name:'),
            'dateAndTime' => __('Date & Time:'),
            'dateAtTime' => __(':date at :time', ['date' => '{{ event.date }}', 'time' => '{{ event.time }}']),
            'location' => __('Location:'),
            'fullSchedule' => __('See the full schedule'),
            'fullLineup' => __('See the full lineup'),
            'additionalInformation' => __('Additional Information'),
            'orderSummary' => __('Order Summary'),
            'orderNumber' => __('Order Number:'),
            'totalAmount' => __('Total Amount:'),
            'seats' => __('Seats:'),
            'contactSupport' => __('If you have any questions or need assistance, please contact :email.', ['email' => $supportEmail]),
            'bestRegards' => __('Best regards,'),
            'hello' => __('Hello'),
            'dateCancelled' => __('We\'re sorry to let you know that :event scheduled for :date at :time has been cancelled.', [
                'event' => $strong($event),
                'date' => $strong('{{ occurrence.start_date }}'),
                'time' => $strong('{{ occurrence.start_time }}'),
            ]),
            'refundIssued' => __('A refund for your order will be processed automatically. Please allow a few business days for the refund to appear on your statement.'),
            'orderQuestions' => __('If you have any questions about your order, please respond to this email or contact :email.', ['email' => $supportEmail]),
            'goingTo' => __('You\'re going to'),
            'paymentPending' => __('Payment Pending:'),
            'hiAttendee' => __('Hi :name', ['name' => '{{ attendee.name }}']),
            'ticketDetails' => __('Please find your ticket details below.'),
            'eventInformation' => __('Event Information'),
            'event' => __('Event:'),
            'date' => __('Date:'),
            'time' => __('Time:'),
            'yourTicket' => __('Your Ticket'),
            'ticketType' => __('Ticket Type:'),
            'price' => __('Price:'),
            'seat' => __('Seat:'),
            'attendee' => __('Attendee:'),
            'remember' => __('Remember:'),
            'haveTicketReady' => __('Please have your ticket ready when you arrive at the event.'),
            'contactOrganizer' => __('If you have any questions or need assistance, please reply to this email or contact the event organizer at :email.', ['email' => $supportEmail]),
        ];

        $lineup = <<<LIQUID
{% if lineup.names.size > 0 or lineup.slots.size > 0 %}
<strong>{{ lineup.heading }}</strong><br>
{% if lineup.names.size > 0 %}{{ lineup.names | join: ", " }}<br>{% endif %}
{% for slot in lineup.slots %}{{ slot.time }} · {{ slot.title }}{% if slot.stage %} · {{ slot.stage }}{% endif %}<br>{% endfor %}
<a href="{{ lineup.url }}">{% if lineup.slots.size > 0 %}{$t['fullSchedule']}{% else %}{$t['fullLineup']}{% endif %}</a><br>
<br>
{% endif %}
LIQUID;

        return [
            EmailTemplateType::ORDER_CONFIRMATION->value => [
                'subject' => "{% if order.is_awaiting_offline_payment %}{$t['paymentNeeded']}{% else %}{$t['orderConfirmed']} 🎉{% endif %}",
                'body' => <<<LIQUID
{% if order.is_awaiting_offline_payment %}
<strong>{$t['paymentNeeded']}</strong><br>
{$t['pendingPayment']}<br>
<strong>{$t['howToPay']}</strong><br>
<strong>{$t['amountDue']}:</strong> {{ order.total }}<br>
{% if order.payment_reference %}
<strong>{$t['paymentReference']}:</strong> {{ order.payment_reference }}<br>
{$t['includeReference']}<br>
{% endif %}
{% if settings.offline_payment_instructions %}
{{ settings.offline_payment_instructions }}<br>
{% endif %}

{% else %}
<strong>{$t['orderConfirmed']} 🎉</strong><br>
{$t['orderSuccessful']}<br>
{% endif %}

<strong>{$t['eventDetails']}</strong><br>
<strong>{$t['eventName']}</strong> {{ event.title }}<br>
<strong>{$t['dateAndTime']}</strong> {$t['dateAtTime']}<br>
{% if event.full_address %}<strong>{$t['location']}</strong> {{ event.full_address }}<br>{% endif %}
<br>

$lineup

{% if settings.post_checkout_message %}
<strong>{$t['additionalInformation']}</strong><br>
{{ settings.post_checkout_message }}<br>
{% endif %}

<strong>{$t['orderSummary']}</strong><br>
<strong>{$t['orderNumber']}</strong> {{ order.number }}<br>
<strong>{$t['totalAmount']}</strong> {{ order.total }}<br>
{% if order.seats %}<strong>{$t['seats']}</strong> {{ order.seats }}<br>{% endif %}

{$t['contactSupport']}<br>

{$t['bestRegards']}<br>
{{ organizer.name }}
LIQUID
            ],
            EmailTemplateType::OCCURRENCE_CANCELLATION->value => [
                'subject' => __(':event on :date has been cancelled', ['event' => $event, 'date' => '{{ occurrence.start_date }}']),
                'body' => <<<LIQUID
{$t['hello']},<br>

{$t['dateCancelled']}<br>

{% if cancellation.refund_issued %}
{$t['refundIssued']}<br>
{% else %}
{$t['orderQuestions']}<br>
{% endif %}

{$t['bestRegards']}<br>
{{ organizer.name }}
LIQUID
            ],
            EmailTemplateType::ATTENDEE_TICKET->value => [
                'subject' => __('🎟️ Your Ticket for :event', ['event' => $event]),
                'body' => <<<LIQUID
<strong>{$t['goingTo']} {{ event.title }}! 🎉</strong><br>

{% if order.is_awaiting_offline_payment %}
<strong>ℹ️ {$t['paymentPending']}</strong> {$t['pendingPayment']}<br>
{% endif %}

{$t['hiAttendee']},<br>

{$t['ticketDetails']}<br>

<strong>{$t['eventInformation']}</strong><br>
<strong>{$t['event']}</strong> {{ event.title }}<br>
<strong>{$t['date']}</strong> {{ event.date }}<br>
<strong>{$t['time']}</strong> {{ event.time }}<br>
{% if event.full_address %}<strong>{$t['location']}</strong> {{ event.full_address }}<br>{% endif %}
<br>

$lineup

<strong>{$t['yourTicket']}</strong><br>
<strong>{$t['ticketType']}</strong> {{ ticket.name }}<br>
<strong>{$t['price']}</strong> {{ ticket.price }}<br>
{% if attendee.seat %}<strong>{$t['seat']}</strong> {{ attendee.seat }}<br>{% endif %}
<strong>{$t['attendee']}</strong> {{ attendee.name }}<br>

<strong>💡{$t['remember']}</strong> {$t['haveTicketReady']}<br>

{$t['contactOrganizer']}<br>

LIQUID
            ],
        ];
    }
}
