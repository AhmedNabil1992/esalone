<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Tenant\CheckoutAppointmentAction;
use App\Actions\Tenant\ManageStationVisitAction;
use App\Models\Tenant\Appointment;
use App\Models\Tenant\Branch;
use App\Models\Tenant\CashBox;
use App\Models\Tenant\CatalogItem;
use App\Models\Tenant\Customer;
use App\Models\Tenant\SalonPackage;
use App\Models\Tenant\SalonService;
use App\Models\Tenant\SalonStation;
use App\Models\Tenant\Shift;
use App\Models\Tenant\StaffMember;
use App\Models\Tenant\User;
use App\Scopes\BranchScope;
use App\Support\Tenant\SalonCatalog;
use App\Support\Tenant\TenantClock;
use App\Support\Tenant\TenantLocale;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use UnitEnum;

class SalonFloorBoard extends Page
{
    protected static ?string $title = 'صالة التشغيل والكراسي';

    protected static ?string $navigationLabel = 'صالة التشغيل والكراسي';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|UnitEnum|null $navigationGroup = 'إدارة الصالون';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.salon-floor-board';

    public ?int $selectedBranchId = null;

    public string $stationTypeFilter = 'all';

    // Walk-in Modal State
    public bool $showWalkInModal = false;

    public ?int $walkInStationId = null;

    public ?int $walkInCustomerId = null;

    public ?int $walkInStaffId = null;

    public string $walkInTab = 'services';

    public string $walkInSearch = '';

    public string $walkInCategory = 'all';

    /** @var list<int> */
    public array $walkInServiceIds = [];

    /** @var list<int> */
    public array $walkInPackageIds = [];

    public string $walkInNotes = '';

    // Seat Scheduled Appointment Modal
    public bool $showSeatModal = false;

    public ?int $seatStationId = null;

    public ?int $seatAppointmentId = null;

    public ?int $seatStaffId = null;

    // Assign Staff Modal
    public bool $showAssignStaffModal = false;

    public ?int $activeAppointmentId = null;

    public ?int $assignStaffAppointmentServiceId = null;

    public ?int $assignStaffId = null;

    // Transfer Station Modal
    public bool $showTransferModal = false;

    public ?int $transferTargetStationId = null;

    // Add Items Modal (Categorized POS Picker)
    public bool $showAddItemsModal = false;

    public string $addItemsTab = 'services';

    public string $addItemsSearch = '';

    public string $addItemsCategory = 'all';

    public string $addItemsRetailGroup = 'all';

    public ?int $extraStaffMemberId = null;

    /** @var list<int> */
    public array $extraServiceIds = [];

    /** @var list<int> */
    public array $extraPackageIds = [];

    /** @var array<int, int> */
    public array $extraRetailQuantities = [];

    // Checkout Modal
    public bool $showCheckoutModal = false;

    public ?int $checkoutCashBoxId = null;

    public float $checkoutDiscount = 0.0;

    public ?float $checkoutPaidAmount = null;

    public static function canAccess(): bool
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return false;
        }

        return $user->hasAnyRole(['owner', 'super_admin', 'Admin'])
            || $user->can('View:SalonFloorBoard')
            || $user->can('ViewAny:Appointment');
    }

    public function mount(): void
    {
        $this->selectedBranchId = $this->resolveDefaultBranchId();
    }

    /**
     * @return Collection<int, Branch>
     */
    public function getBranchesProperty(): Collection
    {
        $query = Branch::query()->where('is_active', true)->orderBy('name');
        $user = Auth::user();

        if ($user instanceof User && ! $user->hasAnyRole(['owner', 'super_admin', 'Admin'])) {
            $query->whereIn('id', $user->assignedBranchIds());
        }

        return $query->get();
    }

    /**
     * @return Collection<int, SalonStation>
     */
    public function getStationsProperty(): Collection
    {
        if (! $this->selectedBranchId) {
            return collect();
        }

        return SalonStation::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $this->selectedBranchId)
            ->where('is_active', true)
            ->when(
                $this->stationTypeFilter !== 'all',
                fn ($q) => $q->where('station_type', $this->stationTypeFilter),
            )
            ->with([
                'defaultStaffMember',
                'activeAppointment.customer',
                'activeAppointment.staffMember',
                'activeAppointment.items.staffMember',
                'activeAppointment.retailItems',
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Appointment>
     */
    public function getUpcomingAppointmentsProperty(): Collection
    {
        if (! $this->selectedBranchId) {
            return collect();
        }

        return Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $this->selectedBranchId)
            ->whereIn('status', ['requested', 'scheduled', 'confirmed'])
            ->with(['customer', 'staffMember', 'salonStation', 'items'])
            ->orderBy('start_at')
            ->limit(15)
            ->get();
    }

    /**
     * @return Collection<int, StaffMember>
     */
    public function getStaffMembersProperty(): Collection
    {
        if (! $this->selectedBranchId) {
            return collect();
        }

        return StaffMember::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $this->selectedBranchId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, SalonService>
     */
    public function getServicesProperty(): Collection
    {
        if (! $this->selectedBranchId) {
            return collect();
        }

        return SalonService::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $this->selectedBranchId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, SalonPackage>
     */
    public function getPackagesProperty(): Collection
    {
        if (! $this->selectedBranchId || ! SalonPackage::tableExists()) {
            return collect();
        }

        return SalonPackage::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $this->selectedBranchId)
            ->where('is_active', true)
            ->with(['packageServices.salonService'])
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Customer>
     */
    public function getCustomersProperty(): Collection
    {
        return Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(150)
            ->get(['id', 'name', 'phone']);
    }

    /**
     * @return Collection<int, CatalogItem>
     */
    public function getRetailCatalogItemsProperty(): Collection
    {
        return CatalogItem::query()
            ->where('is_active', true)
            ->where('is_product', true)
            ->whereDoesntHave('salonService')
            ->with('inventoryGroup')
            ->orderBy('name')
            ->get(['id', 'inventory_group_id', 'name', 'sale_price', 'direct_sale_price']);
    }

    /**
     * @return Collection<int, CashBox>
     */
    public function getCashBoxesProperty(): Collection
    {
        if (! $this->selectedBranchId) {
            return collect();
        }

        return CashBox::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('is_active', true)
            ->where(function ($q): void {
                $q->where('branch_id', $this->selectedBranchId)->orWhereNull('branch_id');
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function getCurrencySymbolProperty(): string
    {
        return TenantLocale::currencySymbol();
    }

    public function getTimezoneProperty(): string
    {
        return app(TenantClock::class)->timezone();
    }

    /**
     * @return array<string, string>
     */
    public function getStationTypesProperty(): array
    {
        return SalonCatalog::stationTypes();
    }

    public function getHasOpenModalProperty(): bool
    {
        return $this->showWalkInModal
            || $this->showSeatModal
            || $this->showAssignStaffModal
            || $this->showTransferModal
            || $this->showAddItemsModal
            || $this->showCheckoutModal;
    }

    public function getActiveWalkInStationProperty(): ?SalonStation
    {
        if (! $this->walkInStationId) {
            return null;
        }

        return SalonStation::query()
            ->withoutGlobalScope(BranchScope::class)
            ->find($this->walkInStationId);
    }

    public function getActiveModalAppointmentProperty(): ?Appointment
    {
        if (! $this->activeAppointmentId) {
            return null;
        }

        return Appointment::query()
            ->withoutGlobalScope(BranchScope::class)
            ->with(['customer', 'salonStation', 'staffMember', 'items.staffMember'])
            ->find($this->activeAppointmentId);
    }

    /**
     * @return list<array{key: string, label: string, count: int}>
     */
    public function getServiceCategoriesProperty(): array
    {
        $counts = [];
        foreach ($this->getServicesProperty() as $service) {
            $key = $this->normalizeServiceCategoryKey($service->category);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $ordered = [];
        foreach (SalonCatalog::serviceCategories() as $key => $label) {
            if (isset($counts[$key])) {
                $ordered[] = [
                    'key' => $key,
                    'label' => $label,
                    'count' => $counts[$key],
                ];
                unset($counts[$key]);
            }
        }

        ksort($counts);
        foreach ($counts as $customKey => $count) {
            $ordered[] = [
                'key' => $customKey,
                'label' => SalonCatalog::categoryLabel($customKey),
                'count' => $count,
            ];
        }

        return $ordered;
    }

    /**
     * @return list<array{key: string, label: string, items: list<SalonService>}>
     */
    public function getGroupedWalkInServicesProperty(): array
    {
        return $this->groupServices($this->walkInCategory, $this->walkInSearch);
    }

    /**
     * @return Collection<int, SalonPackage>
     */
    public function getFilteredWalkInPackagesProperty(): Collection
    {
        return $this->filterPackages($this->walkInSearch);
    }

    /**
     * @return list<array{key: string, label: string, items: list<SalonService>}>
     */
    public function getGroupedExtraServicesProperty(): array
    {
        return $this->groupServices($this->addItemsCategory, $this->addItemsSearch);
    }

    /**
     * @return Collection<int, SalonPackage>
     */
    public function getFilteredExtraPackagesProperty(): Collection
    {
        return $this->filterPackages($this->addItemsSearch);
    }

    /**
     * @return list<array{key: string, label: string, count: int}>
     */
    public function getRetailGroupsProperty(): array
    {
        $counts = [];
        foreach ($this->getRetailCatalogItemsProperty() as $item) {
            $key = $this->resolveRetailGroupKey($item);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $groups = [];
        foreach ($counts as $label => $count) {
            $groups[] = [
                'key' => $label,
                'label' => $label,
                'count' => $count,
            ];
        }

        return $groups;
    }

    /**
     * @return list<array{key: string, label: string, items: list<CatalogItem>}>
     */
    public function getGroupedExtraRetailItemsProperty(): array
    {
        $needle = mb_strtolower(trim($this->addItemsSearch));
        $grouped = [];

        foreach ($this->getRetailCatalogItemsProperty() as $item) {
            $groupKey = $this->resolveRetailGroupKey($item);

            if ($this->addItemsRetailGroup !== 'all' && $groupKey !== $this->addItemsRetailGroup) {
                continue;
            }

            if ($needle !== '') {
                $haystack = mb_strtolower($item->name.' '.$groupKey);
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $grouped[$groupKey][] = $item;
        }

        $sections = [];
        foreach ($grouped as $label => $items) {
            $sections[] = [
                'key' => $label,
                'label' => $label,
                'items' => $items,
            ];
        }

        return $sections;
    }

    /**
     * @return array{
     *     count: int,
     *     duration: int,
     *     total: float,
     *     services: Collection<int, SalonService>,
     *     packages: Collection<int, SalonPackage>,
     *     retail: list<array{item: CatalogItem, quantity: int, unit_price: float, line_total: float}>
     * }
     */
    public function getWalkInSummaryProperty(): array
    {
        return $this->buildCatalogSummary($this->walkInServiceIds, $this->walkInPackageIds);
    }

    /**
     * @return array{
     *     count: int,
     *     duration: int,
     *     total: float,
     *     services: Collection<int, SalonService>,
     *     packages: Collection<int, SalonPackage>,
     *     retail: list<array{item: CatalogItem, quantity: int, unit_price: float, line_total: float}>
     * }
     */
    public function getAddItemsSummaryProperty(): array
    {
        return $this->buildCatalogSummary(
            $this->extraServiceIds,
            $this->extraPackageIds,
            $this->extraRetailQuantities,
        );
    }

    public function openWalkInModal(int $stationId): void
    {
        $station = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($stationId);
        $this->walkInStationId = $stationId;
        $this->walkInCustomerId = null;
        $this->walkInStaffId = $station->default_staff_member_id;
        $this->walkInTab = 'services';
        $this->walkInSearch = '';
        $this->walkInCategory = 'all';
        $this->walkInServiceIds = [];
        $this->walkInPackageIds = [];
        $this->walkInNotes = '';
        $this->showWalkInModal = true;
    }

    public function toggleWalkInService(int $serviceId): void
    {
        $this->walkInServiceIds = $this->toggleId($this->walkInServiceIds, $serviceId);
    }

    public function toggleWalkInPackage(int $packageId): void
    {
        $this->walkInPackageIds = $this->toggleId($this->walkInPackageIds, $packageId);
    }

    public function clearWalkInSelection(): void
    {
        $this->walkInServiceIds = [];
        $this->walkInPackageIds = [];
    }

    public function submitWalkIn(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->walkInStationId) {
            return;
        }

        $serviceIds = array_values(array_unique(array_filter(array_map('intval', $this->walkInServiceIds), fn (int $id): bool => $id > 0)));
        $packageIds = array_values(array_unique(array_filter(array_map('intval', $this->walkInPackageIds), fn (int $id): bool => $id > 0)));

        if ($serviceIds === [] && $packageIds === []) {
            Notification::make()
                ->title('اختر خدمة أو باكدج واحدة على الأقل قبل بدء التنفيذ')
                ->warning()
                ->send();

            return;
        }

        try {
            $station = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->walkInStationId);
            app(ManageStationVisitAction::class)->startWalkIn($station, [
                'customer_id' => $this->walkInCustomerId ?: null,
                'staff_member_id' => $this->walkInStaffId ?: null,
                'service_ids' => $serviceIds,
                'package_ids' => $packageIds,
                'notes' => $this->walkInNotes !== '' ? $this->walkInNotes : null,
            ], $actor);

            $this->showWalkInModal = false;
            Notification::make()->title('تم بدء الخدمة على المحطة بنجاح')->success()->send();
        } catch (ValidationException|RuntimeException $exception) {
            Notification::make()->title('تعذر بدء الخدمة')->body($exception->getMessage())->danger()->send();
        }
    }

    public function openSeatModal(int $stationId): void
    {
        $station = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($stationId);
        $this->seatStationId = $stationId;
        $this->seatAppointmentId = $this->getUpcomingAppointmentsProperty()->first()?->getKey();
        $this->seatStaffId = $station->default_staff_member_id;
        $this->showSeatModal = true;
    }

    public function submitSeatAppointment(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->seatStationId || ! $this->seatAppointmentId) {
            return;
        }

        try {
            $station = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->seatStationId);
            $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->seatAppointmentId);
            app(ManageStationVisitAction::class)->seatAppointment($appointment, $station, $this->seatStaffId ?: null, $actor);

            $this->showSeatModal = false;
            Notification::make()->title('تم تسكين الموعد وبدء التنفيذ')->success()->send();
        } catch (ValidationException|RuntimeException $exception) {
            Notification::make()->title('تعذر تسكين الموعد')->body($exception->getMessage())->danger()->send();
        }
    }

    public function openAssignStaffModal(int $appointmentId, ?int $appointmentServiceId = null): void
    {
        $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($appointmentId);
        $this->activeAppointmentId = $appointmentId;
        $this->assignStaffAppointmentServiceId = $appointmentServiceId;
        $this->assignStaffId = $appointmentServiceId
            ? $appointment->items()->whereKey($appointmentServiceId)->value('staff_member_id')
            : $appointment->staff_member_id;
        $this->showAssignStaffModal = true;
    }

    public function updatedAssignStaffAppointmentServiceId(?int $value): void
    {
        if (! $this->activeAppointmentId) {
            return;
        }

        $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->find($this->activeAppointmentId);
        if (! $appointment instanceof Appointment) {
            return;
        }

        $this->assignStaffId = $value
            ? $appointment->items()->whereKey($value)->value('staff_member_id')
            : $appointment->staff_member_id;
    }

    public function submitAssignStaff(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->activeAppointmentId) {
            return;
        }

        try {
            $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->activeAppointmentId);
            app(ManageStationVisitAction::class)->assignStaff(
                $appointment,
                $this->assignStaffId ?: null,
                $this->assignStaffAppointmentServiceId ?: null,
                $actor,
            );
            $this->showAssignStaffModal = false;
            Notification::make()->title('تم تحديث الموظف المكلف بالخدمة')->success()->send();
        } catch (ValidationException|RuntimeException $exception) {
            Notification::make()->title('تعذر تعيين الموظف')->body($exception->getMessage())->danger()->send();
        }
    }

    public function openTransferModal(int $appointmentId): void
    {
        $this->activeAppointmentId = $appointmentId;
        $this->transferTargetStationId = $this->getStationsProperty()
            ->first(fn (SalonStation $s): bool => $s->status === 'available')
            ?->getKey();
        $this->showTransferModal = true;
    }

    public function submitTransferStation(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->activeAppointmentId || ! $this->transferTargetStationId) {
            return;
        }

        try {
            $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->activeAppointmentId);
            $target = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->transferTargetStationId);
            app(ManageStationVisitAction::class)->transferStation($appointment, $target, null, $actor);
            $this->showTransferModal = false;
            Notification::make()->title('تم نقل العميل بنجاح')->success()->send();
        } catch (ValidationException|RuntimeException $exception) {
            Notification::make()->title('تعذر النقل')->body($exception->getMessage())->danger()->send();
        }
    }

    public function openAddItemsModal(int $appointmentId): void
    {
        $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($appointmentId);
        $this->activeAppointmentId = $appointmentId;
        $this->addItemsTab = 'services';
        $this->addItemsSearch = '';
        $this->addItemsCategory = 'all';
        $this->addItemsRetailGroup = 'all';
        $this->extraStaffMemberId = $appointment->staff_member_id ? (int) $appointment->staff_member_id : null;
        $this->extraServiceIds = [];
        $this->extraPackageIds = [];
        $this->extraRetailQuantities = [];
        $this->showAddItemsModal = true;
    }

    public function toggleExtraService(int $serviceId): void
    {
        $this->extraServiceIds = $this->toggleId($this->extraServiceIds, $serviceId);
    }

    public function toggleExtraPackage(int $packageId): void
    {
        $this->extraPackageIds = $this->toggleId($this->extraPackageIds, $packageId);
    }

    public function incrementExtraRetail(int $catalogItemId): void
    {
        $current = (int) ($this->extraRetailQuantities[$catalogItemId] ?? 0);
        $this->extraRetailQuantities[$catalogItemId] = $current + 1;
    }

    public function decrementExtraRetail(int $catalogItemId): void
    {
        $current = (int) ($this->extraRetailQuantities[$catalogItemId] ?? 0);
        if ($current <= 1) {
            unset($this->extraRetailQuantities[$catalogItemId]);

            return;
        }

        $this->extraRetailQuantities[$catalogItemId] = $current - 1;
    }

    public function removeExtraRetail(int $catalogItemId): void
    {
        unset($this->extraRetailQuantities[$catalogItemId]);
    }

    public function clearExtraSelection(): void
    {
        $this->extraServiceIds = [];
        $this->extraPackageIds = [];
        $this->extraRetailQuantities = [];
    }

    public function submitAddItems(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->activeAppointmentId) {
            return;
        }

        $serviceIds = array_values(array_unique(array_filter(array_map('intval', $this->extraServiceIds), fn (int $id): bool => $id > 0)));
        $packageIds = array_values(array_unique(array_filter(array_map('intval', $this->extraPackageIds), fn (int $id): bool => $id > 0)));
        $retailItems = [];

        foreach ($this->extraRetailQuantities as $catalogItemId => $quantity) {
            $itemId = (int) $catalogItemId;
            $qty = (int) $quantity;
            if ($itemId > 0 && $qty > 0) {
                $retailItems[] = [
                    'catalog_item_id' => $itemId,
                    'quantity' => $qty,
                ];
            }
        }

        if ($serviceIds === [] && $packageIds === [] && $retailItems === []) {
            Notification::make()
                ->title('اختر خدمة أو باكدج أو منتج واحد على الأقل للإضافة')
                ->warning()
                ->send();

            return;
        }

        try {
            $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->activeAppointmentId);

            app(ManageStationVisitAction::class)->addItemsToVisit(
                $appointment,
                $serviceIds,
                $packageIds,
                $retailItems,
                $actor,
                $this->extraStaffMemberId ?: null,
            );

            $this->showAddItemsModal = false;
            Notification::make()->title('تمت إضافة البنود إلى الزيارة')->success()->send();
        } catch (ValidationException|RuntimeException $exception) {
            Notification::make()->title('تعذر إضافة البنود')->body($exception->getMessage())->danger()->send();
        }
    }

    public function openCheckoutModal(int $appointmentId): void
    {
        $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($appointmentId);
        $this->activeAppointmentId = $appointmentId;
        $this->checkoutCashBoxId = $this->getCashBoxesProperty()->first()?->getKey();
        $this->checkoutDiscount = 0.0;
        $this->checkoutPaidAmount = (float) $appointment->total_price;
        $this->showCheckoutModal = true;
    }

    public function submitCheckout(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->activeAppointmentId) {
            return;
        }

        if (! Shift::currentOpenShift($this->selectedBranchId)) {
            Notification::make()->title('افتح وردية أولاً قبل تحصيل الفاتورة')->danger()->send();

            return;
        }

        try {
            $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->activeAppointmentId);
            $completed = app(ManageStationVisitAction::class)->completeVisit($appointment, $actor);
            $invoice = app(CheckoutAppointmentAction::class)->execute(
                $completed,
                $this->checkoutCashBoxId ?: null,
                max(0.0, (float) $this->checkoutDiscount),
                $this->checkoutPaidAmount,
            );

            $this->showCheckoutModal = false;
            Notification::make()
                ->title("تم إنهاء الزيارة وإصدار الفاتورة {$invoice->invoice_no}")
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()->title('تعذر تحصيل الفاتورة')->body($exception->getMessage())->danger()->send();
        }
    }

    public function toggleMaintenance(int $stationId): void
    {
        $station = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($stationId);
        if ($station->status === 'occupied') {
            Notification::make()->title('لا يمكن إيقاف محطة مشغولة حالياً')->warning()->send();

            return;
        }

        $station->update([
            'status' => $station->status === 'maintenance' ? 'available' : 'maintenance',
        ]);
    }

    private function resolveDefaultBranchId(): ?int
    {
        $activeBranchId = session('active_branch_id');
        if (is_numeric($activeBranchId) && (int) $activeBranchId > 0) {
            return (int) $activeBranchId;
        }

        return $this->getBranchesProperty()->first()?->getKey();
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private function toggleId(array $ids, int $targetId): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $id > 0,
        )));

        if (in_array($targetId, $normalized, true)) {
            return array_values(array_filter($normalized, fn (int $id): bool => $id !== $targetId));
        }

        $normalized[] = $targetId;

        return $normalized;
    }

    private function normalizeServiceCategoryKey(?string $category): string
    {
        $trimmed = trim((string) $category);

        return $trimmed !== '' ? $trimmed : 'other';
    }

    private function resolveRetailGroupKey(CatalogItem $item): string
    {
        $name = trim((string) $item->inventoryGroup?->name);

        return $name !== '' ? $name : 'منتجات عامة';
    }

    /**
     * @return list<array{key: string, label: string, items: list<SalonService>}>
     */
    private function groupServices(string $categoryFilter, string $search): array
    {
        $needle = mb_strtolower(trim($search));
        $grouped = [];

        foreach ($this->getServicesProperty() as $service) {
            $categoryKey = $this->normalizeServiceCategoryKey($service->category);

            if ($categoryFilter !== 'all' && $categoryKey !== $categoryFilter) {
                continue;
            }

            $categoryLabel = SalonCatalog::categoryLabel($categoryKey);
            if ($needle !== '') {
                $haystack = mb_strtolower($service->name.' '.((string) $service->description).' '.$categoryLabel);
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $grouped[$categoryKey][] = $service;
        }

        $sections = [];
        foreach (SalonCatalog::serviceCategories() as $key => $label) {
            if (isset($grouped[$key])) {
                $sections[] = [
                    'key' => $key,
                    'label' => $label,
                    'items' => $grouped[$key],
                ];
                unset($grouped[$key]);
            }
        }

        ksort($grouped);
        foreach ($grouped as $customKey => $items) {
            $sections[] = [
                'key' => $customKey,
                'label' => SalonCatalog::categoryLabel($customKey),
                'items' => $items,
            ];
        }

        return $sections;
    }

    /**
     * @return Collection<int, SalonPackage>
     */
    private function filterPackages(string $search): Collection
    {
        $packages = $this->getPackagesProperty();
        $needle = mb_strtolower(trim($search));
        if ($needle === '') {
            return $packages;
        }

        return $packages->filter(function (SalonPackage $package) use ($needle): bool {
            $includedNames = $package->packageServices
                ->map(fn ($line): string => (string) $line->salonService?->name)
                ->implode(' ');

            $haystack = mb_strtolower($package->name.' '.((string) $package->description).' '.$includedNames);

            return str_contains($haystack, $needle);
        })->values();
    }

    /**
     * @param  list<int>  $serviceIds
     * @param  list<int>  $packageIds
     * @param  array<int, int>  $retailQuantities
     * @return array{
     *     count: int,
     *     duration: int,
     *     total: float,
     *     services: Collection<int, SalonService>,
     *     packages: Collection<int, SalonPackage>,
     *     retail: list<array{item: CatalogItem, quantity: int, unit_price: float, line_total: float}>
     * }
     */
    private function buildCatalogSummary(array $serviceIds, array $packageIds, array $retailQuantities = []): array
    {
        $selectedServices = $this->getServicesProperty()
            ->filter(fn (SalonService $service): bool => in_array((int) $service->getKey(), $serviceIds, true))
            ->values();

        $selectedPackages = $this->getPackagesProperty()
            ->filter(fn (SalonPackage $package): bool => in_array((int) $package->getKey(), $packageIds, true))
            ->values();

        $retailRows = [];
        $retailCount = 0;
        $retailTotal = 0.0;

        if ($retailQuantities !== []) {
            $retailById = $this->getRetailCatalogItemsProperty()->keyBy(fn (CatalogItem $item): int => (int) $item->getKey());

            foreach ($retailQuantities as $catalogItemId => $quantity) {
                $qty = (int) $quantity;
                $item = $retailById->get((int) $catalogItemId);
                if (! $item instanceof CatalogItem || $qty <= 0) {
                    continue;
                }

                $unitPrice = (float) ($item->direct_sale_price ?: $item->sale_price);
                $lineTotal = round($unitPrice * $qty, 2);
                $retailRows[] = [
                    'item' => $item,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
                $retailCount += $qty;
                $retailTotal += $lineTotal;
            }
        }

        $servicesTotal = (float) $selectedServices->sum(fn (SalonService $service): float => (float) $service->price);
        $packagesTotal = (float) $selectedPackages->sum(fn (SalonPackage $package): float => (float) $package->price);

        $servicesDuration = (int) $selectedServices->sum(fn (SalonService $service): int => (int) $service->duration_minutes);
        $packagesDuration = (int) $selectedPackages->sum(fn (SalonPackage $package): int => (int) $package->duration_minutes);

        return [
            'count' => $selectedServices->count() + $selectedPackages->count() + $retailCount,
            'duration' => $servicesDuration + $packagesDuration,
            'total' => round($servicesTotal + $packagesTotal + $retailTotal, 2),
            'services' => $selectedServices,
            'packages' => $selectedPackages,
            'retail' => $retailRows,
        ];
    }
}
