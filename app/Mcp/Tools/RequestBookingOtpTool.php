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

class RequestBookingOtpTool extends Tool
{
    protected string $name = 'request_booking_otp';

    protected string $description = 'Send a 6-digit confirmation OTP and one-tap approval link to the customer WhatsApp using only their phone number (no PIN required). Optionally attach pending booking details so verifying confirms the booking immediately.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'phone' => $schema->string()->description('Customer registered phone number.')->required(),
            'branch_id' => $schema->integer()->description('Optional branch ID for pending booking.'),
            'service_ids' => $schema->array()->items($schema->integer())->description('Optional service IDs for pending booking.'),
            'package_ids' => $schema->array()->items($schema->integer())->description('Optional package IDs for pending booking.'),
            'staff_member_id' => $schema->integer()->description('Optional staff member ID.'),
            'start_at' => $schema->string()->description('Optional ISO-8601 or YYYY-MM-DD HH:MM start time in salon timezone.'),
            'notes' => $schema->string()->description('Optional booking notes.'),
        ];
    }

    public function handle(Request $request, AgentBookingAuthService $authService): Response|ResponseFactory
    {
        try {
            $pendingBooking = null;
            if ($request->get('start_at') && ($request->get('service_ids') || $request->get('package_ids'))) {
                $pendingBooking = array_filter([
                    'branch_id' => $request->get('branch_id'),
                    'service_ids' => $request->get('service_ids'),
                    'package_ids' => $request->get('package_ids'),
                    'staff_member_id' => $request->get('staff_member_id'),
                    'start_at' => $request->get('start_at'),
                    'notes' => $request->get('notes'),
                ], static fn (mixed $value): bool => $value !== null);
            }

            return Response::structured($authService->requestOtp(
                phone: (string) $request->get('phone', ''),
                pendingBooking: $pendingBooking,
            ));
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        }
    }
}
