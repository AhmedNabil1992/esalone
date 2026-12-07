<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AppleWalletPassController;
use App\Http\Controllers\Tenant\AppleWalletUpdateController;
use App\Http\Controllers\Tenant\GoogleWalletPassController;
use App\Http\Controllers\Tenant\ImpersonateUserController;
use App\Http\Controllers\Tenant\LandingPageController;
use App\Http\Controllers\Tenant\PrintOrderPrepareController;
use App\Http\Controllers\Tenant\PrintPlayInvoiceController;
use App\Http\Controllers\Tenant\PrintShiftCloseController;
use App\Http\Controllers\Tenant\PublicBookingController;
use App\Http\Controllers\Tenant\PublicInvoiceController;
use App\Http\Controllers\Tenant\QuickOpenShiftController;
use App\Http\Controllers\Tenant\WalletAutoLoginController;
use App\Http\Controllers\Tenant\WalletHubController;
use App\Http\Controllers\Tenant\WalletOnboardingController;
use App\Http\Controllers\Tenant\WalletQuickBookingController;
use App\Http\Controllers\Tenant\WalletVisitArtworkController;
use App\Http\Middleware\EnsureTenantIsActive;
use App\Models\Tenant\Customer;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
|
*/

Route::get('/customer/wallet/artwork/v1/{theme}/{style}/{slots}/{filled}.png', WalletVisitArtworkController::class)
    ->whereNumber(['slots', 'filled'])
    ->middleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class, EnsureTenantIsActive::class, 'throttle:120,1'])
    ->name('tenant.customer.wallet.artwork');

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    EnsureTenantIsActive::class,
])->group(function () {
    Broadcast::routes();

    Route::get('/', [LandingPageController::class, 'index'])
        ->name('tenant.landing');

    Route::get('/bookings/create', [PublicBookingController::class, 'create'])
        ->name('tenant.bookings.create');

    Route::middleware('throttle:5,1')->post('/bookings', [PublicBookingController::class, 'store'])
        ->name('tenant.bookings.store');

    Route::get('/bookings/confirmation/{token}', [PublicBookingController::class, 'confirmation'])
        ->where('token', '[a-f0-9]{64}')
        ->name('tenant.bookings.confirmation');

    Route::middleware('throttle:5,1')->post('/bookings/confirmation/{token}/cancel', [PublicBookingController::class, 'cancel'])
        ->where('token', '[a-f0-9]{64}')
        ->name('tenant.bookings.cancel');

    Route::middleware('throttle:10,1')->post('/bookings/confirmation/{token}/wallet', [PublicBookingController::class, 'issueWallet'])
        ->where('token', '[a-f0-9]{64}')
        ->name('tenant.bookings.wallet');

    Route::get('/menu', [LandingPageController::class, 'menu'])
        ->name('tenant.menu');

    Route::post('/convert-points', [LandingPageController::class, 'convertPoints'])
        ->name('tenant.customer.convert-points');

    Route::middleware('throttle:20,1')->group(function (): void {
        Route::get('/wallet/join', [WalletOnboardingController::class, 'show'])
            ->name('tenant.wallet.join');
        Route::post('/wallet/join', [WalletOnboardingController::class, 'store'])
            ->name('tenant.wallet.join.store');
    });

    Route::get('/wallet/access/{payload}', WalletAutoLoginController::class)
        ->where('payload', '[A-Za-z0-9_-]{32,512}')
        ->middleware('throttle:30,1')
        ->name('tenant.wallet.auto-login');

    Route::prefix('/wallet/{token}')
        ->where(['token' => '[a-f0-9]{64}'])
        ->middleware('throttle:30,1')
        ->group(function (): void {
            Route::get('/', [WalletHubController::class, 'show'])
                ->name('tenant.wallet.hub');
            Route::post('/profile', [WalletHubController::class, 'updateProfile'])
                ->name('tenant.wallet.profile');
            Route::post('/alerts', [WalletHubController::class, 'updateAlerts'])
                ->name('tenant.wallet.alerts');
            Route::post('/convert-points', [WalletHubController::class, 'convertPoints'])
                ->name('tenant.wallet.convert-points');
            Route::get('/book', [WalletQuickBookingController::class, 'create'])
                ->name('tenant.wallet.book');
            Route::post('/book', [WalletQuickBookingController::class, 'store'])
                ->name('tenant.wallet.book.store');
            Route::get('/google', [GoogleWalletPassController::class, 'fromToken'])
                ->middleware('throttle:10,1')
                ->name('tenant.wallet.google');
            Route::get('/apple', [AppleWalletPassController::class, 'fromToken'])
                ->middleware('throttle:10,1')
                ->name('tenant.wallet.apple');
        });

    Route::get('/customer/wallet/google', [GoogleWalletPassController::class, 'fromCustomer'])
        ->middleware('throttle:10,1')->name('tenant.customer.wallet.google');

    Route::post('/customer/wallet/alerts', function (Request $request) {
        $customer = auth()->guard('customer')->user();
        abort_unless($customer instanceof Customer && $customer->is_active, 403);
        $request->validate([
            'enabled' => ['required', 'boolean'],
            'provider' => ['required', 'in:apple,google'],
            'return_to' => ['nullable', 'in:dashboard'],
        ]);
        DB::connection('tenant')->table('wallet_passes')
            ->where('customer_id', $customer->id)->where('provider', $request->input('provider'))
            ->update(['offer_alerts' => $request->boolean('enabled'), 'updated_at' => now()]);

        return redirect()->to(route(
            $request->input('return_to') === 'dashboard' ? 'filament.customer.pages.dashboard' : 'tenant.landing',
            absolute: false,
        ));
    })->middleware('throttle:10,1')->name('tenant.customer.wallet.alerts');

    Route::get('/customer/wallet/apple', [AppleWalletPassController::class, 'fromCustomer'])
        ->middleware('throttle:10,1')->name('tenant.customer.wallet.apple');

    Route::prefix('customer/wallet/apple/service/v1')
        ->middleware('throttle:60,1')
        ->withoutMiddleware(PreventRequestForgery::class)
        ->group(function (): void {
            Route::post('/devices/{device}/registrations/{type}/{serial}', [AppleWalletUpdateController::class, 'register'])
                ->where('device', '[A-Za-z0-9_-]{1,128}')->where('serial', '[a-f0-9]{64}');
            Route::delete('/devices/{device}/registrations/{type}/{serial}', [AppleWalletUpdateController::class, 'unregister'])
                ->where('device', '[A-Za-z0-9_-]{1,128}')->where('serial', '[a-f0-9]{64}');
            Route::get('/devices/{device}/registrations/{type}', [AppleWalletUpdateController::class, 'changes']);
            Route::get('/passes/{type}/{serial}', [AppleWalletUpdateController::class, 'download'])
                ->where('serial', '[a-f0-9]{64}');
            Route::post('/log', fn () => response()->noContent());
        });

    Route::get('/invoice/view/{invoice}/{token}', PublicInvoiceController::class)
        ->name('tenant.invoices.public-view');

    Route::middleware('throttle:10,1')->get('/impersonate/{token}', ImpersonateUserController::class)
        ->name('tenant.impersonate');

    Route::middleware('auth')->get('/tenant/invoices/{invoice}/print', PrintPlayInvoiceController::class)
        ->name('tenant.invoices.print');

    Route::middleware('auth')->get('/tenant/order-prepares/print', [PrintOrderPrepareController::class, 'print'])
        ->name('tenant.order-prepares.print');

    Route::middleware('auth')->get('/tenant/shifts/{shift}/print-close', PrintShiftCloseController::class)
        ->name('tenant.shifts.print-close');

    Route::middleware('auth')->post('/tenant/shifts/quick-open', QuickOpenShiftController::class)
        ->name('tenant.shifts.quick-open');

});
