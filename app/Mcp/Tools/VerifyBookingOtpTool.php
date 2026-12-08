<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Tenant\AgentBooking\AgentBookingAuthService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class VerifyBookingOtpTool extends Tool
{
    protected string $name = 'verify_booking_otp';

    protected string $description = 'Verify the 6-digit WhatsApp OTP provided by the customer. Issues a booking session access_token and immediately finalizes any attached pending booking.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'phone' => $schema->string()->description('Customer phone number.')->required(),
            'code' => $schema->string()->description('6-digit OTP code from WhatsApp.')->required(),
            'client_name' => $schema->string()->description('Optional AI agent display name.'),
        ];
    }

    public function handle(Request $request, AgentBookingAuthService $authService): Response|ResponseFactory
    {
        try {
            return Response::structured($authService->verifyOtp(
                phone: (string) $request->get('phone', ''),
                code: (string) $request->get('code', ''),
                clientName: (string) ($request->get('client_name') ?? 'AI Agent (OTP)'),
            ));
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        }
    }
}
