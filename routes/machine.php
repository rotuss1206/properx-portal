<?php

use App\Http\Controllers\Api\IntakeController;
use App\Http\Controllers\Api\ServiceAccountController;
use App\Http\Controllers\Api\SmartModeWebhookController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Stateless machine-to-machine endpoints: no session, cookies or CSRF.
| Rate limited (see bootstrap/app.php).
*/

// Stripe is authenticated by its signature only, verified in the controller (it needs the
// raw body); processing is audited as the API Service account. No API key.
// Its own, higher rate limit instead of the machine API's 120 per minute.
Route::post('/api/webhooks/stripe', StripeWebhookController::class)
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:stripe-webhook')
    ->name('webhooks.stripe');

// Paid applications from the marketing site, authenticated by their HMAC signature in the
// controller (it needs the raw body). Off (404) unless INTAKE_ENABLED.
Route::post('/api/intake/individual', [IntakeController::class, 'individual'])
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:intake')
    ->name('intake.individual');

// The license copy uploaded with a paid application (after the application itself).
Route::post('/api/intake/license-copy', [IntakeController::class, 'licenseCopy'])
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:intake')
    ->name('intake.license-copy');

// An individual subscription canceled on the marketing site (the 24-month rule).
Route::post('/api/intake/cancellation', [IntakeController::class, 'cancellation'])
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:intake')
    ->name('intake.cancellation');

// "My agency" on properx.org/apply: a prefilled enrollment draft and a one-time link to it.
Route::post('/api/intake/agency-start', [IntakeController::class, 'agencyStart'])
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:agency-handoff')
    ->name('intake.agency-start');

// "Yes, keep me in the loop" on a partner's page on properx.org (the partner area's opt-in count).
Route::post('/api/intake/partner-opt-in', [IntakeController::class, 'partnerOptIn'])
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:intake')
    ->name('intake.partner-opt-in');

// The same opt-ins from SmartMode CRM, where they are kept today: a shared secret in a header.
// Off (404) until SMARTMODE_WEBHOOK_SECRET is set.
Route::post('/api/webhooks/smartmode/opt-in', SmartModeWebhookController::class)
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:intake')
    ->name('webhooks.smartmode.opt-in');

// Someone enrolled in group health on my-benefits.net (the partner area's enrollment count):
// signed like the calls above, with that site's own secret (BENEFITS_INTAKE_SECRET).
Route::post('/api/intake/benefit-enrollment', [IntakeController::class, 'benefitEnrollment'])
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:intake')
    ->name('intake.benefit-enrollment');

Route::post('/api/intake/ping', [IntakeController::class, 'ping'])
    ->withoutMiddleware('throttle:120,1')
    ->middleware('throttle:intake')
    ->name('intake.ping');

// Calls from automation authenticated with the API Service key (Spec 3.7, 8).
Route::middleware('auth.api-key')->prefix('api/service')->name('api.service.')->group(function () {
    Route::get('/whoami', ServiceAccountController::class)->name('whoami');
});
