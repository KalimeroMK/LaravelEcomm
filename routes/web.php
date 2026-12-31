<?php

declare(strict_types=1);

use App\Http\Controllers\LanguageController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Modules\User\Http\Controllers\Api\AuthController;
use Modules\User\Http\Controllers\MagicLoginController;
use Spatie\Feed\Http\FeedController;
use Spatie\Honeypot\ProtectAgainstSpam;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Non-localized routes and root redirect. All frontend routes with
| locale prefix are defined in Modules/Front/Routes/web.php
|
*/

// Service Worker - serve from root for any path
Route::get('{any}/sw.js', function () {
    $path = public_path('sw.js');
    if (file_exists($path)) {
        return response(file_get_contents($path), 200, [
            'Content-Type' => 'application/javascript',
        ]);
    }
    return response('Not found', 404);
})->where('any', '.*');

Route::get('sw.js', function () {
    $path = public_path('sw.js');
    if (file_exists($path)) {
        return response(file_get_contents($path), 200, [
            'Content-Type' => 'application/javascript',
        ]);
    }
    return response('Not found', 404);
});

// Non-localized routes (must be before localized routes)
Route::get('feed', FeedController::class)->name('feeds.main');
Auth::routes();

// Magic Login
// sendToken mails a login link to whatever address is posted. Unlimited, that
// is a spam relay; the token consumer is limited too so the 50-char token
// cannot be brute-forced.
Route::post('/magic/send', [MagicLoginController::class, 'sendToken'])
    ->middleware(['throttle:auth-email', ProtectAgainstSpam::class])
    ->name('magic.send');
Route::get('/magic/login/{token}', [MagicLoginController::class, 'login'])
    ->middleware('throttle:auth')
    ->name('magic.login');
Route::get('/magic/generate', [MagicLoginController::class, 'showLoginForm'])->name('magic-login.show-login-form');

// Socialite
Route::get('/login/{social}', [AuthController::class, 'socialLogin'])->where(
    'social',
    'twitter|facebook|linkedin|google|github|bitbucket'
);
Route::get('/login/{social}/callback', [AuthController::class, 'handleProviderCallback'])->where(
    'social',
    'twitter|facebook|linkedin|google|github|bitbucket'
);

// Language switch route (for frontend)
Route::get('language/{lang}', [LanguageController::class, 'switchLang'])->name('language.switch');

// Display-currency switch (session only; amounts stay stored in the base currency)
Route::get('currency/{code}', function (string $code) {
    $currency = \Modules\Core\Models\Currency::activeList()->firstWhere('code', strtoupper($code));

    abort_unless($currency !== null, 404);

    session(['currency' => $currency->code]);

    return redirect()->back();
})->name('currency.switch');

// Redirect root to default locale.
// getSafeDefaultLocale() lives in app/Helpers/LocaleHelper.php: this closure is
// serialized into the route cache, which never executes this file again.
Route::get('/', function () {
    return redirect('/' . getSafeDefaultLocale());
});

// URL::defaults() moved to AppServiceProvider::boot() - called from here it only
// ran while the route files were being loaded, so a warm route cache skipped it.

