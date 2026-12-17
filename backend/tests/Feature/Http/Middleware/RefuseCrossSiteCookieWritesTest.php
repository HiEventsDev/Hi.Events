<?php

namespace Tests\Feature\Http\Middleware;

use HiEvents\Exceptions\CrossSiteCookieRequestException;
use HiEvents\Helper\CorsAllowedOrigins;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsAccountUsers;
use Tests\TestCase;

class RefuseCrossSiteCookieWritesTest extends TestCase
{
    use ActsAsAccountUsers;
    use DatabaseTransactions;

    private const FRONTEND_ORIGIN = 'https://app.example.com';

    private const ORGANIZER = ['name' => 'Forged', 'email' => 'forged@example.com', 'currency' => 'USD', 'timezone' => 'UTC'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['cors.allowed_origins' => [self::FRONTEND_ORIGIN]]);
    }

    public function test_a_cookie_authenticated_write_from_another_site_is_refused(): void
    {
        $response = $this->postWithCookie(['Origin' => 'https://attacker.example']);

        $response->assertForbidden()->assertJsonPath('error_code', CrossSiteCookieRequestException::ERROR_CODE);
        $this->assertDatabaseMissing('organizers', ['email' => self::ORGANIZER['email']]);
    }

    public function test_an_opaque_origin_is_refused(): void
    {
        $this->postWithCookie(['Origin' => 'null'])->assertForbidden();
    }

    public function test_a_cookie_authenticated_write_from_the_frontend_is_allowed(): void
    {
        $this->postWithCookie(['Origin' => self::FRONTEND_ORIGIN])->assertSuccessful();
    }

    public function test_a_cookie_authenticated_write_from_the_api_host_is_allowed(): void
    {
        $this->postWithCookie(['Origin' => 'http://localhost'])->assertSuccessful();
    }

    public function test_a_cookie_authenticated_write_without_an_origin_is_allowed(): void
    {
        $this->postWithCookie([])->assertSuccessful();
    }

    public function test_a_bearer_authenticated_write_from_another_site_is_allowed(): void
    {
        [$owner, $accountId] = $this->createAccountOwner();

        $this->postJson('/organizers', self::ORGANIZER, $this->headersFor($owner, $accountId) + ['Origin' => 'https://attacker.example'])
            ->assertSuccessful();
    }

    public function test_installs_without_a_known_frontend_keep_accepting_any_origin(): void
    {
        config(['cors.allowed_origins' => [CorsAllowedOrigins::WILDCARD]]);

        $this->postWithCookie(['Origin' => 'https://attacker.example'])->assertSuccessful();
    }

    public function test_a_cookie_authenticated_read_from_another_site_is_allowed(): void
    {
        [$owner, $accountId] = $this->createAccountOwner();

        $this->withCredentials()
            ->withUnencryptedCookie('token', $this->tokenFor($owner, $accountId))
            ->getJson('/organizers', ['Origin' => 'https://attacker.example'])
            ->assertOk();
    }

    private function postWithCookie(array $headers): TestResponse
    {
        [$owner, $accountId] = $this->createAccountOwner();

        return $this->withCredentials()
            ->withUnencryptedCookie('token', $this->tokenFor($owner, $accountId))
            ->postJson('/organizers', self::ORGANIZER, $headers);
    }
}
