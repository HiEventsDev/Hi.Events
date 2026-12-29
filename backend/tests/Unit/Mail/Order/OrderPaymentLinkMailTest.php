<?php

namespace Tests\Unit\Mail\Order;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrderDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Mail\Order\OrderPaymentLinkMail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderPaymentLinkMailTest extends TestCase
{
    #[DataProvider('languages')]
    public function test_the_payment_deadline_is_in_the_current_language_and_the_events_timezone(string $locale, string $deadline): void
    {
        app()->setLocale($locale);

        $mail = new OrderPaymentLinkMail(
            order: (new OrderDomainObject)->setReservedUntil('2026-11-12 18:00:00')->setTotalGross(25)->setCurrency('USD'),
            event: (new EventDomainObject)->setId(10)->setTitle('Jazz Nights')->setTimezone('America/New_York'),
            organizer: (new OrganizerDomainObject)->setName('Organizer'),
            eventSettings: (new EventSettingDomainObject)->setSupportEmail('support@example.com'),
            paymentLinkUrl: 'https://example.test/pay',
        );

        $this->assertSame($deadline, $mail->content()->with['payByFormatted']);
    }

    public static function languages(): array
    {
        return [
            'English' => ['en', 'Thursday, November 12 · 1:00 PM EST'],
            'Spanish' => ['es', 'jueves, 12 de noviembre de 2026 · 13:00 EST'],
        ];
    }
}
