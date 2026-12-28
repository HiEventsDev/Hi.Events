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

    public static function formatDate(?CarbonInterface $date): string
    {
        return $date === null ? '' : self::formatLocalized($date, 'LL');
    }

    public static function formatTime(?CarbonInterface $date): string
    {
        return $date === null ? '' : self::formatLocalized($date, 'LT');
    }

    public static function formatWeekdayDateTime(CarbonInterface $date): string
    {
        return self::formatLocalized($date, app()->getLocale() === Locale::EN->value ? 'dddd, MMMM D · LT' : 'dddd, LL · LT');
    }

    public static function formatLocalized(CarbonInterface $date, string $isoFormat): string
    {
        $locale = app()->getLocale();

        if ($locale === Locale::FI->value) {
            $isoFormat = self::withoutWeekdayBeforeFinnishDate($isoFormat);
        }

        return $date->copy()
            ->locale(self::carbonLocale($locale))
            ->isoFormat($isoFormat);
    }

    private static function withoutWeekdayBeforeFinnishDate(string $isoFormat): string
    {
        return preg_replace('/^d{3,4}, (?=ll)/i', '', $isoFormat);
    }

    private static function carbonLocale(string $locale): string
    {
        return match (Locale::tryFrom($locale)) {
            null => Locale::EN->value,
            Locale::SE => 'sv',
            default => $locale,
        };
    }
}
