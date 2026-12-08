<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\AuthenticateWithPinTool;
use App\Mcp\Tools\BookAppointmentTool;
use App\Mcp\Tools\CancelAppointmentTool;
use App\Mcp\Tools\CheckAvailabilityTool;
use App\Mcp\Tools\GetMyLoyaltyTool;
use App\Mcp\Tools\GetSalonInfoTool;
use App\Mcp\Tools\ListMyAppointmentsTool;
use App\Mcp\Tools\ListServicesAndPackagesTool;
use App\Mcp\Tools\RequestBookingOtpTool;
use App\Mcp\Tools\VerifyBookingOtpTool;
use Laravel\Mcp\Server;

class SalonBookingMcpServer extends Server
{
    protected string $name = 'Salon Booking MCP Server';

    protected string $version = '1.0.0';

    protected string $instructions = <<<'MARKDOWN'
        This MCP server lets personal AI agents browse salon services and packages, check live slot availability, and book or manage appointments on behalf of a customer.

        Recommended flow:
        1. Call `get_salon_info` and `list_services_and_packages` to learn branches, currency, timezone, services, and packages.
        2. Call `check_availability` for the desired branch and date (`YYYY-MM-DD`).
        3. Authenticate the customer using any enabled method:
           - OAuth 2.1 Bearer token (`Authorization: Bearer ...`)
           - Phone + quick PIN via `authenticate_with_pin` (or pass `phone` + `pin` directly to `book_appointment`)
           - Phone-only WhatsApp OTP via `request_booking_otp` then `verify_booking_otp`
        4. Call `book_appointment` with an `idempotency_key` to prevent duplicate bookings.
    MARKDOWN;

    /**
     * @var array<int, class-string<Server\Tool>>
     */
    protected array $tools = [
        GetSalonInfoTool::class,
        ListServicesAndPackagesTool::class,
        CheckAvailabilityTool::class,
        AuthenticateWithPinTool::class,
        RequestBookingOtpTool::class,
        VerifyBookingOtpTool::class,
        BookAppointmentTool::class,
        ListMyAppointmentsTool::class,
        CancelAppointmentTool::class,
        GetMyLoyaltyTool::class,
    ];
}
