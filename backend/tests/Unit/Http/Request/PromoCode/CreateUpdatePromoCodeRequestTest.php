<?php

namespace Tests\Unit\Http\Request\PromoCode;

use HiEvents\Http\Request\PromoCode\CreateUpdatePromoCodeRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateUpdatePromoCodeRequestTest extends TestCase
{
    #[DataProvider('dates')]
    public function test_the_start_date_must_come_before_the_expiry_date(array $dates, array $expectedErrorFields): void
    {
        $data = ['code' => 'blackfriday', 'discount_type' => 'NONE', ...$dates];
        $request = CreateUpdatePromoCodeRequest::create('/', 'POST', $data);

        $validator = Validator::make($data, $request->rules());

        $this->assertSame($expectedErrorFields, array_keys($validator->errors()->toArray()));
    }

    public static function dates(): array
    {
        return [
            'neither' => [[], []],
            'both null' => [['start_date' => null, 'expiry_date' => null], []],
            'only a start date' => [['start_date' => '2026-11-27T00:00'], []],
            'start date with a null expiry date' => [['start_date' => '2026-11-27T00:00', 'expiry_date' => null], []],
            'only an expiry date' => [['expiry_date' => '2026-11-30T23:59'], []],
            'start before expiry' => [['start_date' => '2026-11-27T00:00', 'expiry_date' => '2026-11-30T23:59'], []],
            'start equal to expiry' => [['start_date' => '2026-11-27T00:00', 'expiry_date' => '2026-11-27T00:00'], ['start_date']],
            'start after expiry' => [['start_date' => '2026-12-01T00:00', 'expiry_date' => '2026-11-30T23:59'], ['start_date']],
            'not a date' => [['start_date' => 'soon'], ['start_date']],
        ];
    }
}
