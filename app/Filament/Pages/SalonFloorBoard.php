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

    /** @var array<int, int|string> */
    public array $walkInServiceIds = [];

    /** @var array<int, int|string> */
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

    // Add Items Modal
    public bool $showAddItemsModal = false;

    /** @var array<int, int|string> */
    public array $extraServiceIds = [];

    /** @var array<int, int|string> */
    public array $extraPackageIds = [];

    public ?int $extraRetailCatalogItemId = null;

    public int $extraRetailQty = 1;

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

    public function getBranchesProperty(): Collection
    {
        $query = Branch::query()->where('is_active', true)->orderBy('name');
        $user = Auth::user();

        if ($user instanceof User && ! $user->hasAnyRole(['owner', 'super_admin', 'Admin'])) {
            $query->whereIn('id', $user->assignedBranchIds());
        }

        return $query->get();
    }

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

    public function getPackagesProperty(): Collection
    {
        if (! $this->selectedBranchId || ! SalonPackage::tableExists()) {
            return collect();
        }

        return SalonPackage::query()
            ->withoutGlobalScope(BranchScope::class)
            ->where('branch_id', $this->selectedBranchId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function getCustomersProperty(): Collection
    {
        return Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(150)
            ->get(['id', 'name', 'phone']);
    }

    public function getRetailCatalogItemsProperty(): Collection
    {
        return CatalogItem::query()
            ->where('is_active', true)
            ->where('is_product', true)
            ->whereDoesntHave('salonService')
            ->orderBy('name')
            ->get(['id', 'name', 'sale_price', 'direct_sale_price']);
    }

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

    public function getStationTypesProperty(): array
    {
        return SalonCatalog::stationTypes();
    }

    public function openWalkInModal(int $stationId): void
    {
        $station = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($stationId);
        $this->walkInStationId = $stationId;
        $this->walkInCustomerId = null;
        $this->walkInStaffId = $station->default_staff_member_id;
        $this->walkInServiceIds = [];
        $this->walkInPackageIds = [];
        $this->walkInNotes = '';
        $this->showWalkInModal = true;
    }

    public function submitWalkIn(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->walkInStationId) {
            return;
        }

        try {
            $station = SalonStation::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->walkInStationId);
            app(ManageStationVisitAction::class)->startWalkIn($station, [
                'customer_id' => $this->walkInCustomerId ?: null,
                'staff_member_id' => $this->walkInStaffId ?: null,
                'service_ids' => array_map('intval', $this->walkInServiceIds),
                'package_ids' => array_map('intval', $this->walkInPackageIds),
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
        $this->seatAppointmentId = $this->upcomingAppointments->first()?->getKey();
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
        $this->transferTargetStationId = $this->stations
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
        $this->activeAppointmentId = $appointmentId;
        $this->extraServiceIds = [];
        $this->extraPackageIds = [];
        $this->extraRetailCatalogItemId = null;
        $this->extraRetailQty = 1;
        $this->showAddItemsModal = true;
    }

    public function submitAddItems(): void
    {
        $actor = Auth::user();
        if (! $actor instanceof User || ! $this->activeAppointmentId) {
            return;
        }

        try {
            $appointment = Appointment::query()->withoutGlobalScope(BranchScope::class)->findOrFail($this->activeAppointmentId);
            $retailItems = $this->extraRetailCatalogItemId
                ? [['catalog_item_id' => $this->extraRetailCatalogItemId, 'quantity' => max(1, $this->extraRetailQty)]]
                : [];

            app(ManageStationVisitAction::class)->addItemsToVisit(
                $appointment,
                array_map('intval', $this->extraServiceIds),
                array_map('intval', $this->extraPackageIds),
                $retailItems,
                $actor,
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
        $this->checkoutCashBoxId = $this->cashBoxes->first()?->getKey();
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

        return $this->branches->first()?->getKey();
    }
}
