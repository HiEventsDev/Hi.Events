<?php

declare(strict_types=1);

namespace HiEvents\Http\Middleware;

use Closure;
use HiEvents\Http\ResponseCodes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RejectPublishedSecrets
{
    private const array PUBLISHED_APP_KEY_HASHES = [
        '60f22912a825da0bacf4ed6151431187cf49df3ae397b0839d575cb2ccbf6498',
        '4b74226f8d39e117fe0c13485c2234856fe638becb7e2b80e7160b99a3e963b9',
        'af993ec226140a63f0ce8c82121c6e768c92773b4806d5d97572a4f44a7f5728',
        'aeb6dc4d8fef8e92080d3f8ee1caa1299fdd2e7676eb2245627be1217b74fb1a',
    ];

    private const array PUBLISHED_JWT_SECRET_HASHES = [
        'c09a77c1b6e533249ed20f3de449c2ebec7610d0256f2a408cfe7797b23fae72',
        '6a3fa3a3754bfc320c4a631e8cca8360e4fcc9ccbdaec917746d17e4b4d7a2a9',
        '4b74226f8d39e117fe0c13485c2234856fe638becb7e2b80e7160b99a3e963b9',
        'aeb6dc4d8fef8e92080d3f8ee1caa1299fdd2e7676eb2245627be1217b74fb1a',
        '2dc0ad6a310beec792cb501a621a5a13237be9ed35e98e6a2a6673c7608baae3',
    ];

    private const array DEVELOPMENT_APP_KEY_HASHES = [
        '127a79734cf4cf87e6ab3ff0fc3205bd198c9a7df2ac9ca9372cf6975cddb736',
        '43dbc0bfbce0e74ef7a987beb59d78a1d75d8a118788ae15ebfd68c98a69493d',
    ];

    private const array DEVELOPMENT_JWT_SECRET_HASHES = [
        '85ac53d32f7eb28653e2e00cd3200fed9c26b0f8b5eb19cf54e1c75f95e4bef2',
        '84301098b6b305d21dec055d6b0cf2d52ca9c101c21ee51e8e35981134a7bc1a',
    ];

    private const array DEVELOPMENT_ENVIRONMENTS = ['local', 'testing', 'e2e'];

    public function handle(Request $request, Closure $next): mixed
    {
        if ($this->isPublished(config('jwt.secret'), self::PUBLISHED_JWT_SECRET_HASHES, self::DEVELOPMENT_JWT_SECRET_HASHES)) {
            Log::critical('Refusing requests: JWT_SECRET holds a value published in the Hi.Events repository. On a manual install, run `php artisan jwt:secret --force` and restart. On Docker, set a new JWT_SECRET (for example from `openssl rand -base64 32`) in the environment or .env file your compose file reads, then run `docker compose up -d`.');

            return response()->noContent(ResponseCodes::HTTP_SERVICE_UNAVAILABLE);
        }

        if ($this->isPublished(config('app.key'), self::PUBLISHED_APP_KEY_HASHES, self::DEVELOPMENT_APP_KEY_HASHES)) {
            Log::critical('Refusing requests: APP_KEY holds a value published in the Hi.Events repository. Generate a new key (`php artisan key:generate --show`, or `echo base64:$(openssl rand -base64 32)`), set it as APP_KEY, and move the old value to APP_PREVIOUS_KEYS so saved two-factor, SSO and SMS secrets still decrypt. Then restart.');

            return response()->noContent(ResponseCodes::HTTP_SERVICE_UNAVAILABLE);
        }

        return $next($request);
    }

    /**
     * @param  string[]  $publishedHashes
     * @param  string[]  $developmentHashes
     */
    private function isPublished(mixed $secret, array $publishedHashes, array $developmentHashes): bool
    {
        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $hash = hash('sha256', $secret);

        if (in_array($hash, $publishedHashes, true)) {
            return true;
        }

        return in_array($hash, $developmentHashes, true) && ! app()->environment(self::DEVELOPMENT_ENVIRONMENTS);
    }
}
