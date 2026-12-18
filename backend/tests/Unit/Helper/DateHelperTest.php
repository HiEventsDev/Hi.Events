<?php

namespace Tests\Unit\Helper;

use Carbon\Carbon;
use HiEvents\Helper\DateHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DateHelperTest extends TestCase
{
    #[DataProvider('localizedDates')]
    public function test_dates_follow_the_current_language(string $locale, string $date, string $time, string $weekdayDateTime, string $short): void
    {
        app()->setLocale($locale);
        $start = Carbon::parse('2026-07-01 19:00');

        $this->assertSame($date, DateHelper::formatDate($start));
        $this->assertSame($time, DateHelper::formatTime($start));
        $this->assertSame($weekdayDateTime, DateHelper::formatWeekdayDateTime($start));
        $this->assertSame($short, DateHelper::formatLocalized($start, 'ddd, ll · LT'));
    }

    public static function localizedDates(): array
    {
        return [
            'English is unchanged' => ['en', 'July 1, 2026', '7:00 PM', 'Wednesday, July 1 · 7:00 PM', 'Wed, Jul 1, 2026 · 7:00 PM'],
            'Spanish' => ['es', '1 de julio de 2026', '19:00', 'miércoles, 1 de julio de 2026 · 19:00', 'mié., 1 de jul. de 2026 · 19:00'],
            'se is Swedish, not Northern Sami' => ['se', '1 juli 2026', '19:00', 'onsdag, 1 juli 2026 · 19:00', 'ons, 1 jul 2026 · 19:00'],
            'Finnish shows the weekday once' => ['fi', 'keskiviikko 1. heinäkuuta 2026', '19.00', 'keskiviikko 1. heinäkuuta 2026 · 19.00', 'ke 1. heinä 2026 · 19.00'],
        ];
    }

    public function test_a_missing_date_is_empty(): void
    {
        $this->assertSame('', DateHelper::formatDate(null));
        $this->assertSame('', DateHelper::formatTime(null));
    }
}
