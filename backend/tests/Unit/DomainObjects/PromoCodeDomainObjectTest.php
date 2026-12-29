<?php

namespace Tests\Unit\DomainObjects;

use Carbon\Carbon;
use HiEvents\DomainObjects\PromoCodeDomainObject;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PromoCodeDomainObjectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-27 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[DataProvider('dateWindows')]
    public function test_a_code_is_valid_only_between_its_start_and_expiry_dates(?string $startDate, ?string $expiryDate, bool $expected): void
    {
        $promoCode = (new PromoCodeDomainObject)
            ->setStartDate($startDate)
            ->setExpiryDate($expiryDate);

        $this->assertSame($expected, $promoCode->isValid());
    }

    public static function dateWindows(): array
    {
        return [
            'no dates' => [null, null, true],
            'starts later' => ['2026-11-27 12:00:01', null, false],
            'starts now' => ['2026-11-27 12:00:00', null, true],
            'started earlier' => ['2026-11-26 00:00:00', null, true],
            'starts later and expires after that' => ['2026-11-28 00:00:00', '2026-11-30 00:00:00', false],
            'inside the window' => ['2026-11-26 00:00:00', '2026-11-30 00:00:00', true],
            'after the window' => ['2026-11-20 00:00:00', '2026-11-26 00:00:00', false],
        ];
    }
}
