<?php

namespace Tests\Feature\Http\Middleware;

use HiEvents\Exceptions\CrossSiteCookieRequestException;
use HiEvents\Helper\CorsAllowedOrigins;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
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

        Route::middleware('api')->post('cross-site-probe', fn (): array => ['authenticated' => Auth::check()]);
    }

    public function test_a_write_to_a_route_without_sign_in_from_another_site_goes_through_signed_out(): void
    {
        $this->postProbeWithCookie('https://attacker.example')
            ->assertOk()
            ->assertExactJson(['authenticated' => false]);
    }

    public function test_a_write_to_a_route_without_sign_in_from_the_frontend_keeps_the_signed_in_member(): void
    {
        $this->postProbeWithCookie(self::FRONTEND_ORIGIN)
            ->assertOk()
            ->assertExactJson(['authenticated' => true]);
    }

    public function test_logging_out_from_another_site_is_not_refused(): void
    {
        [$owner, $accountId] = $this->createAccountOwner();

        $this->withCredentials()
            ->withUnencryptedCookie('token', $this->tokenFor($owner, $accountId))
            ->postJson('/auth/logout', [], ['Origin' => 'https://attacker.example'])
            ->assertSuccessful();
    }

    public function test_a_same_origin_fetch_is_trusted_whatever_the_host(): void
    {
        $this->postWithCookie(['Origin' => 'https://proxied.example', 'Sec-Fetch-Site' => 'same-origin'])->assertSuccessful();
    }

    public function test_a_same_site_fetch_from_another_origin_is_refused(): void
    {
        $this->postWithCookie(['Origin' => 'https://other.example', 'Sec-Fetch-Site' => 'same-site'])->assertForbidden();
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

    private function postProbeWithCookie(string $origin): TestResponse
    {
        [$owner, $accountId] = $this->createAccountOwner();

        return $this->withCredentials()
            ->withUnencryptedCookie('token', $this->tokenFor($owner, $accountId))
            ->postJson('/cross-site-probe', [], ['Origin' => $origin]);
    }
}
