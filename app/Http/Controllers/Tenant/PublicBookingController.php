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
use App\Support\Tenant\TenantClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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

        $requestedOffer = $offers->firstWhere('id', $request->integer('offer_id'));
        $requestedService = $services->firstWhere('id', $request->integer('service_id'));
        $requestedPackage = $request->integer('package_id') > 0 && SalonPackage::tableExists()
            ? SalonPackage::query()
                ->withoutGlobalScope(BranchScope::class)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->with('packageServices')
                ->find($request->integer('package_id'))
            : null;
        $requestedBranchId = $request->integer('branch_id') ?: $requestedOffer?->branch_id ?: $requestedPackage?->branch_id ?: $requestedService?->branch_id;
        $selectedBranch = $branches->firstWhere('id', $requestedBranchId) ?? $branches->first();
        $selectedBranchId = $selectedBranch?->id;

        $preselectedServiceIds = [];
        if ($requestedPackage && (int) $requestedPackage->branch_id === (int) $selectedBranchId) {
            $preselectedServiceIds = $requestedPackage->packageServices
                ->pluck('salon_service_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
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
            'selectedBranchId' => $selectedBranchId,
            'preselectedServiceIds' => $preselectedServiceIds,
            'timeZone' => (string) SystemConfig::get('sys_system_time_zone', 'Africa/Cairo'),
            'shopName' => (string) SystemConfig::get('sys_shop_name', 'الصالون'),
        ]);
    }

    public function store(Request $request, CreatePublicAppointmentRequestAction $action): RedirectResponse
    {
        $booking = $action->execute($request->only([
            'branch_id',
            'staff_member_id',
            'service_ids',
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
        $appointment = Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->with(['branch', 'staffMember', 'items'])
            ->where('public_booking_token_hash', hash('sha256', $token))
            ->firstOrFail();

        return view('tenant.bookings.confirmation', [
            'appointment' => $appointment,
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
