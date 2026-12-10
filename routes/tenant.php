<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\AgentBookingApiController;
use App\Http\Controllers\Tenant\AgentOAuthController;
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
use App\Mcp\Servers\SalonBookingMcpServer;
use App\Models\Tenant\Customer;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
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
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    EnsureTenantIsActive::class,
    'throttle:60,1',
])->group(function (): void {
    if (class_exists(Mcp::class)) {
        Mcp::web('/mcp/booking', SalonBookingMcpServer::class)
            ->withoutMiddleware(PreventRequestForgery::class);
    }

    Route::get('/llms.txt', [AgentBookingApiController::class, 'llmsTxt'])
        ->name('tenant.agent.llms');

    Route::get('/.well-known/oauth-protected-resource', [AgentOAuthController::class, 'protectedResourceMetadata'])
        ->name('tenant.oauth.protected-resource');
    Route::get('/.well-known/oauth-protected-resource/{path}', [AgentOAuthController::class, 'protectedResourceMetadata'])
        ->where('path', '.*')
        ->name('tenant.oauth.protected-resource.nested');
    Route::get('/.well-known/oauth-authorization-server', [AgentOAuthController::class, 'authorizationServerMetadata'])
        ->name('tenant.oauth.authorization-server');

    Route::post('/oauth/register', [AgentOAuthController::class, 'register'])
        ->withoutMiddleware(PreventRequestForgery::class)
        ->name('tenant.oauth.register');
    Route::post('/oauth/token', [AgentOAuthController::class, 'token'])
        ->withoutMiddleware(PreventRequestForgery::class)
        ->name('tenant.oauth.token');

    Route::prefix('/api/agent/v1')->group(function (): void {
        Route::get('/openapi.json', [AgentBookingApiController::class, 'openApi'])->name('tenant.agent.openapi');
        Route::get('/salon', [AgentBookingApiController::class, 'salonInfo'])->name('tenant.agent.salon');
        Route::get('/catalog', [AgentBookingApiController::class, 'catalog'])->name('tenant.agent.catalog');
        Route::get('/availability', [AgentBookingApiController::class, 'availability'])->name('tenant.agent.availability');

        Route::middleware('throttle:15,1')->post('/auth/pin', [AgentBookingApiController::class, 'authPin'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->name('tenant.agent.auth.pin');
        Route::middleware('throttle:10,1')->post('/auth/otp/request', [AgentBookingApiController::class, 'requestOtp'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->name('tenant.agent.auth.otp.request');
        Route::middleware('throttle:15,1')->post('/auth/otp/verify', [AgentBookingApiController::class, 'verifyOtp'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->name('tenant.agent.auth.otp.verify');

        Route::post('/appointments', [AgentBookingApiController::class, 'book'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->name('tenant.agent.appointments.store');
        Route::get('/appointments', [AgentBookingApiController::class, 'listAppointments'])
            ->name('tenant.agent.appointments.index');
        Route::delete('/appointments/{appointment}', [AgentBookingApiController::class, 'cancelAppointment'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->name('tenant.agent.appointments.destroy');
        Route::get('/loyalty', [AgentBookingApiController::class, 'loyalty'])
            ->name('tenant.agent.loyalty');
    });
});

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    EnsureTenantIsActive::class,
])->group(function () {
    Route::get('/oauth/authorize', [AgentOAuthController::class, 'showAuthorize'])
        ->name('tenant.oauth.authorize');
    Route::post('/oauth/authorize', [AgentOAuthController::class, 'approveAuthorize'])
        ->name('tenant.oauth.authorize.approve');
    Route::get('/agent/confirm/{token}', [AgentBookingApiController::class, 'confirmByWhatsAppToken'])
        ->where('token', '[a-f0-9]{64}')
        ->name('tenant.agent.confirm');
    Route::get('/ai-booking', [AgentBookingApiController::class, 'connectPage'])
        ->name('tenant.agent.connect-page');
    Broadcast::routes();

    Route::get('/', [LandingPageController::class, 'index'])
        ->name('tenant.landing');

    Route::get('/bookings/create', [PublicBookingController::class, 'create'])
        ->name('tenant.bookings.create');

    Route::middleware('throttle:60,1')->get('/bookings/availability', [PublicBookingController::class, 'availability'])
        ->name('tenant.bookings.availability');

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
            Route::post('/ai-agent/toggle', [WalletHubController::class, 'toggleAiAgent'])
                ->name('tenant.wallet.ai-agent.toggle');
            Route::get('/ai-agent/connect/{platform}', [WalletHubController::class, 'connectAiAgent'])
                ->whereIn('platform', ['claude', 'chatgpt', 'gemini', 'ai_studio'])
                ->name('tenant.wallet.ai-agent.connect');
            Route::post('/ai-agent/tokens', [WalletHubController::class, 'createAiAgentToken'])
                ->name('tenant.wallet.ai-agent.tokens.create');
            Route::delete('/ai-agent/tokens/{tokenId}', [WalletHubController::class, 'revokeAiAgentToken'])
                ->name('tenant.wallet.ai-agent.tokens.revoke');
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
