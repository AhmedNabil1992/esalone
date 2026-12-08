<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Models\Tenant\OAuthAgentClient;
use App\Services\Tenant\AgentBooking\AgentBookingAuthService;
use App\Services\Tenant\AgentBooking\AgentBookingSettings;
use App\Services\Tenant\GoogleWalletDesign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AgentOAuthController extends Controller
{
    public function protectedResourceMetadata(Request $request, string $path = ''): JsonResponse
    {
        $origin = $request->getSchemeAndHttpHost() ?: url('/');

        return response()->json([
            'resource' => $path !== '' ? $origin.'/'.ltrim($path, '/') : $origin.'/mcp/booking',
            'authorization_servers' => [$origin],
            'scopes_supported' => AgentBookingAuthService::DEFAULT_SCOPES,
        ]);
    }

    public function authorizationServerMetadata(Request $request): JsonResponse
    {
        $origin = $request->getSchemeAndHttpHost() ?: url('/');

        return response()->json([
            'issuer' => $origin,
            'authorization_endpoint' => $origin.'/oauth/authorize',
            'token_endpoint' => $origin.'/oauth/token',
            'registration_endpoint' => $origin.'/oauth/register',
            'response_types_supported' => ['code'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => AgentBookingAuthService::DEFAULT_SCOPES,
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'],
        ]);
    }

    public function register(Request $request, AgentBookingAuthService $authService): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'client_name' => ['required', 'string', 'max:120'],
            'redirect_uris' => ['required', 'array', 'min:1', 'max:10'],
            'redirect_uris.*' => ['required', 'string', 'max:500'],
        ])->validate();

        $client = $authService->registerOAuthClient(
            clientName: (string) $validated['client_name'],
            redirectUris: array_values(array_map('strval', $validated['redirect_uris'])),
        );

        return response()->json([
            'client_id' => $client->client_id,
            'client_name' => $client->client_name,
            'redirect_uris' => $client->redirect_uris,
            'token_endpoint_auth_method' => 'none',
        ], 201);
    }

    public function showAuthorize(Request $request): Response
    {
        abort_unless(AgentBookingSettings::isEnabled() && AgentBookingSettings::allowOAuthMethod(), 403);

        $validated = Validator::make($request->query(), [
            'client_id' => ['required', 'string', 'max:80'],
            'redirect_uri' => ['required', 'url', 'max:500'],
            'response_type' => ['required', 'in:code'],
            'code_challenge' => ['required', 'string', 'max:128'],
            'code_challenge_method' => ['nullable', 'in:S256'],
            'state' => ['nullable', 'string', 'max:255'],
            'scope' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $client = OAuthAgentClient::query()->where('client_id', $validated['client_id'])->firstOrFail();
        abort_unless($client->allowsRedirectUri((string) $validated['redirect_uri']), 400, 'Redirect URI mismatch.');

        $design = GoogleWalletDesign::resolveConfig();
        $authenticatedCustomer = Auth::guard('customer')->user();

        return response()
            ->view('tenant.agent.oauth-authorize', [
                'client' => $client,
                'params' => $validated,
                'design' => $design,
                'customer' => $authenticatedCustomer instanceof Customer && $authenticatedCustomer->is_active ? $authenticatedCustomer : null,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function approveAuthorize(Request $request, AgentBookingAuthService $authService): RedirectResponse
    {
        abort_unless(AgentBookingSettings::isEnabled() && AgentBookingSettings::allowOAuthMethod(), 403);

        $validated = Validator::make($request->all(), [
            'client_id' => ['required', 'string', 'max:80'],
            'redirect_uri' => ['required', 'url', 'max:500'],
            'code_challenge' => ['required', 'string', 'max:128'],
            'code_challenge_method' => ['nullable', 'in:S256'],
            'state' => ['nullable', 'string', 'max:255'],
            'scope' => ['nullable', 'string', 'max:255'],
            'decision' => ['nullable', 'in:approve,deny'],
            'phone' => ['nullable', 'string', 'max:30'],
            'pin' => ['nullable', 'string', 'max:12'],
        ])->validate();

        if (($validated['decision'] ?? 'approve') === 'deny') {
            $client = OAuthAgentClient::query()->where('client_id', $validated['client_id'])->firstOrFail();
            abort_unless($client->allowsRedirectUri((string) $validated['redirect_uri']), 400, 'Redirect URI mismatch.');

            $redirectUri = (string) $validated['redirect_uri'];
            $separator = str_contains($redirectUri, '?') ? '&' : '?';
            $query = http_build_query(array_filter([
                'error' => 'access_denied',
                'state' => $validated['state'] ?? null,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''));

            return redirect()->away($redirectUri.$separator.$query);
        }

        $customer = Auth::guard('customer')->user();
        if (! $customer instanceof Customer || ! $customer->is_active) {
            $phone = trim((string) ($validated['phone'] ?? ''));
            $pin = trim((string) ($validated['pin'] ?? ''));
            $found = $phone !== '' ? Customer::findByNormalizedPhone($phone) : null;

            if (! $found instanceof Customer || ! $found->is_active || ! filled($found->password) || ! Hash::check($pin, (string) $found->password)) {
                return back()
                    ->withInput($request->except('pin'))
                    ->withErrors(['phone' => 'رقم الهاتف أو رمز الدخول السريع (PIN) غير صحيح.']);
            }

            Auth::guard('customer')->login($found, true);
            $request->session()->regenerate();
            $customer = $found;
        }

        if (($customer->allow_ai_agent_booking ?? true) === false) {
            return back()->withErrors(['phone' => 'تم إيقاف ميزة الحجز عبر المساعد الذكي في حسابك.']);
        }

        $scopes = AgentBookingAuthService::DEFAULT_SCOPES;
        if (filled($validated['scope'] ?? null)) {
            $requested = array_values(array_intersect(
                explode(' ', trim((string) $validated['scope'])),
                AgentBookingAuthService::DEFAULT_SCOPES,
            ));
            if ($requested !== []) {
                $scopes = $requested;
            }
        }

        $code = $authService->issueAuthorizationCode(
            customer: $customer,
            clientId: (string) $validated['client_id'],
            redirectUri: (string) $validated['redirect_uri'],
            codeChallenge: (string) $validated['code_challenge'],
            method: (string) ($validated['code_challenge_method'] ?? 'S256'),
            scopes: $scopes,
        );

        $redirectUri = (string) $validated['redirect_uri'];
        $separator = str_contains($redirectUri, '?') ? '&' : '?';
        $query = http_build_query(array_filter([
            'code' => $code,
            'state' => $validated['state'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        return redirect()->away($redirectUri.$separator.$query);
    }

    public function token(Request $request, AgentBookingAuthService $authService): JsonResponse
    {
        $grantType = (string) $request->input('grant_type', '');

        try {
            if ($grantType === 'authorization_code') {
                $validated = Validator::make($request->all(), [
                    'code' => ['required', 'string'],
                    'client_id' => ['required', 'string'],
                    'redirect_uri' => ['required', 'url'],
                    'code_verifier' => ['required', 'string', 'min:16', 'max:256'],
                ])->validate();

                return response()->json($authService->exchangeAuthorizationCode(
                    code: (string) $validated['code'],
                    clientId: (string) $validated['client_id'],
                    redirectUri: (string) $validated['redirect_uri'],
                    codeVerifier: (string) $validated['code_verifier'],
                ));
            }

            if ($grantType === 'refresh_token') {
                $validated = Validator::make($request->all(), [
                    'refresh_token' => ['required', 'string'],
                    'client_id' => ['nullable', 'string'],
                ])->validate();

                return response()->json($authService->refreshAccessToken(
                    refreshToken: (string) $validated['refresh_token'],
                    clientId: isset($validated['client_id']) ? (string) $validated['client_id'] : null,
                ));
            }

            return response()->json([
                'error' => 'unsupported_grant_type',
                'error_description' => 'Supported grant types: authorization_code, refresh_token.',
            ], 400);
        } catch (ValidationException $exception) {
            return response()->json([
                'error' => 'invalid_grant',
                'error_description' => collect($exception->errors())->flatten()->first() ?? 'Invalid grant.',
            ], 400);
        }
    }
}
