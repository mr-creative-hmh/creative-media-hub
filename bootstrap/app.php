<?php

use App\Http\Middleware\AuthorizeStreamAccess;
use App\Http\Middleware\EnableCrossOriginIsolation;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureJobsWorker;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IssueStreamAccessCookie;
use App\Support\StreamAccessToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');

        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'stream.access' => AuthorizeStreamAccess::class,
            'jobs.worker' => EnsureJobsWorker::class,
        ]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'app_locale', StreamAccessToken::COOKIE]);

        $middleware->validateCsrfTokens(except: ['api/*']);

        $middleware->web(append: [
            EnableCrossOriginIsolation::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            IssueStreamAccessCookie::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
