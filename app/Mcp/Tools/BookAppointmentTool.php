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
use Throwable;

class BookAppointmentTool extends Tool
{
    use ResolvesAgentActor;

    protected string $name = 'book_appointment';

    protected string $description = 'Book a salon appointment or package on behalf of the customer. Authenticate via Bearer OAuth/session access_token OR inline phone + PIN.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->integer()->description('Branch ID.')->required(),
            'start_at' => $schema->string()->description('Appointment start time in salon timezone (YYYY-MM-DD HH:MM or ISO-8601).')->required(),
            'service_ids' => $schema->array()->items($schema->integer())->description('List of salon service IDs.'),
            'package_ids' => $schema->array()->items($schema->integer())->description('List of salon package IDs (e.g. Groom Package).'),
            'staff_member_id' => $schema->integer()->description('Optional preferred staff member ID. Leave omitted to auto-assign available staff.'),
            'notes' => $schema->string()->description('Optional notes from the customer.'),
            'idempotency_key' => $schema->string()->description('Optional unique key to prevent duplicate bookings on retry.'),
            'access_token' => $schema->string()->description('Optional session or OAuth Bearer token if not sent in Authorization header.'),
            'phone' => $schema->string()->description('Optional customer phone for inline PIN authentication.'),
            'pin' => $schema->string()->description('Optional 4-6 digit PIN for inline authentication.'),
        ];
    }

    public function handle(
        Request $request,
        AgentBookingAuthService $authService,
        AgentBookingService $bookingService,
    ): Response|ResponseFactory {
        try {
            $customer = $this->resolveCustomer($request, $authService, 'booking:create');
            $idem = $request->get('idempotency_key');

            return Response::structured($bookingService->bookAppointment(
                customer: $customer,
                data: $request->all(),
                idempotencyKey: is_string($idem) && trim($idem) !== '' ? trim($idem) : null,
            ));
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        } catch (Throwable $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
