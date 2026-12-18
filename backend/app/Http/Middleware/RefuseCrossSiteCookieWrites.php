<?php

namespace HiEvents\Http\Middleware;

use Closure;
use HiEvents\Exceptions\CrossSiteCookieRequestException;
use HiEvents\Helper\CorsAllowedOrigins;
use Illuminate\Http\Request;

class RefuseCrossSiteCookieWrites
{
    private const AUTH_COOKIE = 'token';

    /**
     * @throws CrossSiteCookieRequestException
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if ($this->isCookieAuthenticatedWrite($request) && ! $this->comesFromTrustedOrigin($request)) {
            if (! $this->isPublicRoute($request)) {
                throw new CrossSiteCookieRequestException;
            }

            $request->cookies->remove(self::AUTH_COOKIE);
        }

        return $next($request);
    }

    private function isPublicRoute(Request $request): bool
    {
        return str_starts_with($request->route()?->uri() ?? '', 'public/');
    }

    private function isCookieAuthenticatedWrite(Request $request): bool
    {
        return ! $request->isMethodSafe()
            && $request->cookies->has(self::AUTH_COOKIE)
            && $request->bearerToken() === null;
    }

    private function comesFromTrustedOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin');

        if ($origin === null) {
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
