<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Tenant\AgentBooking\AgentBookingService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class ListServicesAndPackagesTool extends Tool
{
    protected string $name = 'list_services_and_packages';

    protected string $description = 'List active salon services, packages (such as groom/bride bundles), prices, durations, and staff members.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->integer()->description('Optional branch ID to filter services and packages.'),
            'category' => $schema->string()->description('Optional service category filter (barber, hair, massage, spa, skin, nails, makeup, laser, groom_bride).'),
        ];
    }

    public function handle(Request $request, AgentBookingService $bookingService): Response|ResponseFactory
    {
        $branchId = $request->get('branch_id');
        $category = $request->get('category');

        return Response::structured($bookingService->listCatalog(
            branchId: is_numeric($branchId) ? (int) $branchId : null,
            category: is_string($category) ? $category : null,
        ));
    }
}
