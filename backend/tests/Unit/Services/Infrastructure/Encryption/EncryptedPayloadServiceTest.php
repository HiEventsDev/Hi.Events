<?php

namespace Tests\Unit\Services\Infrastructure\Encryption;

use Carbon\Carbon;
use HiEvents\DomainObjects\Enums\EncryptedPayloadPurpose;
use HiEvents\Services\Infrastructure\Encryption\EncryptedPayloadService;
use HiEvents\Services\Infrastructure\Encryption\Exception\DecryptionFailedException;
use HiEvents\Services\Infrastructure\Encryption\Exception\EncryptedPayloadExpiredException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Encryption\Encrypter as RealEncrypter;
use Mockery as m;
use Tests\TestCase;

class EncryptedPayloadServiceTest extends TestCase
{
    private Encrypter $encrypter;

    private EncryptedPayloadService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->encrypter = m::mock(Encrypter::class);
        $this->service = new EncryptedPayloadService($this->encrypter);
    }

    public function test_encrypt_payload(): void
    {
        $payload = ['data' => 'test'];
        $encryptedPayload = 'encryptedString';
        $expiry = Carbon::now()->addHours(1);

        $this->encrypter->shouldReceive('encrypt')->once()
            ->with(m::on(fn (array $sealed): bool => $sealed['purpose'] === 'EMAIL_CHANGE' && $sealed['data'] === 'test'))
            ->andReturn($encryptedPayload);

        $result = $this->service->encryptPayload($payload, EncryptedPayloadPurpose::EMAIL_CHANGE, $expiry);

        $this->assertEquals($encryptedPayload, $result);
    }

    public function test_decrypt_payload_success(): void
    {
        $encryptedPayload = 'encryptedString';
        $decryptedPayload = ['data' => 'test', 'purpose' => 'INVITATION', 'exp' => Carbon::now()->addHours(1)->toIso8601String()];

        $this->encrypter->shouldReceive('decrypt')->once()->with($encryptedPayload, false)->andReturn(serialize($decryptedPayload));

        $result = $this->service->decryptPayload($encryptedPayload, EncryptedPayloadPurpose::INVITATION);

        $this->assertEquals($decryptedPayload, $result);
    }

    public function test_decrypt_payload_expired_exception(): void
    {
        $this->expectException(EncryptedPayloadExpiredException::class);

        $encryptedPayload = 'encryptedString';
        $expiredPayload = ['data' => 'test', 'purpose' => 'INVITATION', 'exp' => Carbon::now()->subMinutes(1)->toIso8601String()];

        $this->encrypter->shouldReceive('decrypt')->once()->andReturn(serialize($expiredPayload));

        $this->service->decryptPayload($encryptedPayload, EncryptedPayloadPurpose::INVITATION);
    }

    public function test_decrypt_payload_decryption_failed_exception(): void
    {
        $this->expectException(DecryptionFailedException::class);

        $encryptedPayload = 'encryptedString';

        $this->encrypter->shouldReceive('decrypt')->once()->andThrow(new DecryptException);

        $this->service->decryptPayload($encryptedPayload, EncryptedPayloadPurpose::INVITATION);
    }

    public function test_decrypt_payload_rejects_a_payload_issued_for_another_purpose(): void
    {
        $this->expectException(DecryptionFailedException::class);

        $this->encrypter->shouldReceive('decrypt')->once()->andReturn(serialize([
            'id' => 1,
            'email' => 'new@example.com',
            'purpose' => 'EMAIL_CHANGE',
            'exp' => Carbon::now()->addHours(1)->toIso8601String(),
        ]));

        $this->service->decryptPayload('encryptedString', EncryptedPayloadPurpose::EMAIL_CONFIRMATION);
    }

    public function test_decrypt_payload_reads_the_purpose_of_a_payload_issued_before_purposes_existed(): void
    {
        $exp = Carbon::now()->addHours(1)->toIso8601String();
        $this->encrypter->shouldReceive('decrypt')->andReturn(
            serialize(['id' => 1, 'email' => 'new@example.com', 'exp' => $exp]),
            serialize(['id' => 1, 'exp' => $exp]),
            serialize(['user_id' => 1, 'account_id' => 2, 'exp' => $exp]),
            serialize(['id' => 1, 'email' => 'new@example.com', 'exp' => $exp]),
        );

        $this->assertSame(1, $this->service->decryptPayload('a', EncryptedPayloadPurpose::EMAIL_CHANGE)['id']);
        $this->assertSame(1, $this->service->decryptPayload('b', EncryptedPayloadPurpose::EMAIL_CONFIRMATION)['id']);
        $this->assertSame(2, $this->service->decryptPayload('c', EncryptedPayloadPurpose::INVITATION)['account_id']);

        $this->expectException(DecryptionFailedException::class);
        $this->service->decryptPayload('d', EncryptedPayloadPurpose::EMAIL_CONFIRMATION);
    }

    public function test_tokens_issued_by_the_service_still_decrypt(): void
    {
        $service = new EncryptedPayloadService(new RealEncrypter(random_bytes(32), 'aes-256-cbc'));

        $token = $service->encryptPayload(['user_id' => 7, 'account_id' => 3], EncryptedPayloadPurpose::INVITATION);

        $this->assertSame(7, $service->decryptPayload($token, EncryptedPayloadPurpose::INVITATION)['user_id']);
    }

    public function test_objects_inside_a_payload_are_never_instantiated(): void
    {
        $encrypter = new RealEncrypter(random_bytes(32), 'aes-256-cbc');
        $service = new EncryptedPayloadService($encrypter);
        EncryptedPayloadWakeupProbe::$wokenUp = false;

        $token = $encrypter->encrypt([
            'user_id' => 7,
            'purpose' => EncryptedPayloadPurpose::INVITATION->value,
            'exp' => Carbon::now()->addHour()->toIso8601String(),
            'object' => new EncryptedPayloadWakeupProbe,
        ]);

        $payload = $service->decryptPayload($token, EncryptedPayloadPurpose::INVITATION);

        $this->assertFalse(EncryptedPayloadWakeupProbe::$wokenUp);
        $this->assertNotInstanceOf(EncryptedPayloadWakeupProbe::class, $payload['object']);
    }

    public function test_a_payload_that_is_not_a_serialized_array_is_rejected(): void
    {
        $encrypter = new RealEncrypter(random_bytes(32), 'aes-256-cbc');
        $service = new EncryptedPayloadService($encrypter);

        $this->expectException(DecryptionFailedException::class);

        $service->decryptPayload($encrypter->encryptString('not serialized'), EncryptedPayloadPurpose::INVITATION);
    }
}

class EncryptedPayloadWakeupProbe
{
    public static bool $wokenUp = false;

    public function __wakeup(): void
    {
        self::$wokenUp = true;
    }
}
