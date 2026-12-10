<?php

use App\Http\Controllers\Security\SignInVerificationController;
use App\Http\Controllers\Security\TwoFactorSetupController;
use Illuminate\Support\Facades\Route;
use Laravel\Passkeys\Http\Controllers\PasskeyLoginController;

/*
 * Two-factor setup for members, staff and partner logins: the first method
 * (App\Http\Middleware\RequireTwoFactor sends people here), and adding or removing one later.
 * Only a signed-in person, on their own account.
 */
Route::middleware(['web', 'auth'])
    ->prefix('security/setup-2fa')
    ->name('security.two-factor')
    ->controller(TwoFactorSetupController::class)
    ->group(function () {
        Route::get('/', 'intro');
        Route::post('/', 'start')->middleware('throttle:two-factor-setup')->name('.start');

        // Authenticator app.
        Route::get('scan', 'scan')->name('.scan');
        Route::get('verify', 'verifyForm')->name('.verify');
        Route::post('verify', 'verify')->middleware('throttle:two-factor-setup')->name('.confirm');

        // Passkey (public/portal/passkey.js talks to the two POST routes).
        Route::get('passkey', 'passkey')->name('.passkey');
        Route::post('passkey/options', 'passkeyOptions')->middleware('throttle:30,1')->name('.passkey.options');
        Route::post('passkey', 'passkeyStore')->middleware('throttle:30,1')->name('.passkey.store');
        Route::post('passkeys/{passkey}/remove', 'removePasskey')->middleware('throttle:two-factor-setup')->name('.passkey.remove');

        // Emailed codes.
        Route::get('email', 'email')->name('.email');
        Route::post('email', 'emailConfirm')->middleware('throttle:two-factor-setup')->name('.email.confirm');
        Route::post('email/resend', 'emailResend')->middleware('throttle:two-factor-setup')->name('.email.resend');

        Route::post('methods/{method}/remove', 'remove')->middleware('throttle:two-factor-setup')->name('.remove');

        Route::get('recovery', 'recovery')->name('.recovery');
        Route::get('recovery/download', 'download')->name('.recovery.download');
        Route::post('recovery', 'finish')->name('.finish');
    });

/*
 * Signing in. A passkey replaces the password and the code in one step (it always asks for the
 * device's fingerprint, face or PIN); the routes are laravel/passkeys' own controller, which
 * Fortify leaves unregistered while its passkey feature is off. The second step after a password,
 * for people without an authenticator app: an emailed code or a recovery code.
 */
Route::middleware(['web', 'guest'])->group(function () {
    Route::controller(PasskeyLoginController::class)
        ->prefix('security/passkey')
        ->name('security.passkey')
        ->middleware('throttle:passkey-sign-in')
        ->group(function () {
            Route::get('options', 'index')->name('.options');
            Route::post('/', 'store')->name('.login');
        });

    Route::controller(SignInVerificationController::class)
        ->prefix('security/sign-in')
        ->name('security.sign-in')
        ->group(function () {
            Route::get('/', 'show');
            Route::post('/', 'verify')->middleware('throttle:sign-in-verification')->name('.verify');
            Route::post('resend', 'resend')->middleware('throttle:sign-in-verification')->name('.resend');
        });
});
