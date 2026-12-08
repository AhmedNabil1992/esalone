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

class AuthenticateWithPinTool extends Tool
{
    protected string $name = 'authenticate_with_pin';

    protected string $description = 'Authenticate a customer using their registered phone number and 4-6 digit quick PIN to receive a short-lived booking session access_token.';

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'phone' => $schema->string()->description('Customer registered phone number (local or international format).')->required(),
            'pin' => $schema->string()->description('Customer 4-6 digit quick PIN.')->required(),
            'client_name' => $schema->string()->description('Optional AI agent display name (e.g., ChatGPT, Claude).'),
        ];
    }

    public function handle(Request $request, AgentBookingAuthService $authService): Response|ResponseFactory
    {
        try {
            return Response::structured($authService->authenticateWithPin(
                phone: (string) $request->get('phone', ''),
                pin: (string) $request->get('pin', ''),
                clientName: (string) ($request->get('client_name') ?? 'AI Agent'),
            ));
        } catch (ValidationException $exception) {
            return Response::error(collect($exception->errors())->flatten()->implode(' '));
        }
    }
}
