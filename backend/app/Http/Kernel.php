<?php

namespace HiEvents\Http;

use HiEvents\Enterprise\BoxOffice\Http\Middleware\AuthenticateBoxOfficeSession;
use HiEvents\Enterprise\Licensing\Http\Middleware\ApplyLicenceSimulation;
use HiEvents\Enterprise\Licensing\Http\Middleware\RequireLicensedFeature;
use HiEvents\Http\Middleware\ApplySsrClientIp;
use HiEvents\Http\Middleware\Authenticate;
use HiEvents\Http\Middleware\CacheGuestJsonResponse;
use HiEvents\Http\Middleware\EncryptCookies;
use HiEvents\Http\Middleware\EnforceAccountUserAccess;
use HiEvents\Http\Middleware\EnsureAccountIsNotPendingDeletion;
use HiEvents\Http\Middleware\EnsureAccountIsNotSuspended;
use HiEvents\Http\Middleware\EnsureLifecycleEmailsAvailable;
use HiEvents\Http\Middleware\EnsureOrderBelongsToEvent;
use HiEvents\Http\Middleware\EnsureTokenNotRevoked;
use HiEvents\Http\Middleware\EnsureTwoFactorEnrolled;
use HiEvents\Http\Middleware\HandleDeprecatedTimezones;
use HiEvents\Http\Middleware\LogImpersonationMiddleware;
use HiEvents\Http\Middleware\PreventRequestForgery;
use HiEvents\Http\Middleware\PreventRequestsDuringMaintenance;
use HiEvents\Http\Middleware\RedirectIfAuthenticated;
use HiEvents\Http\Middleware\RefuseCrossSiteCookieWrites;
use HiEvents\Http\Middleware\RejectPublishedSecrets;
use HiEvents\Http\Middleware\SetAccountContext;
use HiEvents\Http\Middleware\SetUserLocaleMiddleware;
use HiEvents\Http\Middleware\TrimStrings;
use HiEvents\Http\Middleware\TrustProxies;
use HiEvents\Http\Middleware\VaporBinaryResponseMiddleware;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Middleware\SetCacheHeaders;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        TrustProxies::class,
        ApplySsrClientIp::class,
        HandleCors::class,
        RejectPublishedSecrets::class,
        PreventRequestsDuringMaintenance::class,
        ValidatePostSize::class,
        TrimStrings::class,
        ConvertEmptyStringsToNull::class,
        HandleDeprecatedTimezones::class,
        VaporBinaryResponseMiddleware::class,
        ApplyLicenceSimulation::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            SubstituteBindings::class,
        ],

        'api' => [
            ThrottleRequests::class.':api',
            RefuseCrossSiteCookieWrites::class,
            SubstituteBindings::class,
            EnsureTokenNotRevoked::class,
            EnsureAccountIsNotSuspended::class,
            SetAccountContext::class,
            EnsureAccountIsNotPendingDeletion::class,
            EnforceAccountUserAccess::class,
            EnsureTwoFactorEnrolled::class,
            SetUserLocaleMiddleware::class,
            LogImpersonationMiddleware::class,
        ],
    ];

    /**
     * The application's middleware aliases.
     *
     * Aliases may be used instead of class names to conveniently assign middleware to routes and groups.
     *
     * @var array<string, class-string|string>
     */
    protected $middlewareAliases = [
        'auth' => Authenticate::class,
        'auth.basic' => AuthenticateWithBasicAuth::class,
        'box-office.session' => AuthenticateBoxOfficeSession::class,
        'ee.licensed' => RequireLicensedFeature::class,
        'order.event' => EnsureOrderBelongsToEvent::class,
        'lifecycle-emails' => EnsureLifecycleEmailsAvailable::class,
        'auth.session' => AuthenticateSession::class,
        'cache.guest' => CacheGuestJsonResponse::class,
        'cache.headers' => SetCacheHeaders::class,
        'can' => Authorize::class,
        'guest' => RedirectIfAuthenticated::class,
        'password.confirm' => RequirePassword::class,
        'throttle' => ThrottleRequests::class,
        'verified' => EnsureEmailIsVerified::class,
    ];
}
