<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SystemConfig;
use App\Services\Tenant\AgentBooking\AgentBookingAuthService;
use App\Services\Tenant\AgentBooking\AgentBookingService;
use App\Services\Tenant\AgentBooking\AgentBookingSettings;
use App\Services\Tenant\AgentBooking\AgentConnectLinks;
use App\Services\Tenant\GoogleWalletDesign;
use App\Support\QrSvg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class AgentBookingApiController extends Controller
{
    public function salonInfo(AgentBookingService $bookingService): JsonResponse
    {
        return response()->json($bookingService->getSalonInfo());
    }

    public function catalog(Request $request, AgentBookingService $bookingService): JsonResponse
    {
        $branchId = $request->query('branch_id');
        $category = $request->query('category');

        return response()->json($bookingService->listCatalog(
            branchId: is_numeric($branchId) ? (int) $branchId : null,
            category: is_string($category) ? $category : null,
        ));
    }

    public function availability(Request $request, AgentBookingService $bookingService): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'branch_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer'],
            'package_ids' => ['nullable', 'array'],
            'package_ids.*' => ['integer'],
            'staff_member_id' => ['nullable', 'integer'],
        ])->validate();

        return response()->json($bookingService->checkAvailability(
            branchId: (int) $validated['branch_id'],
            date: (string) $validated['date'],
            serviceIds: array_values(array_map('intval', (array) ($validated['service_ids'] ?? []))),
            packageIds: array_values(array_map('intval', (array) ($validated['package_ids'] ?? []))),
            staffMemberId: isset($validated['staff_member_id']) ? (int) $validated['staff_member_id'] : null,
        ));
    }

    public function authPin(Request $request, AgentBookingAuthService $authService): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'phone' => ['required', 'string', 'min:5', 'max:30'],
            'pin' => ['required', 'string', 'min:4', 'max:12'],
            'client_name' => ['nullable', 'string', 'max:80'],
        ])->validate();

        return response()->json($authService->authenticateWithPin(
            phone: (string) $validated['phone'],
            pin: (string) $validated['pin'],
            clientName: (string) ($validated['client_name'] ?? 'AI Agent'),
        ));
    }

    public function requestOtp(Request $request, AgentBookingAuthService $authService): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'phone' => ['required', 'string', 'min:5', 'max:30'],
            'branch_id' => ['nullable', 'integer'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer'],
            'package_ids' => ['nullable', 'array'],
            'package_ids.*' => ['integer'],
            'staff_member_id' => ['nullable', 'integer'],
            'start_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $pendingBooking = null;
        if (! empty($validated['start_at']) && (! empty($validated['service_ids']) || ! empty($validated['package_ids']))) {
            $pendingBooking = array_filter([
                'branch_id' => $validated['branch_id'] ?? null,
                'service_ids' => $validated['service_ids'] ?? null,
                'package_ids' => $validated['package_ids'] ?? null,
                'staff_member_id' => $validated['staff_member_id'] ?? null,
                'start_at' => $validated['start_at'],
                'notes' => $validated['notes'] ?? null,
            ], static fn (mixed $value): bool => $value !== null);
        }

        return response()->json($authService->requestOtp(
            phone: (string) $validated['phone'],
            pendingBooking: $pendingBooking,
        ));
    }

    public function verifyOtp(Request $request, AgentBookingAuthService $authService): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'phone' => ['required', 'string', 'min:5', 'max:30'],
            'code' => ['required', 'string', 'min:4', 'max:10'],
            'client_name' => ['nullable', 'string', 'max:80'],
        ])->validate();

        return response()->json($authService->verifyOtp(
            phone: (string) $validated['phone'],
            code: (string) $validated['code'],
            clientName: (string) ($validated['client_name'] ?? 'AI Agent (OTP)'),
        ));
    }

    public function book(
        Request $request,
        AgentBookingAuthService $authService,
        AgentBookingService $bookingService,
    ): JsonResponse {
        $customer = $this->authenticateOrFail($request, $authService, 'booking:create');

        $idempotencyKey = $request->header('Idempotency-Key') ?: $request->input('idempotency_key');
        $result = $bookingService->bookAppointment(
            customer: $customer,
            data: $request->all(),
            idempotencyKey: is_string($idempotencyKey) && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null,
        );

        return response()->json($result, 201);
    }

    public function listAppointments(
        Request $request,
        AgentBookingAuthService $authService,
        AgentBookingService $bookingService,
    ): JsonResponse {
        $customer = $this->authenticateOrFail($request, $authService, 'booking:read');

        return response()->json([
            'appointments' => $bookingService->listCustomerAppointments($customer),
        ]);
    }

    public function cancelAppointment(
        Request $request,
        int $appointment,
        AgentBookingAuthService $authService,
        AgentBookingService $bookingService,
    ): JsonResponse {
        $customer = $this->authenticateOrFail($request, $authService, 'booking:cancel');

        return response()->json($bookingService->cancelAppointment($customer, $appointment));
    }

    public function loyalty(
        Request $request,
        AgentBookingAuthService $authService,
        AgentBookingService $bookingService,
    ): JsonResponse {
        $customer = $this->authenticateOrFail($request, $authService, 'booking:read');

        return response()->json($bookingService->getLoyaltySummary($customer));
    }

    public function confirmByWhatsAppToken(string $token, AgentBookingAuthService $authService): Response
    {
        $design = GoogleWalletDesign::resolveConfig();
        $shopName = $design['program_title'];

        try {
            $result = $authService->confirmPendingBookingByToken($token);

            return response()
                ->view('tenant.agent.otp-confirmed', [
                    'success' => true,
                    'design' => $design,
                    'shopName' => $shopName,
                    'appointment' => $result['appointment'],
                    'customer' => $result['customer'],
                    'errorMessage' => null,
                ])
                ->header('Cache-Control', 'private, no-store');
        } catch (Throwable $exception) {
            return response()
                ->view('tenant.agent.otp-confirmed', [
                    'success' => false,
                    'design' => $design,
                    'shopName' => $shopName,
                    'appointment' => null,
                    'customer' => null,
                    'errorMessage' => $exception->getMessage(),
                ], 422)
                ->header('Cache-Control', 'private, no-store');
        }
    }

    public function openApi(Request $request): JsonResponse
    {
        $origin = $request->getSchemeAndHttpHost() ?: url('/');
        $shopName = trim((string) SystemConfig::get('sys_shop_name', 'ESalone')) ?: 'ESalone';

        return response()->json([
            'openapi' => '3.1.0',
            'info' => [
                'title' => "{$shopName} — AI Agent Booking API",
                'version' => '1.0.0',
                'description' => 'Allows personal AI agents to browse services/packages, check availability, and book or manage appointments using Phone+PIN, Phone+WhatsApp OTP, or OAuth 2.1 PKCE.',
            ],
            'servers' => [
                ['url' => $origin],
            ],
            'components' => [
                'securitySchemes' => [
                    'BearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
                    'OAuth2' => [
                        'type' => 'oauth2',
                        'flows' => [
                            'authorizationCode' => [
                                'authorizationUrl' => $origin.'/oauth/authorize',
                                'tokenUrl' => $origin.'/oauth/token',
                                'scopes' => [
                                    'booking:read' => 'Read appointments and loyalty summary',
                                    'booking:create' => 'Book new appointments',
                                    'booking:cancel' => 'Cancel upcoming appointments',
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'paths' => [
                '/api/agent/v1/salon' => [
                    'get' => ['operationId' => 'getSalonInfo', 'summary' => 'Get salon branches, currency, timezone, and supported auth methods', 'responses' => ['200' => ['description' => 'OK']]],
                ],
                '/api/agent/v1/catalog' => [
                    'get' => ['operationId' => 'listCatalog', 'summary' => 'List services, packages, and staff', 'responses' => ['200' => ['description' => 'OK']]],
                ],
                '/api/agent/v1/availability' => [
                    'get' => ['operationId' => 'checkAvailability', 'summary' => 'Check available slots for a date', 'responses' => ['200' => ['description' => 'OK']]],
                ],
                '/api/agent/v1/auth/pin' => [
                    'post' => ['operationId' => 'authWithPin', 'summary' => 'Authenticate with phone and quick PIN', 'responses' => ['200' => ['description' => 'Bearer token issued']]],
                ],
                '/api/agent/v1/auth/otp/request' => [
                    'post' => ['operationId' => 'requestBookingOtp', 'summary' => 'Send 6-digit OTP to customer WhatsApp', 'responses' => ['200' => ['description' => 'OTP dispatched']]],
                ],
                '/api/agent/v1/auth/otp/verify' => [
                    'post' => ['operationId' => 'verifyBookingOtp', 'summary' => 'Verify OTP and finalize optional pending booking', 'responses' => ['200' => ['description' => 'Verified']]],
                ],
                '/api/agent/v1/appointments' => [
                    'get' => ['operationId' => 'listMyAppointments', 'security' => [['BearerAuth' => []], ['OAuth2' => ['booking:read']]], 'responses' => ['200' => ['description' => 'OK']]],
                    'post' => ['operationId' => 'bookAppointment', 'security' => [['BearerAuth' => []], ['OAuth2' => ['booking:create']]], 'responses' => ['201' => ['description' => 'Created']]],
                ],
                '/api/agent/v1/appointments/{appointment}' => [
                    'delete' => ['operationId' => 'cancelAppointment', 'security' => [['BearerAuth' => []], ['OAuth2' => ['booking:cancel']]], 'responses' => ['200' => ['description' => 'Cancelled']]],
                ],
                '/api/agent/v1/loyalty' => [
                    'get' => ['operationId' => 'getMyLoyalty', 'security' => [['BearerAuth' => []], ['OAuth2' => ['booking:read']]], 'responses' => ['200' => ['description' => 'OK']]],
                ],
            ],
        ]);
    }

    public function llmsTxt(Request $request, AgentBookingService $bookingService): Response
    {
        $origin = $request->getSchemeAndHttpHost() ?: url('/');
        $info = $bookingService->getSalonInfo();
        $methods = implode(', ', $info['supported_auth_methods']);

        $body = <<<TEXT
# {$info['shop_name']} — AI Booking Assistant Guide

- Timezone: {$info['timezone']}
- Currency: {$info['currency']} ({$info['currency_symbol']})
- MCP Server Endpoint: {$origin}/mcp/booking
- OpenAPI 3.1 Spec: {$origin}/api/agent/v1/openapi.json
- OAuth 2.1 Discovery: {$origin}/.well-known/oauth-authorization-server
- Supported Customer Auth Methods: {$methods}

## Public Discovery Endpoints (No Auth Required)
- GET {$origin}/api/agent/v1/salon
- GET {$origin}/api/agent/v1/catalog
- GET {$origin}/api/agent/v1/availability?branch_id=1&date=YYYY-MM-DD

## Customer Delegation Endpoints
- Phone + PIN: POST {$origin}/api/agent/v1/auth/pin
- Phone + WhatsApp OTP: POST {$origin}/api/agent/v1/auth/otp/request -> POST {$origin}/api/agent/v1/auth/otp/verify
- OAuth 2.1 + PKCE: GET {$origin}/oauth/authorize -> POST {$origin}/oauth/token
- Book Appointment: POST {$origin}/api/agent/v1/appointments
TEXT;

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function connectPage(): Response
    {
        abort_unless(AgentBookingSettings::isEnabled(), 404);

        $guardUser = Auth::guard('customer')->user();
        $activeCustomer = $guardUser instanceof Customer && $guardUser->is_active ? $guardUser : null;
        $walletToken = $activeCustomer?->ensureWalletToken();

        $design = GoogleWalletDesign::resolveConfig();
        $links = AgentConnectLinks::forCustomer($activeCustomer, $walletToken);
        $qrSvg = QrSvg::make($links['public_page_url'], 132);

        return response()
            ->view('tenant.agent.connect', compact('design', 'links', 'activeCustomer', 'walletToken', 'qrSvg'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function authenticateOrFail(
        Request $request,
        AgentBookingAuthService $authService,
        string $scope,
    ): Customer {
        try {
            return $authService->resolveCustomerForAction(
                bearerToken: $request->bearerToken(),
                requiredScope: $scope,
                phone: is_string($request->input('phone')) ? $request->input('phone') : null,
                pin: is_string($request->input('pin')) ? $request->input('pin') : null,
            );
        } catch (ValidationException $exception) {
            abort(response()->json([
                'message' => collect($exception->errors())->flatten()->first() ?? 'Unauthorized.',
                'errors' => $exception->errors(),
            ], 401));
        }
    }
}
