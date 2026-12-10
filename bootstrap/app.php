<?php

use App\Http\Controllers\Member\LicenseDocumentController;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\DisableRememberMe;
use App\Http\Middleware\EnsureMemberArea;
use App\Http\Middleware\EnsurePartnerArea;
use App\Http\Middleware\RejectDisabledAccounts;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Webauthn\Exception\WebauthnException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::group([], base_path('routes/health.php'));
            Route::group([], base_path('routes/security.php'));
            Route::middleware('throttle:120,1')->group(base_path('routes/machine.php'));
            Route::group([], base_path('routes/member.php'));
            Route::group([], base_path('routes/partner.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);

        $middleware->alias(['auth.api-key' => AuthenticateApiKey::class]);

        $middleware->web(append: [
            DisableRememberMe::class,
            // A disabled account is signed out on its next request (App\Auth\AccountAccess).
            RejectDisabledAccounts::class,
        ]);

        // The member area answers 404 while it is off, before "auth" could redirect to sign-in.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureMemberArea::class);
        // The partner area likewise.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsurePartnerArea::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The default message embeds the query bindings (emails, NPNs, ...). Log the SQL with
        // placeholders only, so no member data reaches the logs.
        $exceptions->report(function (QueryException $e) {
            Log::error('Database query failed', [
                'exception' => $e::class,
                'code' => $e->getCode(),
                'connection' => $e->getConnectionName(),
                'sql' => $e->getSql(),
            ]);

            return false;
        });

        // An upload larger than PHP's post_max_size is refused before there is a session, so the
        // upload page is told by a query parameter.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if (! $request->is('member/license-documents')) {
                return null;
            }

            return $request->expectsJson()
                ? response()->json(['message' => LicenseDocumentController::TOO_LARGE], 413)
                : redirect()->route('member.license-documents.upload', ['too_large' => 1]);
        });

        // A passkey answer that does not check out (wrong or expired challenge, another site's
        // origin, a bad signature): the library throws, which would be a 500. It is the person's
        // attempt that failed, and the page says so (public/portal/passkey.js). Not logged: the
        // message can name what was sent.
        $exceptions->dontReport(WebauthnException::class);
        $exceptions->render(fn (WebauthnException $e) => response()->json([
            'message' => 'That passkey could not be verified. Try again.',
            'errors' => ['credential' => ['That passkey could not be verified. Try again.']],
        ], 422));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
