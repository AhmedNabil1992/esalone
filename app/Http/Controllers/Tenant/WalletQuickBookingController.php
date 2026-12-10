<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Tenant\CreatePublicAppointmentRequestAction;
use App\Http\Controllers\Controller;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Customer;
use App\Models\Tenant\Offer;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\StaffMember;
use App\Scopes\BranchScope;
use App\Services\Tenant\GoogleWalletDesign;
use App\Support\Tenant\TenantClock;
use App\Support\Tenant\TenantLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

final class WalletQuickBookingController extends Controller
{
    public function create(Request $request, string $token, TenantClock $clock): Response
    {
        $customer = $this->resolveCustomer($token);
        $design = GoogleWalletDesign::resolveConfig();
        $shopName = $design['program_title'];
        $currencySymbol = TenantLocale::currencySymbol();
        $timeZone = $clock->timezone();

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

        $customerLevelId = $customer->customer_level_id ? (int) $customer->customer_level_id : null;
        $offers = collect();
        $hasOffersTable = tenancy()->initialized
            ? Schema::connection('tenant')->hasTable('offers')
            : Schema::hasTable('offers');

        if ($hasOffersTable && $branchIds !== []) {
            $localNow = $clock->nowLocal();
            $offers = Offer::query()
                ->withoutGlobalScope(BranchScope::class)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->orderBy('priority')
                ->orderBy('id')
                ->get()
                ->filter(fn (Offer $offer): bool => ! $offer->campaignHasExpiredAt($localNow) && $offer->matchesCustomerLevel($customerLevelId))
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
        $requestedPackage = $salonPackages->firstWhere('id', $request->integer('package_id'));
        $selectedBranchId = ($branches->firstWhere('id', $request->integer('branch_id') ?: $requestedOffer?->branch_id ?: $requestedPackage?->branch_id)
            ?? $branches->first())?->id;

        $preselectedServiceIds = [];
        $preselectedPackageIds = [];
        if ($requestedPackage && (int) $requestedPackage->branch_id === (int) $selectedBranchId) {
            $preselectedPackageIds = [(int) $requestedPackage->id];
        } elseif ($requestedOffer && (int) $requestedOffer->branch_id === (int) $selectedBranchId) {
            $preselectedServiceIds = array_values(array_unique(array_filter([
                ...array_map('intval', $requestedOffer->salon_service_ids ?? []),
                $requestedOffer->reward_salon_service_id ? (int) $requestedOffer->reward_salon_service_id : 0,
            ])));
        }

        $availabilityUrl = route('tenant.bookings.availability', absolute: false);

        return response()
            ->view('tenant.wallet.book', compact(
                'token',
                'customer',
                'design',
                'shopName',
                'currencySymbol',
                'timeZone',
                'branches',
                'services',
                'staffMembers',
                'offers',
                'salonPackages',
                'selectedBranchId',
                'preselectedServiceIds',
                'preselectedPackageIds',
                'availabilityUrl',
            ))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $token, CreatePublicAppointmentRequestAction $action): RedirectResponse
    {
        $customer = $this->resolveCustomer($token);

        $payload = $request->only([
            'branch_id',
            'staff_member_id',
            'service_ids',
            'package_ids',
            'start_at',
            'notes',
        ]);
        $payload['contact_name'] = (string) $customer->name;
        $payload['contact_phone'] = (string) ($customer->phone ?: '0000000000');

        $action->execute($payload, (int) $customer->id);

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $token])
            ->with('wallet_success', 'تم إرسال طلب موعدك وربطه ببطاقة الولاء بنجاح!');
    }

    private function resolveCustomer(string $token): Customer
    {
        abort_unless(tenancy()->initialized && preg_match('/^[a-f0-9]{64}$/', $token) === 1, 404);

        $customer = Customer::on('tenant')
            ->where('wallet_token', $token)
            ->where('is_active', true)
            ->first();

        abort_unless($customer instanceof Customer, 404);

        return $customer;
    }
}
