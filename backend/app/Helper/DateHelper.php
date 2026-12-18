<?php

namespace HiEvents\Helper;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use HiEvents\Locale;

class DateHelper
{
    public static function convertToUTC(string $eventDate, string $userTimezone): string
    {
        return Carbon::parse($eventDate, $userTimezone)
            ->setTimezone('UTC')
            ->toString();
    }

    public static function convertFromUTC(string $eventDate, string $userTimezone): string
    {
        return Carbon::parse($eventDate, 'UTC')
            ->setTimezone($userTimezone)
            ->toString();
    }

    public static function utcDateIsPast(string $eventDate): bool
    {
        return Carbon::parse($eventDate, 'UTC')->isPast();
    }

    public static function utcDateIsFuture(string $eventDate): bool
    {
        return Carbon::parse($eventDate, 'UTC')->isFuture();
    }

    /**
     * "July 1, 2026" in English, "1 de julio de 2026" in Spanish.
     */
    public static function formatDate(?CarbonInterface $date): string
    {
        return $date === null ? '' : self::formatLocalized($date, 'LL');
    }

    /**
     * "7:00 PM" in English, "19:00" in Spanish.
     */
    public static function formatTime(?CarbonInterface $date): string
    {
        return $date === null ? '' : self::formatLocalized($date, 'LT');
    }

    /**
     * "Wednesday, July 1 · 7:00 PM" in English. Other languages include the year, because their
     * word order comes from the locale's full date format.
     */
    public static function formatWeekdayDateTime(CarbonInterface $date): string
    {
        return self::formatLocalized($date, app()->getLocale() === Locale::EN->value ? 'dddd, MMMM D · LT' : 'dddd, LL · LT');
    }

    /**
     * Formats a date in the current language. Use Carbon's locale formats (LL, ll, LT), which put the
     * day, month and year in each language's order.
     */
    public static function formatLocalized(CarbonInterface $date, string $isoFormat): string
    {
        $locale = app()->getLocale();

        // Carbon's Finnish formats already include the weekday
        if ($locale === Locale::FI->value) {
            $isoFormat = preg_replace('/^d{3,4}, (?=ll)/i', '', $isoFormat);
        }

        // "se" is Swedish here, but Northern Sami in Carbon
        return $date->copy()
            ->locale($locale === Locale::SE->value ? 'sv' : $locale)
            ->isoFormat($isoFormat);
    }
}
