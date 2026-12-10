<?php

namespace App\Http\Controllers\Tenant;

use App\Actions\Tenant\CancelPublicAppointmentAction;
use App\Actions\Tenant\CreatePublicAppointmentRequestAction;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\SystemConfig;
use App\Scopes\BranchScope;
use App\Services\Tenant\AgentBooking\AgentBookingService;
use App\Services\Tenant\GoogleWalletDesign;
use App\Support\Tenant\TenantClock;
use App\Support\Tenant\TenantLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class PublicBookingController extends Controller
{
    public function create(Request $request): View
    {
        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
        $branchIds = $branches->modelKeys();
        $services = SalonService::query()
            ->withoutGlobalScope(BranchScope::class)
            ->whereIn('branch_id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'branch_id', 'name', 'duration_minutes', 'price']);
        $staffMembers = StaffMember::query()
            ->withoutGlobalScope(BranchScope::class)
            ->whereIn('branch_id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'branch_id', 'name', 'job_title']);

        $offers = collect();
        $hasOffersTable = tenancy()->initialized
            ? Schema::connection('tenant')->hasTable('offers')
            : Schema::hasTable('offers');

        if ($hasOffersTable && $branchIds !== []) {
            $localNow = app(TenantClock::class)->nowLocal();
            $offers = Offer::query()
                ->withoutGlobalScope(BranchScope::class)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->orderBy('priority')
                ->orderBy('id')
                ->get()
                ->filter(fn (Offer $offer): bool => ! $offer->campaignHasExpiredAt($localNow) && $offer->targetedCustomerLevels() === [])
                ->values();
        }

        $salonPackages = SalonPackage::tableExists() && $branchIds !== []
            ? SalonPackage::query()
                ->withoutGlobalScope(BranchScope::class)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->with('packageServices.salonService')
                ->orderBy('name')
                ->get()
            : collect();

        $requestedOffer = $offers->firstWhere('id', $request->integer('offer_id'));
        $requestedService = $services->firstWhere('id', $request->integer('service_id'));
        $requestedPackage = $request->integer('package_id') > 0
            ? $salonPackages->firstWhere('id', $request->integer('package_id'))
            : null;
        $requestedBranchId = $request->integer('branch_id') ?: $requestedOffer?->branch_id ?: $requestedPackage?->branch_id ?: $requestedService?->branch_id;
        $selectedBranch = $branches->firstWhere('id', $requestedBranchId) ?? $branches->first();
        $selectedBranchId = $selectedBranch?->id;

        $preselectedServiceIds = [];
        $preselectedPackageIds = [];
        if ($requestedPackage && (int) $requestedPackage->branch_id === (int) $selectedBranchId) {
            $preselectedPackageIds = [(int) $requestedPackage->id];
        } elseif ($requestedOffer && (int) $requestedOffer->branch_id === (int) $selectedBranchId) {
            $preselectedServiceIds = array_values(array_unique(array_filter([
                ...array_map('intval', $requestedOffer->salon_service_ids ?? []),
                $requestedOffer->reward_salon_service_id ? (int) $requestedOffer->reward_salon_service_id : 0,
            ])));
        } elseif ($requestedService && (int) $requestedService->branch_id === (int) $selectedBranchId) {
            $preselectedServiceIds = [(int) $requestedService->id];
        }

        return view('tenant.bookings.create', [
            'branches' => $branches,
            'services' => $services,
            'staffMembers' => $staffMembers,
            'offers' => $offers,
            'salonPackages' => $salonPackages,
            'selectedBranchId' => $selectedBranchId,
            'preselectedServiceIds' => $preselectedServiceIds,
            'preselectedPackageIds' => $preselectedPackageIds,
            'design' => GoogleWalletDesign::resolveConfig(),
            'currencySymbol' => TenantLocale::currencySymbol(),
            'availabilityUrl' => route('tenant.bookings.availability', absolute: false),
            'timeZone' => (string) SystemConfig::get('sys_system_time_zone', 'Africa/Cairo'),
            'shopName' => (string) SystemConfig::get('sys_shop_name', 'الصالون'),
        ]);
    }

    public function availability(Request $request, AgentBookingService $bookingService): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'branch_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer'],
            'package_ids' => ['nullable', 'array'],
            'package_ids.*' => ['integer'],
            'staff_member_id' => ['nullable', 'integer'],
        ])->validate();

        return response()->json($bookingService->checkAvailability(
            branchId: (int) $validated['branch_id'],
            date: (string) $validated['date'],
            serviceIds: array_values(array_map('intval', (array) ($validated['service_ids'] ?? []))),
            packageIds: array_values(array_map('intval', (array) ($validated['package_ids'] ?? []))),
            staffMemberId: ! empty($validated['staff_member_id']) ? (int) $validated['staff_member_id'] : null,
        ));
    }

    public function store(Request $request, CreatePublicAppointmentRequestAction $action): RedirectResponse
    {
        $booking = $action->execute($request->only([
            'branch_id',
            'staff_member_id',
            'service_ids',
            'package_ids',
            'start_at',
            'contact_name',
            'contact_phone',
            'notes',
        ]));

        return redirect()->route('tenant.bookings.confirmation', [
            'token' => $booking['token'],
        ]);
    }

    public function confirmation(string $token): View
    {
        $connection = tenancy()->initialized ? 'tenant' : config('database.default');
        $relations = ['branch', 'staffMember', 'items'];
        if (Schema::connection($connection)->hasTable('salon_stations')) {
            $relations[] = 'salonStation';
        }

        $appointment = Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->with($relations)
            ->where('public_booking_token_hash', hash('sha256', $token))
            ->firstOrFail();

        return view('tenant.bookings.confirmation', [
            'appointment' => $appointment,
            'design' => GoogleWalletDesign::resolveConfig(),
            'currencySymbol' => TenantLocale::currencySymbol(),
            'timeZone' => (string) SystemConfig::get('sys_system_time_zone', 'Africa/Cairo'),
            'shopName' => (string) SystemConfig::get('sys_shop_name', 'الصالون'),
            'token' => $token,
        ]);
    }

    public function cancel(string $token, CancelPublicAppointmentAction $action): RedirectResponse
    {
        $action->execute($token);

        return redirect()->route('tenant.bookings.confirmation', ['token' => $token]);
    }

    public function issueWallet(string $token): RedirectResponse
    {
        abort_unless(tenancy()->initialized, 404);

        $appointment = Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('public_booking_token_hash', hash('sha256', $token))
            ->firstOrFail();

        if ($appointment->customer_id) {
            $linked = Customer::on('tenant')->whereKey($appointment->customer_id)->where('is_active', true)->first();
            if ($linked instanceof Customer) {
                return redirect()->route('tenant.wallet.hub', ['token' => $linked->ensureWalletToken()]);
            }
        }

        $rawPhone = (string) $appointment->contact_phone;
        $normalized = Customer::normalizePhone($rawPhone);
        $existing = WalletOnboardingController::findCustomerByPhone($rawPhone, $normalized);

        if ($existing instanceof Customer) {
            return redirect()
                ->route('tenant.bookings.confirmation', ['token' => $token])
                ->with('wallet_existing_phone', 'رقم هاتفك مسجّل لدينا بالفعل. اطلب رابط بطاقة الولاء من استقبال الصالون لربط بطاقتك.');
        }

        $customer = Customer::on('tenant')->create([
            'name' => trim((string) $appointment->contact_name) ?: 'عميلة الصالون',
            'phone' => $normalized !== '' ? $normalized : $rawPhone,
            'email' => null,
            'password' => null,
            'is_active' => true,
            'wallet_token' => bin2hex(random_bytes(32)),
        ]);

        $appointment->forceFill(['customer_id' => $customer->id])->save();

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $customer->wallet_token])
            ->with('wallet_success', 'تم تجهيز بطاقة الولاء الخاصة بك وربطها بموعدك!');
    }
}
