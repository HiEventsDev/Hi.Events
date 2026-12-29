<?php

namespace HiEvents\Http\Middleware;

use Closure;
use HiEvents\Exceptions\CrossSiteCookieRequestException;
use HiEvents\Helper\CorsAllowedOrigins;
use HiEvents\Services\Domain\Auth\AuthUserService;
use Illuminate\Http\Request;

class RefuseCrossSiteCookieWrites
{
    private const string AUTH_COOKIE = 'token';

    public function __construct(
        private readonly AuthUserService $authUserService,
    ) {}

    /**
     * @throws CrossSiteCookieRequestException
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if ($this->isCookieAuthenticatedWrite($request) && ! $this->comesFromTrustedOrigin($request)) {
            if ($this->routeRequiresAuthentication($request)) {
                throw new CrossSiteCookieRequestException;
            }

            $this->authUserService->treatRequestAsAnonymous($request);
        }

        return $next($request);
    }

    private function isCookieAuthenticatedWrite(Request $request): bool
    {
        return ! $request->isMethodSafe()
            && $request->cookies->has(self::AUTH_COOKIE)
            && $request->bearerToken() === null;
    }

    private function routeRequiresAuthentication(Request $request): bool
    {
        return collect($request->route()?->gatherMiddleware() ?? [])
            ->contains(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'auth:'));
    }

    private function comesFromTrustedOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin');

        if ($origin === null || $request->headers->get('Sec-Fetch-Site') === 'same-origin') {
            return true;
        }

        $allowedOrigins = (array) config('cors.allowed_origins');

        if (in_array(CorsAllowedOrigins::WILDCARD, $allowedOrigins, true) || in_array($origin, $allowedOrigins, true)) {
            return true;
        }

        $originHost = parse_url($origin, PHP_URL_HOST);

        return is_string($originHost) && strcasecmp($originHost, $request->getHost()) === 0;
    }
}
