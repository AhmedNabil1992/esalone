<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Models\Tenant\Customer;
use App\Services\Tenant\AgentBooking\AgentBookingAuthService;
use Laravel\Mcp\Request;

trait ResolvesAgentActor
{
    protected function resolveCustomer(
        Request $request,
        AgentBookingAuthService $authService,
        string $requiredScope,
    ): Customer {
        $argToken = $request->get('access_token');
        $bearer = is_string($argToken) && trim($argToken) !== ''
            ? $argToken
            : request()->bearerToken();

        $phone = $request->get('phone');
        $pin = $request->get('pin');

        return $authService->resolveCustomerForAction(
            bearerToken: is_string($bearer) ? $bearer : null,
            requiredScope: $requiredScope,
            phone: is_string($phone) ? $phone : null,
            pin: is_string($pin) ? $pin : null,
        );
    }
}
