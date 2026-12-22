<?php

namespace Tests\Unit\Services\Domain\TicketTransfer;

use HiEvents\DomainObjects\AttendeeDomainObject;
use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventOccurrenceDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\ProductDomainObject;
use HiEvents\DomainObjects\TicketTransferDomainObject;
use HiEvents\Mail\TicketTransfer\TicketTransferInvitationMail;
use HiEvents\Services\Domain\TicketTransfer\DTO\TicketTransferContextDTO;
use HiEvents\Services\Domain\TicketTransfer\TicketTransferMailService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TicketTransferMailServiceTest extends TestCase
{
    public function test_the_invitation_gives_the_deadline_in_the_recipients_language(): void
    {
        Mail::fake();

        $event = (new EventDomainObject)
            ->setId(10)
            ->setTitle('Winter Ball')
            ->setTimezone('America/New_York')
            ->setOrganizer((new OrganizerDomainObject)->setId(1)->setName('Ball Committee'))
            ->setEventSettings((new EventSettingDomainObject)->setSupportEmail('help@example.test'));
        $transfer = (new TicketTransferDomainObject)
            ->setRecipientEmail('recipient@example.test')
            ->setSenderEmail('buyer@example.test')
            ->setLocale('es')
            ->setExpiresAt('2026-11-12 18:00:00');

        app(TicketTransferMailService::class)->sendInvitation(new TicketTransferContextDTO(
            event: $event,
            order: new OrderDomainObject,
            attendee: new AttendeeDomainObject,
            product: (new ProductDomainObject)->setTitle('General Admission'),
            occurrence: new EventOccurrenceDomainObject,
            transfers: collect([$transfer]),
            is_checked_in: false,
            has_open_listing: false,
        ), $transfer, 'tt_token');

        $html = null;
        $send = function (TicketTransferInvitationMail $mail) use (&$html) {
            $html = $mail->render();

            return $mail->hasTo('recipient@example.test') && $mail->locale === 'es';
        };
        $this->assertTrue(
            Mail::sent(TicketTransferInvitationMail::class, $send)->isNotEmpty()
            || Mail::queued(TicketTransferInvitationMail::class, $send)->isNotEmpty(),
        );
        $this->assertStringContainsString('jueves, 12 de noviembre de 2026 · 13:00', $html);
        $this->assertSame('en', app()->getLocale());
    }
}
