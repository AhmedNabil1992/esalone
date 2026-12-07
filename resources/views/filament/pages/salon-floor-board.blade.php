<x-filament-panels::page>
    <div wire:poll.15s class="space-y-6">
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
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;background:#fff;padding:16px 20px;border-radius:14px;border:1px solid #e5e7eb;">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;">
                <div>
                    <label style="font-size:.75rem;color:#6b7280;display:block;margin-bottom:4px;">الفرع</label>
                    <select wire:model.live="selectedBranchId" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 12px;font-size:.86rem;background:#fff;">
                        @foreach ($this->branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label style="font-size:.75rem;color:#6b7280;display:block;margin-bottom:4px;">تصفية حسب النوع</label>
                    <select wire:model.live="stationTypeFilter" style="border:1px solid #d1d5db;border-radius:10px;padding:8px 12px;font-size:.86rem;background:#fff;">
                        <option value="all">كل الكراسي والغرف</option>
                        @foreach ($this->stationTypes as $typeKey => $typeLabel)
                            <option value="{{ $typeKey }}">{{ $typeLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:10px;">
                <div style="padding:8px 14px;border-radius:10px;background:#ecfdf5;color:#065f46;font-size:.82rem;font-weight:700;">
                    متاح: {{ $availableCount }}
                </div>
                <div style="padding:8px 14px;border-radius:10px;background:#fffbeb;color:#92400e;font-size:.82rem;font-weight:700;">
                    مشغول: {{ $occupiedCount }}
                </div>
                <div style="padding:8px 14px;border-radius:10px;background:#fef2f2;color:#991b1b;font-size:.82rem;font-weight:700;">
                    صيانة: {{ $maintenanceCount }}
                </div>
                <div style="padding:8px 14px;border-radius:10px;background:#eff6ff;color:#1e40af;font-size:.82rem;font-weight:700;">
                    مواعيد منتظرة: {{ $upcoming->count() }}
                </div>
            </div>
        </div>

        @if ($stations->isEmpty())
            <div style="background:#fff;padding:36px;border-radius:16px;border:1px dashed #cbd5e1;text-align:center;">
                <p style="font-size:1rem;font-weight:700;color:#1e293b;margin:0 0 8px;">لا توجد كراسي أو غرف مضافة لهذا الفرع بعد</p>
                <p style="font-size:.86rem;color:#64748b;margin:0 0 16px;">يمكنك إضافة كراسي الحلاقة أو غرف المساج والسبا دفعة واحدة من صفحة الكراسي والغرف.</p>
                <a href="{{ \App\Filament\Resources\Tenant\SalonStations\SalonStationResource::getUrl('index') }}"
                   style="display:inline-flex;align-items:center;padding:10px 18px;border-radius:10px;background:#2563eb;color:#fff;font-weight:700;font-size:.86rem;text-decoration:none;">
                    إدارة الكراسي والغرف
                </a>
            </div>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:16px;">
                @foreach ($stations as $station)
                    @php
                        $visit = $station->activeAppointment;
                        $isOccupied = $station->status === 'occupied' && $visit;
                        $isMaintenance = $station->status === 'maintenance';
                        $borderColor = $isOccupied ? '#f59e0b' : ($isMaintenance ? '#ef4444' : '#10b981');
                        $bgBadge = $isOccupied ? '#fef3c7' : ($isMaintenance ? '#fee2e2' : '#d1fae5');
                        $textBadge = $isOccupied ? '#92400e' : ($isMaintenance ? '#991b1b' : '#065f46');
                    @endphp

                    <div style="background:#fff;border-radius:16px;border:2px solid {{ $borderColor }};padding:18px;display:flex;flex-direction:column;justify-content:space-between;gap:14px;box-shadow:0 2px 8px rgba(0,0,0,.04);">
                        <div>
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px;">
                                <div>
                                    <div style="font-size:1.05rem;font-weight:800;color:#0f172a;">{{ $station->name }}</div>
                                    <div style="font-size:.76rem;color:#64748b;">
                                        {{ \App\Support\Tenant\SalonCatalog::stationTypeLabel($station->station_type) }}
                                        @if ($station->code)
                                            · {{ $station->code }}
                                        @endif
                                    </div>
                                </div>
                                <span style="padding:4px 10px;border-radius:999px;font-size:.74rem;font-weight:700;background:{{ $bgBadge }};color:{{ $textBadge }};">
                                    {{ \App\Support\Tenant\SalonCatalog::stationStatusLabel($station->status) }}
                                </span>
                            </div>

                            @if ($isOccupied)
                                <div style="padding:12px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;space-y:8px;">
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                                        <strong style="font-size:.88rem;color:#0f172a;">
                                            {{ $visit->customer?->name ?? $visit->contact_name ?? 'عميل فوري (Walk-in)' }}
                                        </strong>
                                        <span style="font-size:.78rem;font-weight:800;color:#2563eb;">
                                            {{ number_format((float) $visit->total_price, 2) }} {{ $currency }}
                                        </span>
                                    </div>

                                    <div style="font-size:.76rem;color:#475569;margin-bottom:8px;">
                                        بدأ: {{ ($visit->started_at ?? $visit->start_at)?->copy()->timezone($tz)->format('h:i A') }}
                                        · الموظف الرئيسي: <strong>{{ $visit->staffMember?->name ?? 'لم يُعيّن بعد' }}</strong>
                                    </div>

                                    <div style="display:flex;flex-direction:column;gap:6px;">
                                        @foreach ($visit->items as $item)
                                            <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;padding:6px 8px;border-radius:8px;background:#fff;border:1px solid #e2e8f0;font-size:.76rem;">
                                                <div>
                                                    <span style="font-weight:700;color:#1e293b;">{{ $item->service_name }}</span>
                                                    <span style="color:#64748b;">
                                                        ({{ $item->staffMember?->name ?? $visit->staffMember?->name ?? 'بدون موظف' }})
                                                    </span>
                                                </div>
                                                <button type="button"
                                                        wire:click="openAssignStaffModal({{ $visit->id }}, {{ $item->id }})"
                                                        style="border:1px solid #cbd5e1;background:#f8fafc;border-radius:6px;padding:2px 8px;font-size:.7rem;font-weight:700;cursor:pointer;">
                                                    تعيين موظف
                                                </button>
                                            </div>
                                        @endforeach

                                        @foreach ($visit->retailItems as $retail)
                                            <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 8px;border-radius:8px;background:#fefce8;border:1px solid #fde047;font-size:.75rem;">
                                                <span>منتج: {{ $retail->item_name }} × {{ $retail->quantity }}</span>
                                                <strong>{{ number_format((float) $retail->unit_price * $retail->quantity, 2) }} {{ $currency }}</strong>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @else
                                <div style="padding:12px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;font-size:.8rem;color:#64748b;">
                                    الموظف الافتراضي: <strong>{{ $station->defaultStaffMember?->name ?? 'أي موظف متاح' }}</strong>
                                </div>
                            @endif
                        </div>

                        <div style="display:flex;flex-wrap:wrap;gap:8px;">
                            @if ($isOccupied)
                                <button type="button" wire:click="openAssignStaffModal({{ $visit->id }})"
                                        style="flex:1;min-width:110px;padding:8px 10px;border-radius:9px;border:1px solid #cbd5e1;background:#fff;font-size:.78rem;font-weight:700;cursor:pointer;">
                                    تغيير الموظف
                                </button>
                                <button type="button" wire:click="openTransferModal({{ $visit->id }})"
                                        style="flex:1;min-width:110px;padding:8px 10px;border-radius:9px;border:1px solid #cbd5e1;background:#fff;font-size:.78rem;font-weight:700;cursor:pointer;">
                                    نقل لمحطة أخرى
                                </button>
                                <button type="button" wire:click="openAddItemsModal({{ $visit->id }})"
                                        style="flex:1;min-width:110px;padding:8px 10px;border-radius:9px;border:1px solid #cbd5e1;background:#fff;font-size:.78rem;font-weight:700;cursor:pointer;">
                                    + خدمة / منتج
                                </button>
                                <button type="button" wire:click="openCheckoutModal({{ $visit->id }})"
                                        style="width:100%;padding:10px 12px;border-radius:9px;border:0;background:#059669;color:#fff;font-size:.84rem;font-weight:800;cursor:pointer;">
                                    إنهاء وتحصيل الفاتورة
                                </button>
                            @elseif (! $isMaintenance)
                                <button type="button" wire:click="openWalkInModal({{ $station->id }})"
                                        style="flex:1;padding:9px 12px;border-radius:9px;border:0;background:#2563eb;color:#fff;font-size:.82rem;font-weight:700;cursor:pointer;">
                                    عميل جديد (Walk-in)
                                </button>
                                @if ($upcoming->isNotEmpty())
                                    <button type="button" wire:click="openSeatModal({{ $station->id }})"
                                            style="flex:1;padding:9px 12px;border-radius:9px;border:1px solid #2563eb;background:#eff6ff;color:#1d4ed8;font-size:.82rem;font-weight:700;cursor:pointer;">
                                        بدء موعد محجوز
                                    </button>
                                @endif
                                <button type="button" wire:click="toggleMaintenance({{ $station->id }})"
                                        style="padding:9px 10px;border-radius:9px;border:1px solid #e2e8f0;background:#fff;color:#64748b;font-size:.76rem;font-weight:700;cursor:pointer;">
                                    صيانة
                                </button>
                            @else
                                <button type="button" wire:click="toggleMaintenance({{ $station->id }})"
                                        style="width:100%;padding:9px 12px;border-radius:9px;border:1px solid #10b981;background:#ecfdf5;color:#065f46;font-size:.82rem;font-weight:700;cursor:pointer;">
                                    إعادة تفعيل المحطة
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Walk-In Modal --}}
        @if ($showWalkInModal)
            <div style="position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:50;display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:18px;width:min(560px,100%);max-height:90vh;overflow-y:auto;padding:24px;">
                    <h3 style="margin:0 0 14px;font-size:1.1rem;font-weight:800;">بدء خدمة لعميل جديد (Walk-in)</h3>
                    <div style="display:grid;gap:12px;">
                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">العميل (اختياري)</label>
                            <select wire:model="walkInCustomerId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;">
                                <option value="">عميل فوري بدون تسجيل</option>
                                @foreach ($this->customers as $customer)
                                    <option value="{{ $customer->id }}">{{ $customer->name }} ({{ $customer->phone }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">الموظف المكلف (اختياري الآن)</label>
                            <select wire:model="walkInStaffId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;">
                                <option value="">سيتم التعيين لاحقاً</option>
                                @foreach ($this->staffMembers as $staff)
                                    <option value="{{ $staff->id }}">{{ $staff->name }} {{ $staff->job_title ? '- '.$staff->job_title : '' }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">الخدمات</label>
                            <select wire:model="walkInServiceIds" multiple style="width:100%;min-height:110px;border:1px solid #d1d5db;border-radius:10px;padding:6px;">
                                @foreach ($this->services as $service)
                                    <option value="{{ $service->id }}">{{ $service->name }} ({{ number_format((float) $service->price, 2) }} {{ $currency }})</option>
                                @endforeach
                            </select>
                        </div>

                        @if ($this->packages->isNotEmpty())
                            <div>
                                <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">الباكدجات (مثل باكدج العريس)</label>
                                <select wire:model="walkInPackageIds" multiple style="width:100%;min-height:90px;border:1px solid #d1d5db;border-radius:10px;padding:6px;">
                                    @foreach ($this->packages as $package)
                                        <option value="{{ $package->id }}">{{ $package->name }} ({{ number_format((float) $package->price, 2) }} {{ $currency }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">ملاحظات</label>
                            <input type="text" wire:model="walkInNotes" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;" placeholder="ملاحظات للخدمة..." />
                        </div>
                    </div>

                    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px;">
                        <button type="button" wire:click="$set('showWalkInModal', false)" style="padding:9px 16px;border-radius:10px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">إلغاء</button>
                        <button type="button" wire:click="submitWalkIn" style="padding:9px 18px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-weight:700;cursor:pointer;">بدء التنفيذ</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Seat Scheduled Appointment Modal --}}
        @if ($showSeatModal)
            <div style="position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:50;display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:18px;width:min(480px,100%);padding:24px;">
                    <h3 style="margin:0 0 14px;font-size:1.1rem;font-weight:800;">تسكين موعد محجوز على المحطة</h3>
                    <div style="display:grid;gap:12px;">
                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">اختر الموعد</label>
                            <select wire:model="seatAppointmentId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;">
                                @foreach ($upcoming as $appt)
                                    <option value="{{ $appt->id }}">
                                        {{ $appt->customer?->name ?? $appt->contact_name ?? '#'.$appt->id }} · {{ $appt->start_at?->copy()->timezone($tz)->format('h:i A') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">الموظف المنفذ</label>
                            <select wire:model="seatStaffId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;">
                                <option value="">الافتراضي للموعد</option>
                                @foreach ($this->staffMembers as $staff)
                                    <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px;">
                        <button type="button" wire:click="$set('showSeatModal', false)" style="padding:9px 16px;border-radius:10px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">إلغاء</button>
                        <button type="button" wire:click="submitSeatAppointment" style="padding:9px 18px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-weight:700;cursor:pointer;">بدء التنفيذ الآن</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Assign Staff Modal --}}
        @if ($showAssignStaffModal)
            <div style="position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:50;display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:18px;width:min(420px,100%);padding:24px;">
                    <h3 style="margin:0 0 14px;font-size:1.1rem;font-weight:800;">تعيين / تغيير الموظف</h3>
                    <select wire:model="assignStaffId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:10px;">
                        <option value="">بدون تعيين</option>
                        @foreach ($this->staffMembers as $staff)
                            <option value="{{ $staff->id }}">{{ $staff->name }} {{ $staff->job_title ? '- '.$staff->job_title : '' }}</option>
                        @endforeach
                    </select>
                    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px;">
                        <button type="button" wire:click="$set('showAssignStaffModal', false)" style="padding:9px 16px;border-radius:10px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">إلغاء</button>
                        <button type="button" wire:click="submitAssignStaff" style="padding:9px 18px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-weight:700;cursor:pointer;">حفظ</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Transfer Station Modal --}}
        @if ($showTransferModal)
            <div style="position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:50;display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:18px;width:min(420px,100%);padding:24px;">
                    <h3 style="margin:0 0 14px;font-size:1.1rem;font-weight:800;">نقل إلى كرسي أو غرفة أخرى</h3>
                    <select wire:model="transferTargetStationId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:10px;">
                        @foreach ($this->stations->where('status', 'available') as $availableStation)
                            <option value="{{ $availableStation->id }}">{{ $availableStation->name }} ({{ \App\Support\Tenant\SalonCatalog::stationTypeLabel($availableStation->station_type) }})</option>
                        @endforeach
                    </select>
                    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px;">
                        <button type="button" wire:click="$set('showTransferModal', false)" style="padding:9px 16px;border-radius:10px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">إلغاء</button>
                        <button type="button" wire:click="submitTransferStation" style="padding:9px 18px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-weight:700;cursor:pointer;">نقل الآن</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Add Items Modal --}}
        @if ($showAddItemsModal)
            <div style="position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:50;display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:18px;width:min(520px,100%);padding:24px;">
                    <h3 style="margin:0 0 14px;font-size:1.1rem;font-weight:800;">إضافة خدمة أو باكدج أو منتج بيع</h3>
                    <div style="display:grid;gap:12px;">
                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">خدمات إضافية</label>
                            <select wire:model="extraServiceIds" multiple style="width:100%;min-height:90px;border:1px solid #d1d5db;border-radius:10px;padding:6px;">
                                @foreach ($this->services as $service)
                                    <option value="{{ $service->id }}">{{ $service->name }} ({{ number_format((float) $service->price, 2) }} {{ $currency }})</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($this->packages->isNotEmpty())
                            <div>
                                <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">باكدجات إضافية</label>
                                <select wire:model="extraPackageIds" multiple style="width:100%;min-height:70px;border:1px solid #d1d5db;border-radius:10px;padding:6px;">
                                    @foreach ($this->packages as $package)
                                        <option value="{{ $package->id }}">{{ $package->name }} ({{ number_format((float) $package->price, 2) }} {{ $currency }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div style="display:grid;grid-template-columns:2fr 1fr;gap:8px;">
                            <div>
                                <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">منتج بيع (شامبو، واكس، زيت...)</label>
                                <select wire:model="extraRetailCatalogItemId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;">
                                    <option value="">بدون منتج</option>
                                    @foreach ($this->retailCatalogItems as $retail)
                                        <option value="{{ $retail->id }}">{{ $retail->name }} ({{ number_format((float) ($retail->direct_sale_price ?: $retail->sale_price), 2) }} {{ $currency }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">الكمية</label>
                                <input type="number" min="1" wire:model="extraRetailQty" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;" />
                            </div>
                        </div>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px;">
                        <button type="button" wire:click="$set('showAddItemsModal', false)" style="padding:9px 16px;border-radius:10px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">إلغاء</button>
                        <button type="button" wire:click="submitAddItems" style="padding:9px 18px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-weight:700;cursor:pointer;">إضافة</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Checkout Modal --}}
        @if ($showCheckoutModal)
            <div style="position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:50;display:flex;align-items:center;justify-content:center;padding:16px;">
                <div style="background:#fff;border-radius:18px;width:min(440px,100%);padding:24px;">
                    <h3 style="margin:0 0 14px;font-size:1.1rem;font-weight:800;">إنهاء الخدمة وتحصيل الفاتورة</h3>
                    <div style="display:grid;gap:12px;">
                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">الخزنة</label>
                            <select wire:model="checkoutCashBoxId" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;">
                                @foreach ($this->cashBoxes as $box)
                                    <option value="{{ $box->id }}">{{ $box->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">خصم إضافي ({{ $currency }})</label>
                            <input type="number" step="0.01" min="0" wire:model="checkoutDiscount" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;" />
                        </div>
                        <div>
                            <label style="display:block;font-size:.82rem;font-weight:700;margin-bottom:4px;">المبلغ المدفوع ({{ $currency }})</label>
                            <input type="number" step="0.01" min="0" wire:model="checkoutPaidAmount" style="width:100%;border:1px solid #d1d5db;border-radius:10px;padding:9px;" />
                        </div>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px;">
                        <button type="button" wire:click="$set('showCheckoutModal', false)" style="padding:9px 16px;border-radius:10px;border:1px solid #d1d5db;background:#fff;cursor:pointer;">إلغاء</button>
                        <button type="button" wire:click="submitCheckout" style="padding:9px 18px;border-radius:10px;border:0;background:#059669;color:#fff;font-weight:700;cursor:pointer;">تأكيد التحصيل وإخلاء المحطة</button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
