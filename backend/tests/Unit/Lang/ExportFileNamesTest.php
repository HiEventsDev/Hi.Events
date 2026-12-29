<?php

namespace Tests\Unit\Lang;

use HiEvents\Locale;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ExportFileNamesTest extends TestCase
{
    private const FILE_NAMES = [
        'affiliates',
        'attendees',
        'check_in_summary',
        'event',
        'events_performance',
        'invoice',
        'orders',
        'platform_fees',
        'product-purchases',
        'revenue_summary',
        'run-sheet',
        'tax_summary',
    ];

    #[DataProvider('locales')]
    public function test_translated_file_names_are_safe_in_a_content_disposition_header(string $locale): void
    {
        foreach (self::FILE_NAMES as $name) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_-]+$/', __($name, locale: $locale), "$locale: $name");
        }
    }

    public static function locales(): array
    {
        $locales = Locale::getSupportedLocales();

        return array_combine($locales, array_map(static fn (string $locale): array => [$locale], $locales));
    }
}
