<?php

use App\Http\Controllers\Partner\AccountController;
use App\Http\Controllers\Partner\DashboardController;
use App\Http\Controllers\Partner\LogoController;
use App\Http\Controllers\Partner\ShareKitController;
use App\Http\Controllers\Partner\StaffResultsController;
use App\Http\Middleware\EnsurePartnerArea;
use App\Http\Middleware\RequireTwoFactor;
use Illuminate\Support\Facades\Route;

/*
 * Partner area (Partner Pages brief, "Page 3"): logins of MGA/FMO partners only, behind
 * PARTNER_AREA_ENABLED, two-factor authentication as everywhere else. Each login sees its own
 * partner: the partner is always taken from the signed-in user, never from the address.
 */
Route::middleware(['web', EnsurePartnerArea::class, 'auth', RequireTwoFactor::class])
    ->prefix('partner')
    ->name('partner.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'show'])->name('dashboard');
        Route::get('report/{month}', [DashboardController::class, 'report'])
            ->where('month', '[0-9]{4}-(?:0[1-9]|1[0-2])')
            ->middleware('throttle:20,1')
            ->name('report');

        Route::get('share-kit', [ShareKitController::class, 'show'])->name('share-kit');
        Route::get('share-kit/qr.{format}', [ShareKitController::class, 'qr'])
            ->whereIn('format', ['png', 'svg'])
            ->middleware('throttle:30,1')
            ->name('share-kit.qr');
        Route::get('share-kit/flyer.pdf', [ShareKitController::class, 'flyer'])
            ->middleware('throttle:20,1')
            ->name('share-kit.flyer');

        Route::get('account', [AccountController::class, 'show'])->name('account');
        Route::patch('account', [AccountController::class, 'update'])->middleware('throttle:20,1')->name('account.update');
        Route::post('account/logo', [AccountController::class, 'storeLogo'])->middleware('throttle:10,1')->name('account.logo');
        Route::delete('account/logo', [AccountController::class, 'destroyLogo'])->middleware('throttle:10,1')->name('account.logo.destroy');
        Route::patch('account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1')->name('account.password');
    });

/*
 * Staff: a partner's results as the partner sees them, opened from the partner code in Nova
 * (policy: partner-codes.view), and the partner's logo for the partner and for staff. Open
 * whatever PARTNER_AREA_ENABLED says: staff may prepare a partner before partners can sign in.
 */
Route::middleware(['web', 'auth', RequireTwoFactor::class])->group(function () {
    Route::get('partner-results/{partnerCode}', [StaffResultsController::class, 'show'])
        ->whereNumber('partnerCode')
        ->name('partner-results.show');
    Route::get('partner-results/{partnerCode}/report/{month}', [StaffResultsController::class, 'report'])
        ->whereNumber('partnerCode')
        ->where('month', '[0-9]{4}-(?:0[1-9]|1[0-2])')
        ->middleware('throttle:20,1')
        ->name('partner-results.report');

    Route::get('partner-logo/{partnerCode}', LogoController::class)
        ->whereNumber('partnerCode')
        ->middleware('throttle:60,1')
        ->name('partner-logo');
});
