<x-filament-panels::page>
    @include('filament.pages.salon-floor-board.styles')

    <div
        dir="rtl"
        class="sfb-root space-y-6"
        @if (! $this->hasOpenModal) wire:poll.15s @endif
        x-data
        @keydown.escape.window="
            $wire.set('showWalkInModal', false);
            $wire.set('showSeatModal', false);
            $wire.set('showAssignStaffModal', false);
            $wire.set('showTransferModal', false);
            $wire.set('showAddItemsModal', false);
            $wire.set('showCheckoutModal', false);
        "
    >
        @php
            $stations = $this->stations;
            $upcoming = $this->upcomingAppointments;
            $currency = $this->currencySymbol;
            $tz = $this->timezone;
            $availableCount = $stations->where('status', 'available')->count();
            $occupiedCount = $stations->where('status', 'occupied')->count();
            $maintenanceCount = $stations->where('status', 'maintenance')->count();
        @endphp

        {{-- Top Controls & KPIs --}}
        <div class="sfb-toolbar">
            <div class="sfb-toolbar-filters">
                <div>
                    <label class="sfb-field-label" for="sfb-branch-filter">الفرع</label>
                    <select id="sfb-branch-filter" wire:model.live="selectedBranchId" class="sfb-select sfb-select-auto">
                        @foreach ($this->branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="sfb-field-label" for="sfb-type-filter">تصفية حسب النوع</label>
                    <select id="sfb-type-filter" wire:model.live="stationTypeFilter" class="sfb-select sfb-select-auto">
                        <option value="all">كل الكراسي والغرف</option>
                        @foreach ($this->stationTypes as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="sfb-kpis">
                <div class="sfb-kpi sfb-kpi-success">متاح: {{ $availableCount }}</div>
                <div class="sfb-kpi sfb-kpi-warning">مشغول: {{ $occupiedCount }}</div>
                <div class="sfb-kpi sfb-kpi-danger">صيانة: {{ $maintenanceCount }}</div>
                <div class="sfb-kpi sfb-kpi-primary">مواعيد منتظرة: {{ $upcoming->count() }}</div>
            </div>
        </div>

        @if ($stations->isEmpty())
            <div class="sfb-empty-state">
                <p style="font-size:1rem;font-weight:800;margin:0 0 8px;">لا توجد كراسي أو غرف مضافة لهذا الفرع بعد</p>
                <p style="font-size:.86rem;color:var(--sfb-text-muted);margin:0 0 18px;">
                    يمكنك إضافة كراسي الحلاقة أو غرف المساج والسبا دفعة واحدة من صفحة الكراسي والغرف.
                </p>
                <a href="{{ \App\Filament\Resources\Tenant\SalonStations\SalonStationResource::getUrl('index') }}"
                   class="sfb-btn sfb-btn-primary">
                    إدارة الكراسي والغرف
                </a>
            </div>
        @else
            <div class="sfb-station-grid">
                @foreach ($stations as $station)
                    @php
                        $visit = $station->activeAppointment;
                        $isOccupied = $station->status === 'occupied' && $visit;
                        $isMaintenance = $station->status === 'maintenance';
                        $stateClass = $isOccupied ? 'is-occupied' : ($isMaintenance ? 'is-maintenance' : 'is-available');
                        $badgeClass = $isOccupied ? 'sfb-kpi-warning' : ($isMaintenance ? 'sfb-kpi-danger' : 'sfb-kpi-success');
                    @endphp

                    <div class="sfb-station-card {{ $stateClass }}">
                        <div style="display:flex;flex-direction:column;gap:12px;">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                                <div>
                                    <div class="sfb-station-title">{{ $station->name }}</div>
                                    <div class="sfb-station-meta">
                                        {{ \App\Support\Tenant\SalonCatalog::stationTypeLabel($station->station_type) }}
                                        @if ($station->code)
                                            · {{ $station->code }}
                                        @endif
                                    </div>
                                </div>
                                <span class="sfb-status-badge {{ $badgeClass }}">
                                    {{ \App\Support\Tenant\SalonCatalog::stationStatusLabel($station->status) }}
                                </span>
                            </div>

                            @if ($isOccupied)
                                <div class="sfb-visit-box">
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                                        <strong style="font-size:.9rem;color:var(--sfb-text);">
                                            {{ $visit->customer?->name ?? $visit->contact_name ?? 'عميل فوري (Walk-in)' }}
                                        </strong>
                                        <span style="font-size:.84rem;font-weight:800;color:var(--sfb-primary-soft-text);">
                                            {{ number_format((float) $visit->total_price, 2) }} {{ $currency }}
                                        </span>
                                    </div>

                                    <div style="font-size:.76rem;color:var(--sfb-text-muted);">
                                        بدأ: {{ ($visit->started_at ?? $visit->start_at)?->copy()->timezone($tz)->format('h:i A') }}
                                        · الموظف الرئيسي:
                                        <strong style="color:var(--sfb-text-secondary);">{{ $visit->staffMember?->name ?? 'لم يُعيّن بعد' }}</strong>
                                    </div>

                                    <div style="display:flex;flex-direction:column;gap:6px;">
                                        @foreach ($visit->items as $item)
                                            @php
                                                $assignedStaff = $item->staffMember ?? $visit->staffMember;
                                            @endphp
                                            <div class="sfb-service-row">
                                                <div style="min-width:0;">
                                                    <span style="font-weight:700;color:var(--sfb-text);">{{ $item->service_name }}</span>
                                                </div>

                                                @if ($assignedStaff)
                                                    <span class="sfb-staff-chip">{{ $assignedStaff->name }}</span>
                                                @else
                                                    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                                                        <span class="sfb-staff-chip is-missing">بدون موظف</span>
                                                        <button type="button"
                                                                wire:click="openAssignStaffModal({{ $visit->id }}, {{ $item->id }})"
                                                                class="sfb-btn sfb-btn-soft-primary sfb-btn-xs">
                                                            تعيين موظف
                                                        </button>
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach

                                        @foreach ($visit->retailItems as $retail)
                                            <div class="sfb-retail-row">
                                                <span>منتج: {{ $retail->item_name }} × {{ $retail->quantity }}</span>
                                                <strong>{{ number_format((float) $retail->unit_price * $retail->quantity, 2) }} {{ $currency }}</strong>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <div class="sfb-visit-box" style="font-size:.8rem;color:var(--sfb-text-muted);">
                                    <div>
                                        الموظف الافتراضي:
                                        <strong style="color:var(--sfb-text-secondary);">{{ $station->defaultStaffMember?->name ?? 'أي موظف متاح' }}</strong>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="sfb-actions-grid">
                            @if ($isOccupied)
                                <button type="button"
                                        wire:click="openAssignStaffModal({{ $visit->id }})"
                                        class="sfb-btn sfb-btn-secondary sfb-btn-flex">
                                    تغيير الموظف
                                </button>
                                <button type="button"
                                        wire:click="openTransferModal({{ $visit->id }})"
                                        class="sfb-btn sfb-btn-secondary sfb-btn-flex">
                                    نقل لمحطة أخرى
                                </button>
                                <button type="button"
                                        wire:click="openAddItemsModal({{ $visit->id }})"
                                        class="sfb-btn sfb-btn-soft-primary sfb-btn-flex">
                                    + خدمة / منتج
                                </button>
                                <button type="button"
                                        wire:click="openCheckoutModal({{ $visit->id }})"
                                        class="sfb-btn sfb-btn-success sfb-btn-full">
                                    إنهاء وتحصيل الفاتورة
                                </button>
                            @elseif (! $isMaintenance)
                                <button type="button"
                                        wire:click="openWalkInModal({{ $station->id }})"
                                        class="sfb-btn sfb-btn-primary sfb-btn-flex">
                                    عميل جديد (Walk-in)
                                </button>
                                @if ($upcoming->isNotEmpty())
                                    <button type="button"
                                            wire:click="openSeatModal({{ $station->id }})"
                                            class="sfb-btn sfb-btn-soft-primary sfb-btn-flex">
                                        بدء موعد محجوز
                                    </button>
                                @endif
                                <button type="button"
                                        wire:click="toggleMaintenance({{ $station->id }})"
                                        class="sfb-btn sfb-btn-secondary">
                                    صيانة
                                </button>
                            @else
                                <button type="button"
                                        wire:click="toggleMaintenance({{ $station->id }})"
                                        class="sfb-btn sfb-btn-soft-success sfb-btn-full">
                                    إعادة تفعيل المحطة
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Walk-In Modal (Categorized Multi-Select POS) --}}
        @if ($showWalkInModal)
            @php
                $walkInStation = $this->activeWalkInStation;
                $walkInSummary = $this->walkInSummary;
                $walkInServicesCount = count($walkInServiceIds);
                $walkInPackagesCount = count($walkInPackageIds);
                $serviceCategories = $this->serviceCategories;
                $groupedWalkInServices = $this->groupedWalkInServices;
                $filteredWalkInPackages = $this->filteredWalkInPackages;
            @endphp
            <div class="sfb-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="sfb-walkin-title">
                <div class="sfb-modal-panel sfb-modal-lg">
                    <div class="sfb-modal-header">
                        <div>
                            <h3 id="sfb-walkin-title" class="sfb-modal-title">بدء خدمة لعميل جديد (Walk-in)</h3>
                            <p class="sfb-modal-subtitle">
                                المحطة: <strong>{{ $walkInStation?->name ?? 'محطة مختارة' }}</strong>
                                · اختر خدمة أو أكثر أو باكدج بضغطة واحدة
                            </p>
                        </div>
                        <button type="button"
                                wire:click="$set('showWalkInModal', false)"
                                class="sfb-modal-close"
                                aria-label="إغلاق">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="sfb-modal-body space-y-4">
                        <div class="sfb-meta-grid">
                            <div>
                                <label class="sfb-field-label" for="sfb-walkin-customer">العميل (اختياري)</label>
                                <select id="sfb-walkin-customer" wire:model="walkInCustomerId" class="sfb-select">
                                    <option value="">عميل فوري بدون تسجيل</option>
                                    @foreach ($this->customers as $customer)
                                        <option value="{{ $customer->id }}">{{ $customer->name }} ({{ $customer->phone }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="sfb-field-label" for="sfb-walkin-staff">الموظف المكلف (اختياري الآن)</label>
                                <select id="sfb-walkin-staff" wire:model="walkInStaffId" class="sfb-select">
                                    <option value="">سيتم التعيين لاحقاً</option>
                                    @foreach ($this->staffMembers as $staff)
                                        <option value="{{ $staff->id }}">{{ $staff->name }} {{ $staff->job_title ? '- '.$staff->job_title : '' }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="sfb-field-label" for="sfb-walkin-notes">ملاحظات</label>
                                <input id="sfb-walkin-notes"
                                       type="text"
                                       wire:model="walkInNotes"
                                       class="sfb-input"
                                       placeholder="ملاحظات للخدمة..." />
                            </div>
                        </div>

                        <div class="sfb-pos-layout">
                            <div class="sfb-pos-catalog">
                                <div class="sfb-tabs-bar">
                                    <div class="sfb-tabs" role="tablist">
                                        <button type="button"
                                                role="tab"
                                                aria-selected="{{ $walkInTab === 'services' ? 'true' : 'false' }}"
                                                wire:click="$set('walkInTab', 'services')"
                                                class="sfb-tab {{ $walkInTab === 'services' ? 'is-active' : '' }}">
                                            <span>الخدمات</span>
                                            @if ($walkInServicesCount > 0)
                                                <span class="sfb-tab-count">{{ $walkInServicesCount }}</span>
                                            @endif
                                        </button>

                                        @if ($this->packages->isNotEmpty())
                                            <button type="button"
                                                    role="tab"
                                                    aria-selected="{{ $walkInTab === 'packages' ? 'true' : 'false' }}"
                                                    wire:click="$set('walkInTab', 'packages')"
                                                    class="sfb-tab {{ $walkInTab === 'packages' ? 'is-active' : '' }}">
                                                <span>الباكدجات</span>
                                                @if ($walkInPackagesCount > 0)
                                                    <span class="sfb-tab-count">{{ $walkInPackagesCount }}</span>
                                                @endif
                                            </button>
                                        @endif
                                    </div>

                                    <div class="sfb-search-box">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                                        </svg>
                                        <input type="text"
                                               wire:model.live.debounce.150ms="walkInSearch"
                                               class="sfb-input"
                                               placeholder="ابحث باسم الخدمة أو التصنيف..." />
                                    </div>
                                </div>

                                @if ($walkInTab === 'services')
                                    @if (count($serviceCategories) > 1)
                                        <div class="sfb-category-pills">
                                            <button type="button"
                                                    wire:click="$set('walkInCategory', 'all')"
                                                    class="sfb-pill {{ $walkInCategory === 'all' ? 'is-active' : '' }}">
                                                <span>الكل</span>
                                                <span>({{ $this->services->count() }})</span>
                                            </button>
                                            @foreach ($serviceCategories as $categoryMeta)
                                                <button type="button"
                                                        wire:click="$set('walkInCategory', '{{ $categoryMeta['key'] }}')"
                                                        class="sfb-pill {{ $walkInCategory === $categoryMeta['key'] ? 'is-active' : '' }}">
                                                    <span>{{ $categoryMeta['label'] }}</span>
                                                    <span>({{ $categoryMeta['count'] }})</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="sfb-catalog-scroll">
                                        @forelse ($groupedWalkInServices as $section)
                                            <div class="sfb-category-section">
                                                <div class="sfb-category-header">
                                                    <span>{{ $section['label'] }}</span>
                                                    <span class="sfb-category-count">{{ count($section['items']) }} خدمة</span>
                                                </div>
                                                <div class="sfb-item-grid">
                                                    @foreach ($section['items'] as $service)
                                                        @php $isSelected = in_array((int) $service->id, array_map('intval', $walkInServiceIds), true); @endphp
                                                        <button type="button"
                                                                wire:key="walkin-srv-{{ $service->id }}"
                                                                wire:click="toggleWalkInService({{ $service->id }})"
                                                                class="sfb-item-card {{ $isSelected ? 'is-selected' : '' }}">
                                                            <div class="sfb-item-top">
                                                                <span class="sfb-item-name">{{ $service->name }}</span>
                                                                <span class="sfb-check-circle" aria-hidden="true">
                                                                    @if ($isSelected)
                                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                                                            <path d="M20 6 9 17l-5-5"/>
                                                                        </svg>
                                                                    @endif
                                                                </span>
                                                            </div>
                                                            <div class="sfb-item-bottom">
                                                                <span class="sfb-price-tag">{{ number_format((float) $service->price, 2) }} {{ $currency }}</span>
                                                                <span class="sfb-duration-tag">{{ (int) $service->duration_minutes }} د</span>
                                                            </div>
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @empty
                                            <div class="sfb-empty-state" style="padding:24px;">
                                                <p style="margin:0;color:var(--sfb-text-muted);font-size:.84rem;">لا توجد خدمات مطابقة للبحث الحالي.</p>
                                            </div>
                                        @endforelse
                                    </div>
                                @else
                                    <div class="sfb-catalog-scroll">
                                        <div class="sfb-item-grid">
                                            @forelse ($filteredWalkInPackages as $package)
                                                @php
                                                    $isPkgSelected = in_array((int) $package->id, array_map('intval', $walkInPackageIds), true);
                                                    $includedNames = $package->packageServices
                                                        ->map(fn ($line): ?string => $line->salonService?->name)
                                                        ->filter()
                                                        ->implode(' + ');
                                                @endphp
                                                <button type="button"
                                                        wire:key="walkin-pkg-{{ $package->id }}"
                                                        wire:click="toggleWalkInPackage({{ $package->id }})"
                                                        class="sfb-item-card {{ $isPkgSelected ? 'is-selected' : '' }}">
                                                    <div class="sfb-item-top">
                                                        <span class="sfb-item-name">{{ $package->name }}</span>
                                                        <span class="sfb-check-circle" aria-hidden="true">
                                                            @if ($isPkgSelected)
                                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                                                    <path d="M20 6 9 17l-5-5"/>
                                                                </svg>
                                                            @endif
                                                        </span>
                                                    </div>
                                                    @if ($includedNames !== '')
                                                        <div style="font-size:.73rem;color:var(--sfb-text-muted);line-height:1.35;">
                                                            {{ $includedNames }}
                                                        </div>
                                                    @endif
                                                    <div class="sfb-item-bottom">
                                                        <span class="sfb-price-tag">{{ number_format((float) $package->price, 2) }} {{ $currency }}</span>
                                                        <span class="sfb-duration-tag">{{ (int) $package->duration_minutes }} د</span>
                                                    </div>
                                                </button>
                                            @empty
                                                <div class="sfb-empty-state" style="padding:24px;grid-column:1/-1;">
                                                    <p style="margin:0;color:var(--sfb-text-muted);font-size:.84rem;">لا توجد باكدجات مطابقة للبحث الحالي.</p>
                                                </div>
                                            @endforelse
                                        </div>
                                    </div>
                                @endif
                            </div>

                            {{-- Live Walk-In Cart Panel --}}
                            <div class="sfb-cart-panel">
                                <div style="display:flex;justify-content:space-between;align-items:center;">
                                    <strong style="font-size:.88rem;">ملخص الخدمات المختارة</strong>
                                    @if ($walkInSummary['count'] > 0)
                                        <button type="button"
                                                wire:click="clearWalkInSelection"
                                                class="sfb-btn sfb-btn-ghost sfb-btn-xs">
                                            مسح الكل
                                        </button>
                                    @endif
                                </div>

                                @if ($walkInSummary['count'] === 0)
                                    <div style="padding:18px 10px;text-align:center;color:var(--sfb-text-muted);font-size:.8rem;border:1px dashed var(--sfb-border-strong);border-radius:12px;">
                                        اختر خدمة أو باكدج من القائمة لإضافتها هنا
                                    </div>
                                @else
                                    <div class="sfb-cart-list">
                                        @foreach ($walkInSummary['services'] as $selectedService)
                                            <div class="sfb-cart-item">
                                                <div style="min-width:0;">
                                                    <div style="font-weight:700;">{{ $selectedService->name }}</div>
                                                    <div style="font-size:.72rem;color:var(--sfb-text-muted);">
                                                        {{ number_format((float) $selectedService->price, 2) }} {{ $currency }} · {{ (int) $selectedService->duration_minutes }} د
                                                    </div>
                                                </div>
                                                <button type="button"
                                                        wire:click="toggleWalkInService({{ $selectedService->id }})"
                                                        class="sfb-cart-remove"
                                                        title="إزالة">×</button>
                                            </div>
                                        @endforeach

                                        @foreach ($walkInSummary['packages'] as $selectedPackage)
                                            <div class="sfb-cart-item">
                                                <div style="min-width:0;">
                                                    <div style="font-weight:700;">باكدج: {{ $selectedPackage->name }}</div>
                                                    <div style="font-size:.72rem;color:var(--sfb-text-muted);">
                                                        {{ number_format((float) $selectedPackage->price, 2) }} {{ $currency }} · {{ (int) $selectedPackage->duration_minutes }} د
                                                    </div>
                                                </div>
                                                <button type="button"
                                                        wire:click="toggleWalkInPackage({{ $selectedPackage->id }})"
                                                        class="sfb-cart-remove"
                                                        title="إزالة">×</button>
                                            </div>
                                        @endforeach
                                    </div>

                                    <div class="sfb-cart-totals">
                                        <div class="sfb-cart-total-row">
                                            <span style="color:var(--sfb-text-muted);">عدد البنود:</span>
                                            <strong>{{ $walkInSummary['count'] }}</strong>
                                        </div>
                                        <div class="sfb-cart-total-row">
                                            <span style="color:var(--sfb-text-muted);">المدة التقديرية:</span>
                                            <strong>{{ $walkInSummary['duration'] }} دقيقة</strong>
                                        </div>
                                        <div class="sfb-cart-total-row" style="font-size:.94rem;padding-top:4px;">
                                            <span style="font-weight:800;">الإجمالي:</span>
                                            <strong style="color:var(--sfb-primary-soft-text);">
                                                {{ number_format((float) $walkInSummary['total'], 2) }} {{ $currency }}
                                            </strong>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="sfb-modal-footer">
                        <button type="button"
                                wire:click="$set('showWalkInModal', false)"
                                class="sfb-btn sfb-btn-secondary">
                            إلغاء
                        </button>
                        <button type="button"
                                wire:click="submitWalkIn"
                                wire:loading.attr="disabled"
                                class="sfb-btn sfb-btn-primary">
                            بدء التنفيذ ({{ $walkInSummary['count'] }})
                        </button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Seat Scheduled Appointment Modal --}}
        @if ($showSeatModal)
            <div class="sfb-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="sfb-seat-title">
                <div class="sfb-modal-panel sfb-modal-sm">
                    <div class="sfb-modal-header">
                        <div>
                            <h3 id="sfb-seat-title" class="sfb-modal-title">تسكين موعد محجوز على المحطة</h3>
                            <p class="sfb-modal-subtitle">ربط الموعد بالمحطة وبدء التنفيذ مباشرة</p>
                        </div>
                        <button type="button" wire:click="$set('showSeatModal', false)" class="sfb-modal-close" aria-label="إغلاق">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="sfb-modal-body space-y-3">
                        <div>
                            <label class="sfb-field-label" for="sfb-seat-appt">اختر الموعد</label>
                            <select id="sfb-seat-appt" wire:model="seatAppointmentId" class="sfb-select">
                                @foreach ($upcoming as $appt)
                                    <option value="{{ $appt->id }}">
                                        {{ $appt->customer?->name ?? $appt->contact_name ?? '#'.$appt->id }} · {{ $appt->start_at?->copy()->timezone($tz)->format('h:i A') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="sfb-field-label" for="sfb-seat-staff">الموظف المنفذ</label>
                            <select id="sfb-seat-staff" wire:model="seatStaffId" class="sfb-select">
                                <option value="">الافتراضي للموعد</option>
                                @foreach ($this->staffMembers as $staff)
                                    <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="sfb-modal-footer">
                        <button type="button" wire:click="$set('showSeatModal', false)" class="sfb-btn sfb-btn-secondary">إلغاء</button>
                        <button type="button" wire:click="submitSeatAppointment" class="sfb-btn sfb-btn-primary">بدء التنفيذ الآن</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Assign Staff Modal --}}
        @if ($showAssignStaffModal)
            @php $modalAppointment = $this->activeModalAppointment; @endphp
            <div class="sfb-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="sfb-assign-title">
                <div class="sfb-modal-panel sfb-modal-sm">
                    <div class="sfb-modal-header">
                        <div>
                            <h3 id="sfb-assign-title" class="sfb-modal-title">تعيين / تغيير الموظف</h3>
                            @if ($modalAppointment)
                                <p class="sfb-modal-subtitle">
                                    العميل: {{ $modalAppointment->customer?->name ?? $modalAppointment->contact_name ?? 'عميل فوري' }}
                                </p>
                            @endif
                        </div>
                        <button type="button" wire:click="$set('showAssignStaffModal', false)" class="sfb-modal-close" aria-label="إغلاق">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="sfb-modal-body space-y-3">
                        @if ($modalAppointment && $modalAppointment->items->count() > 1)
                            <div>
                                <label class="sfb-field-label" for="sfb-assign-scope">نطاق التعيين</label>
                                <select id="sfb-assign-scope" wire:model.live="assignStaffAppointmentServiceId" class="sfb-select">
                                    <option value="">كل خدمات الزيارة</option>
                                    @foreach ($modalAppointment->items as $apptItem)
                                        <option value="{{ $apptItem->id }}">
                                            {{ $apptItem->service_name }}
                                            ({{ $apptItem->staffMember?->name ?? 'بدون موظف' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div>
                            <label class="sfb-field-label" for="sfb-assign-staff">الموظف</label>
                            <select id="sfb-assign-staff" wire:model="assignStaffId" class="sfb-select">
                                <option value="">بدون تعيين</option>
                                @foreach ($this->staffMembers as $staff)
                                    <option value="{{ $staff->id }}">{{ $staff->name }} {{ $staff->job_title ? '- '.$staff->job_title : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="sfb-modal-footer">
                        <button type="button" wire:click="$set('showAssignStaffModal', false)" class="sfb-btn sfb-btn-secondary">إلغاء</button>
                        <button type="button" wire:click="submitAssignStaff" class="sfb-btn sfb-btn-primary">حفظ</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Transfer Station Modal --}}
        @if ($showTransferModal)
            <div class="sfb-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="sfb-transfer-title">
                <div class="sfb-modal-panel sfb-modal-sm">
                    <div class="sfb-modal-header">
                        <div>
                            <h3 id="sfb-transfer-title" class="sfb-modal-title">نقل إلى كرسي أو غرفة أخرى</h3>
                            <p class="sfb-modal-subtitle">اختر محطة متاحة لنقل العميل إليها فوراً</p>
                        </div>
                        <button type="button" wire:click="$set('showTransferModal', false)" class="sfb-modal-close" aria-label="إغلاق">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="sfb-modal-body">
                        <label class="sfb-field-label" for="sfb-transfer-station">المحطة المستهدفة</label>
                        <select id="sfb-transfer-station" wire:model="transferTargetStationId" class="sfb-select">
                            @foreach ($this->stations->where('status', 'available') as $availableStation)
                                <option value="{{ $availableStation->id }}">
                                    {{ $availableStation->name }} ({{ \App\Support\Tenant\SalonCatalog::stationTypeLabel($availableStation->station_type) }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sfb-modal-footer">
                        <button type="button" wire:click="$set('showTransferModal', false)" class="sfb-btn sfb-btn-secondary">إلغاء</button>
                        <button type="button" wire:click="submitTransferStation" class="sfb-btn sfb-btn-primary">نقل الآن</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Upgraded "+ خدمة / منتج" POS Picker Modal --}}
        @if ($showAddItemsModal)
            @php
                $modalAppointment = $this->activeModalAppointment;
                $addSummary = $this->addItemsSummary;
                $extraServicesCount = count($extraServiceIds);
                $extraPackagesCount = count($extraPackageIds);
                $extraRetailCount = (int) array_sum(array_map('intval', $extraRetailQuantities));
                $serviceCategories = $this->serviceCategories;
                $groupedExtraServices = $this->groupedExtraServices;
                $filteredExtraPackages = $this->filteredExtraPackages;
                $retailGroups = $this->retailGroups;
                $groupedExtraRetailItems = $this->groupedExtraRetailItems;
            @endphp
            <div class="sfb-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="sfb-add-items-title">
                <div class="sfb-modal-panel sfb-modal-lg">
                    <div class="sfb-modal-header">
                        <div>
                            <h3 id="sfb-add-items-title" class="sfb-modal-title">إضافة خدمات أو باكدجات أو منتجات للزيارة</h3>
                            <p class="sfb-modal-subtitle">
                                @if ($modalAppointment)
                                    العميل: <strong>{{ $modalAppointment->customer?->name ?? $modalAppointment->contact_name ?? 'عميل فوري' }}</strong>
                                    @if ($modalAppointment->salonStation)
                                        · المحطة: <strong>{{ $modalAppointment->salonStation->name }}</strong>
                                    @endif
                                @endif
                            </p>
                        </div>
                        <button type="button"
                                wire:click="$set('showAddItemsModal', false)"
                                class="sfb-modal-close"
                                aria-label="إغلاق">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="sfb-modal-body">
                        <div class="sfb-pos-layout">
                            <div class="sfb-pos-catalog">
                                <div class="sfb-tabs-bar">
                                    <div class="sfb-tabs" role="tablist">
                                        <button type="button"
                                                role="tab"
                                                aria-selected="{{ $addItemsTab === 'services' ? 'true' : 'false' }}"
                                                wire:click="$set('addItemsTab', 'services')"
                                                class="sfb-tab {{ $addItemsTab === 'services' ? 'is-active' : '' }}">
                                            <span>الخدمات</span>
                                            @if ($extraServicesCount > 0)
                                                <span class="sfb-tab-count">{{ $extraServicesCount }}</span>
                                            @endif
                                        </button>

                                        @if ($this->packages->isNotEmpty())
                                            <button type="button"
                                                    role="tab"
                                                    aria-selected="{{ $addItemsTab === 'packages' ? 'true' : 'false' }}"
                                                    wire:click="$set('addItemsTab', 'packages')"
                                                    class="sfb-tab {{ $addItemsTab === 'packages' ? 'is-active' : '' }}">
                                                <span>الباكدجات</span>
                                                @if ($extraPackagesCount > 0)
                                                    <span class="sfb-tab-count">{{ $extraPackagesCount }}</span>
                                                @endif
                                            </button>
                                        @endif

                                        <button type="button"
                                                role="tab"
                                                aria-selected="{{ $addItemsTab === 'retail' ? 'true' : 'false' }}"
                                                wire:click="$set('addItemsTab', 'retail')"
                                                class="sfb-tab {{ $addItemsTab === 'retail' ? 'is-active' : '' }}">
                                            <span>منتجات البيع</span>
                                            @if ($extraRetailCount > 0)
                                                <span class="sfb-tab-count">{{ $extraRetailCount }}</span>
                                            @endif
                                        </button>
                                    </div>

                                    <div class="sfb-search-box">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                                        </svg>
                                        <input type="text"
                                               wire:model.live.debounce.150ms="addItemsSearch"
                                               class="sfb-input"
                                               placeholder="ابحث عن خدمة أو باكدج أو منتج..." />
                                    </div>
                                </div>

                                @if ($addItemsTab === 'services')
                                    @if (count($serviceCategories) > 1)
                                        <div class="sfb-category-pills">
                                            <button type="button"
                                                    wire:click="$set('addItemsCategory', 'all')"
                                                    class="sfb-pill {{ $addItemsCategory === 'all' ? 'is-active' : '' }}">
                                                <span>الكل</span>
                                                <span>({{ $this->services->count() }})</span>
                                            </button>
                                            @foreach ($serviceCategories as $categoryMeta)
                                                <button type="button"
                                                        wire:click="$set('addItemsCategory', '{{ $categoryMeta['key'] }}')"
                                                        class="sfb-pill {{ $addItemsCategory === $categoryMeta['key'] ? 'is-active' : '' }}">
                                                    <span>{{ $categoryMeta['label'] }}</span>
                                                    <span>({{ $categoryMeta['count'] }})</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="sfb-catalog-scroll">
                                        @forelse ($groupedExtraServices as $section)
                                            <div class="sfb-category-section">
                                                <div class="sfb-category-header">
                                                    <span>{{ $section['label'] }}</span>
                                                    <span class="sfb-category-count">{{ count($section['items']) }} خدمة</span>
                                                </div>
                                                <div class="sfb-item-grid">
                                                    @foreach ($section['items'] as $service)
                                                        @php $isSelected = in_array((int) $service->id, array_map('intval', $extraServiceIds), true); @endphp
                                                        <button type="button"
                                                                wire:key="extra-srv-{{ $service->id }}"
                                                                wire:click="toggleExtraService({{ $service->id }})"
                                                                class="sfb-item-card {{ $isSelected ? 'is-selected' : '' }}">
                                                            <div class="sfb-item-top">
                                                                <span class="sfb-item-name">{{ $service->name }}</span>
                                                                <span class="sfb-check-circle" aria-hidden="true">
                                                                    @if ($isSelected)
                                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                                                            <path d="M20 6 9 17l-5-5"/>
                                                                        </svg>
                                                                    @endif
                                                                </span>
                                                            </div>
                                                            <div class="sfb-item-bottom">
                                                                <span class="sfb-price-tag">{{ number_format((float) $service->price, 2) }} {{ $currency }}</span>
                                                                <span class="sfb-duration-tag">{{ (int) $service->duration_minutes }} د</span>
                                                            </div>
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @empty
                                            <div class="sfb-empty-state" style="padding:24px;">
                                                <p style="margin:0;color:var(--sfb-text-muted);font-size:.84rem;">لا توجد خدمات مطابقة للبحث الحالي.</p>
                                            </div>
                                        @endforelse
                                    </div>
                                @elseif ($addItemsTab === 'packages')
                                    <div class="sfb-catalog-scroll">
                                        <div class="sfb-item-grid">
                                            @forelse ($filteredExtraPackages as $package)
                                                @php
                                                    $isPkgSelected = in_array((int) $package->id, array_map('intval', $extraPackageIds), true);
                                                    $includedNames = $package->packageServices
                                                        ->map(fn ($line): ?string => $line->salonService?->name)
                                                        ->filter()
                                                        ->implode(' + ');
                                                @endphp
                                                <button type="button"
                                                        wire:key="extra-pkg-{{ $package->id }}"
                                                        wire:click="toggleExtraPackage({{ $package->id }})"
                                                        class="sfb-item-card {{ $isPkgSelected ? 'is-selected' : '' }}">
                                                    <div class="sfb-item-top">
                                                        <span class="sfb-item-name">{{ $package->name }}</span>
                                                        <span class="sfb-check-circle" aria-hidden="true">
                                                            @if ($isPkgSelected)
                                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">
                                                                    <path d="M20 6 9 17l-5-5"/>
                                                                </svg>
                                                            @endif
                                                        </span>
                                                    </div>
                                                    @if ($includedNames !== '')
                                                        <div style="font-size:.73rem;color:var(--sfb-text-muted);line-height:1.35;">
                                                            {{ $includedNames }}
                                                        </div>
                                                    @endif
                                                    <div class="sfb-item-bottom">
                                                        <span class="sfb-price-tag">{{ number_format((float) $package->price, 2) }} {{ $currency }}</span>
                                                        <span class="sfb-duration-tag">{{ (int) $package->duration_minutes }} د</span>
                                                    </div>
                                                </button>
                                            @empty
                                                <div class="sfb-empty-state" style="padding:24px;grid-column:1/-1;">
                                                    <p style="margin:0;color:var(--sfb-text-muted);font-size:.84rem;">لا توجد باكدجات مطابقة للبحث الحالي.</p>
                                                </div>
                                            @endforelse
                                        </div>
                                    </div>
                                @else
                                    @if (count($retailGroups) > 1)
                                        <div class="sfb-category-pills">
                                            <button type="button"
                                                    wire:click="$set('addItemsRetailGroup', 'all')"
                                                    class="sfb-pill {{ $addItemsRetailGroup === 'all' ? 'is-active' : '' }}">
                                                <span>كل المنتجات</span>
                                                <span>({{ $this->retailCatalogItems->count() }})</span>
                                            </button>
                                            @foreach ($retailGroups as $groupMeta)
                                                <button type="button"
                                                        wire:click="$set('addItemsRetailGroup', '{{ addslashes($groupMeta['key']) }}')"
                                                        class="sfb-pill {{ $addItemsRetailGroup === $groupMeta['key'] ? 'is-active' : '' }}">
                                                    <span>{{ $groupMeta['label'] }}</span>
                                                    <span>({{ $groupMeta['count'] }})</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="sfb-catalog-scroll">
                                        @forelse ($groupedExtraRetailItems as $groupSection)
                                            <div class="sfb-category-section">
                                                <div class="sfb-category-header">
                                                    <span>{{ $groupSection['label'] }}</span>
                                                    <span class="sfb-category-count">{{ count($groupSection['items']) }} منتج</span>
                                                </div>
                                                <div class="sfb-item-grid">
                                                    @foreach ($groupSection['items'] as $retail)
                                                        @php
                                                            $qty = (int) ($extraRetailQuantities[$retail->id] ?? 0);
                                                            $unitPrice = (float) ($retail->direct_sale_price ?: $retail->sale_price);
                                                        @endphp
                                                        <div wire:key="extra-retail-{{ $retail->id }}"
                                                             class="sfb-item-card {{ $qty > 0 ? 'is-retail-active' : '' }}"
                                                             style="cursor:default;">
                                                            <div class="sfb-item-top">
                                                                <span class="sfb-item-name">{{ $retail->name }}</span>
                                                            </div>
                                                            <div class="sfb-item-bottom">
                                                                <span class="sfb-price-tag" style="color:var(--sfb-success-soft-text);">
                                                                    {{ number_format($unitPrice, 2) }} {{ $currency }}
                                                                </span>
                                                                <div class="sfb-stepper">
                                                                    @if ($qty > 0)
                                                                        <button type="button"
                                                                                wire:click="decrementExtraRetail({{ $retail->id }})"
                                                                                class="sfb-stepper-btn"
                                                                                aria-label="إنقاص الكمية">−</button>
                                                                        <span class="sfb-stepper-val">{{ $qty }}</span>
                                                                    @endif
                                                                    <button type="button"
                                                                            wire:click="incrementExtraRetail({{ $retail->id }})"
                                                                            class="sfb-stepper-btn is-plus"
                                                                            aria-label="زيادة الكمية">+</button>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @empty
                                            <div class="sfb-empty-state" style="padding:24px;">
                                                <p style="margin:0;color:var(--sfb-text-muted);font-size:.84rem;">لا توجد منتجات بيع مطابقة للبحث الحالي.</p>
                                            </div>
                                        @endforelse
                                    </div>
                                @endif
                            </div>

                            {{-- Sticky Add-Items Cart Sidebar --}}
                            <div class="sfb-cart-panel">
                                <div style="display:flex;justify-content:space-between;align-items:center;">
                                    <strong style="font-size:.9rem;">سلة الإضافات</strong>
                                    @if ($addSummary['count'] > 0)
                                        <button type="button"
                                                wire:click="clearExtraSelection"
                                                class="sfb-btn sfb-btn-ghost sfb-btn-xs">
                                            مسح الكل
                                        </button>
                                    @endif
                                </div>

                                <div>
                                    <label class="sfb-field-label" for="sfb-extra-staff">الموظف المنفذ للخدمات المضافة</label>
                                    <select id="sfb-extra-staff" wire:model="extraStaffMemberId" class="sfb-select">
                                        <option value="">الافتراضي للزيارة</option>
                                        @foreach ($this->staffMembers as $staff)
                                            <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                @if ($addSummary['count'] === 0)
                                    <div style="padding:20px 10px;text-align:center;color:var(--sfb-text-muted);font-size:.8rem;border:1px dashed var(--sfb-border-strong);border-radius:12px;">
                                        أضف خدمات أو باكدجات أو منتجات بيع من البطاقات لإدراجها في الفاتورة فوراً
                                    </div>
                                @else
                                    <div class="sfb-cart-list">
                                        @foreach ($addSummary['services'] as $selectedService)
                                            <div class="sfb-cart-item">
                                                <div style="min-width:0;">
                                                    <div style="font-weight:700;">{{ $selectedService->name }}</div>
                                                    <div style="font-size:.72rem;color:var(--sfb-text-muted);">
                                                        خدمة · {{ number_format((float) $selectedService->price, 2) }} {{ $currency }}
                                                    </div>
                                                </div>
                                                <button type="button"
                                                        wire:click="toggleExtraService({{ $selectedService->id }})"
                                                        class="sfb-cart-remove"
                                                        title="إزالة">×</button>
                                            </div>
                                        @endforeach

                                        @foreach ($addSummary['packages'] as $selectedPackage)
                                            <div class="sfb-cart-item">
                                                <div style="min-width:0;">
                                                    <div style="font-weight:700;">باكدج: {{ $selectedPackage->name }}</div>
                                                    <div style="font-size:.72rem;color:var(--sfb-text-muted);">
                                                        {{ number_format((float) $selectedPackage->price, 2) }} {{ $currency }}
                                                    </div>
                                                </div>
                                                <button type="button"
                                                        wire:click="toggleExtraPackage({{ $selectedPackage->id }})"
                                                        class="sfb-cart-remove"
                                                        title="إزالة">×</button>
                                            </div>
                                        @endforeach

                                        @foreach ($addSummary['retail'] as $retailRow)
                                            <div class="sfb-cart-item">
                                                <div style="min-width:0;">
                                                    <div style="font-weight:700;">{{ $retailRow['item']->name }} × {{ $retailRow['quantity'] }}</div>
                                                    <div style="font-size:.72rem;color:var(--sfb-text-muted);">
                                                        منتج · {{ number_format($retailRow['line_total'], 2) }} {{ $currency }}
                                                    </div>
                                                </div>
                                                <div style="display:flex;align-items:center;gap:4px;">
                                                    <button type="button"
                                                            wire:click="decrementExtraRetail({{ $retailRow['item']->id }})"
                                                            class="sfb-stepper-btn"
                                                            style="width:24px;height:24px;font-size:.8rem;"
                                                            title="إنقاص">−</button>
                                                    <button type="button"
                                                            wire:click="incrementExtraRetail({{ $retailRow['item']->id }})"
                                                            class="sfb-stepper-btn is-plus"
                                                            style="width:24px;height:24px;font-size:.8rem;"
                                                            title="زيادة">+</button>
                                                    <button type="button"
                                                            wire:click="removeExtraRetail({{ $retailRow['item']->id }})"
                                                            class="sfb-cart-remove"
                                                            title="إزالة">×</button>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    <div class="sfb-cart-totals">
                                        <div class="sfb-cart-total-row">
                                            <span style="color:var(--sfb-text-muted);">عدد البنود:</span>
                                            <strong>{{ $addSummary['count'] }}</strong>
                                        </div>
                                        @if ($addSummary['duration'] > 0)
                                            <div class="sfb-cart-total-row">
                                                <span style="color:var(--sfb-text-muted);">مدة إضافية:</span>
                                                <strong>{{ $addSummary['duration'] }} دقيقة</strong>
                                            </div>
                                        @endif
                                        <div class="sfb-cart-total-row" style="font-size:.94rem;padding-top:4px;">
                                            <span style="font-weight:800;">إجمالي الإضافات:</span>
                                            <strong style="color:var(--sfb-primary-soft-text);">
                                                {{ number_format((float) $addSummary['total'], 2) }} {{ $currency }}
                                            </strong>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="sfb-modal-footer">
                        <button type="button"
                                wire:click="$set('showAddItemsModal', false)"
                                class="sfb-btn sfb-btn-secondary">
                            إلغاء
                        </button>
                        <button type="button"
                                wire:click="submitAddItems"
                                wire:loading.attr="disabled"
                                class="sfb-btn sfb-btn-primary">
                            تأكيد الإضافة ({{ $addSummary['count'] }})
                        </button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Checkout Modal --}}
        @if ($showCheckoutModal)
            <div class="sfb-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="sfb-checkout-title">
                <div class="sfb-modal-panel sfb-modal-sm">
                    <div class="sfb-modal-header">
                        <div>
                            <h3 id="sfb-checkout-title" class="sfb-modal-title">إنهاء الخدمة وتحصيل الفاتورة</h3>
                            <p class="sfb-modal-subtitle">إغلاق الزيارة وإصدار الفاتورة وإخلاء المحطة</p>
                        </div>
                        <button type="button" wire:click="$set('showCheckoutModal', false)" class="sfb-modal-close" aria-label="إغلاق">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M18 6 6 18M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>

                    <div class="sfb-modal-body space-y-3">
                        <div>
                            <label class="sfb-field-label" for="sfb-checkout-cashbox">الخزنة</label>
                            <select id="sfb-checkout-cashbox" wire:model="checkoutCashBoxId" class="sfb-select">
                                @foreach ($this->cashBoxes as $box)
                                    <option value="{{ $box->id }}">{{ $box->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="sfb-field-label" for="sfb-checkout-discount">خصم إضافي ({{ $currency }})</label>
                            <input id="sfb-checkout-discount" type="number" step="0.01" min="0" wire:model="checkoutDiscount" class="sfb-input" />
                        </div>
                        <div>
                            <label class="sfb-field-label" for="sfb-checkout-paid">المبلغ المدفوع ({{ $currency }})</label>
                            <input id="sfb-checkout-paid" type="number" step="0.01" min="0" wire:model="checkoutPaidAmount" class="sfb-input" />
                        </div>
                    </div>

                    <div class="sfb-modal-footer">
                        <button type="button" wire:click="$set('showCheckoutModal', false)" class="sfb-btn sfb-btn-secondary">إلغاء</button>
                        <button type="button" wire:click="submitCheckout" class="sfb-btn sfb-btn-success">تأكيد التحصيل وإخلاء المحطة</button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
