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

class GetMyLoyaltyTool extends Tool
{
    use ResolvesAgentActor;

    protected string $name = 'get_my_loyalty';

    protected string $description = 'Read the authenticated customer loyalty tier, available balance, points, and visit progress.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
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
            $customer = $this->resolveCustomer($request, $authService, 'booking:read');

            return Response::structured($bookingService->getLoyaltySummary($customer));
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        }
    }
}
