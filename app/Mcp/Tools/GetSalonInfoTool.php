<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Tenant\AgentBooking\AgentBookingService;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

class GetSalonInfoTool extends Tool
{
    protected string $name = 'get_salon_info';

    protected string $description = 'Get salon details, active branches, currency, timezone, and supported AI authentication methods (pin, otp, oauth).';

    public function handle(Request $request, AgentBookingService $bookingService): Response|ResponseFactory
    {
        return Response::structured($bookingService->getSalonInfo());
    }
}
