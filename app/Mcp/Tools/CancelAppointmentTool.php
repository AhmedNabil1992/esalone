<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesAgentActor;
use App\Services\Tenant\AgentBooking\AgentBookingAuthService;
use App\Services\Tenant\AgentBooking\AgentBookingService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class CancelAppointmentTool extends Tool
{
    use ResolvesAgentActor;

    protected string $name = 'cancel_appointment';

    protected string $description = 'Cancel an upcoming appointment belonging to the authenticated customer.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'appointment_id' => $schema->integer()->description('ID of the appointment to cancel.')->required(),
            'access_token' => $schema->string()->description('Optional session or OAuth Bearer token.'),
            'phone' => $schema->string()->description('Optional customer phone for inline PIN auth.'),
            'pin' => $schema->string()->description('Optional customer PIN for inline PIN auth.'),
        ];
    }

    public function handle(
        Request $request,
        AgentBookingAuthService $authService,
        AgentBookingService $bookingService,
    ): Response|ResponseFactory {
        try {
            $customer = $this->resolveCustomer($request, $authService, 'booking:cancel');

            return Response::structured($bookingService->cancelAppointment(
                customer: $customer,
                appointmentId: (int) $request->get('appointment_id'),
            ));
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        }
    }
}
