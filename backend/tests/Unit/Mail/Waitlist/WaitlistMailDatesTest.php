<?php

namespace Tests\Unit\Mail\Waitlist;

use HiEvents\DomainObjects\EventDomainObject;
use HiEvents\DomainObjects\EventOccurrenceDomainObject;
use HiEvents\DomainObjects\EventSettingDomainObject;
use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\WaitlistEntryDomainObject;
use HiEvents\Mail\Waitlist\WaitlistConfirmationMail;
use HiEvents\Mail\Waitlist\WaitlistOfferExpiredMail;
use HiEvents\Mail\Waitlist\WaitlistOfferMail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WaitlistMailDatesTest extends TestCase
{
    #[DataProvider('languages')]
    public function test_every_waitlist_email_gives_the_event_date_in_the_current_language(string $locale, string $occurrenceDate): void
    {
        app()->setLocale($locale);

        $this->assertSame($occurrenceDate, $this->offerMail()->content()->with['occurrenceDateFormatted']);
        foreach ([WaitlistConfirmationMail::class, WaitlistOfferExpiredMail::class] as $mail) {
            $this->assertSame($occurrenceDate, (new $mail(...$this->arguments()))->content()->with['occurrenceDateFormatted'], $mail);
        }
    }

    public static function languages(): array
    {
        return [
            'English' => ['en', 'Thursday, November 12 · 1:00 PM'],
            'Spanish' => ['es', 'jueves, 12 de noviembre de 2026 · 13:00'],
            'German' => ['de', 'Donnerstag, 12. November 2026 · 13:00'],
        ];
    }

    public function test_the_offer_says_when_it_expires_in_the_current_language(): void
    {
        $expiry = fn () => $this->offerMail()->content()->with['offerExpiresAtFormatted'];

        $this->assertSame('November 10, 2026 at 9:30 AM (UTC)', $expiry());

        app()->setLocale('es');
        $this->assertSame('10 de noviembre de 2026 a las 9:30 (UTC)', $expiry());
    }

    private function offerMail(): WaitlistOfferMail
    {
        return new WaitlistOfferMail(...$this->arguments(), orderShortId: 'o_short', sessionIdentifier: 'session');
    }

    private function arguments(): array
    {
        return [
            'entry' => (new WaitlistEntryDomainObject)->setOfferExpiresAt('2026-11-10 09:30:00'),
            'event' => (new EventDomainObject)->setId(10)->setTitle('Jazz Nights')->setTimezone('America/New_York'),
            'product' => null,
            'productPrice' => null,
            'organizer' => (new OrganizerDomainObject)->setName('Organizer'),
            'eventSettings' => (new EventSettingDomainObject)->setSupportEmail('support@example.com'),
            'occurrence' => (new EventOccurrenceDomainObject)->setId(1)->setStartDate('2026-11-12 18:00:00'),
        ];
    }
}
