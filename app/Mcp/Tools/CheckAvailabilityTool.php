<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Tenant\AgentBooking\AgentBookingService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Throwable;

class CheckAvailabilityTool extends Tool
{
    protected string $name = 'check_availability';

    protected string $description = 'Check available appointment time slots in the salon local timezone for a given branch, date (YYYY-MM-DD), services/packages, and optional staff member.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->integer()->description('Branch ID.')->required(),
            'date' => $schema->string()->description('Date in YYYY-MM-DD format in the salon local timezone.')->required(),
            'service_ids' => $schema->array()->items($schema->integer())->description('Optional list of service IDs.'),
            'package_ids' => $schema->array()->items($schema->integer())->description('Optional list of package IDs.'),
            'staff_member_id' => $schema->integer()->description('Optional preferred staff member ID.'),
        ];
    }

    public function handle(Request $request, AgentBookingService $bookingService): Response|ResponseFactory
    {
        try {
            $branchId = (int) $request->get('branch_id');
            $date = (string) $request->get('date', '');
            $serviceIds = array_values(array_map('intval', (array) $request->get('service_ids', [])));
            $packageIds = array_values(array_map('intval', (array) $request->get('package_ids', [])));
            $staffId = $request->get('staff_member_id');

            return Response::structured($bookingService->checkAvailability(
                branchId: $branchId,
                date: $date,
                serviceIds: $serviceIds,
                packageIds: $packageIds,
                staffMemberId: is_numeric($staffId) ? (int) $staffId : null,
            ));
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        } catch (Throwable $exception) {
            return Response::error($exception->getMessage());
        }
    }
}
