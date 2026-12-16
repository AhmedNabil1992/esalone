@component('mail::message')
# تقرير غلق الوردية رقم {{ $shift->shift_no }} 📊

تم إغلاق الوردية بنجاح. إليك تفاصيل التقرير المالي للوردية:

### 👤 معلومات الوردية:
* **تاريخ الوردية:** {{ $shift->shift_date->format('Y-m-d') }}
* **افتتح بواسطة:** {{ $shift->opener?->name ?? 'غير معروف' }}
* **أغلق بواسطة:** {{ $shift->closer?->name ?? 'غير معروف' }}
* **بداية الوردية:** {{ $shift->shift_from ? app(\App\Support\Tenant\TenantClock::class)->utcToLocal($shift->shift_from)->format('Y-m-d h:i A') : '-' }}
* **نهاية الوردية:** {{ $shift->shift_to ? app(\App\Support\Tenant\TenantClock::class)->utcToLocal($shift->shift_to)->format('Y-m-d h:i A') : '-' }}

---

### 💵 الملخص المالي وتسوية النقدية:
* **رصيد البداية (الافتتاحي):** {{ number_format($shift->start_amount, 2) }} {{ $currencySymbol }}
* **الرصيد الدفتري المتوقع:** {{ number_format($expected_cash, 2) }} {{ $currencySymbol }}
* **الرصيد الفعلي بالدرج:** {{ number_format($shift->actual_amount, 2) }} {{ $currencySymbol }}
* **الفارق (العجز/الزيادة):**
@if($discrepancy < 0.0)
🔴 **عجز بقيمة: {{ number_format(abs($discrepancy), 2) }} {{ $currencySymbol }}**
@elseif($discrepancy > 0.0)
🟢 **زيادة بقيمة: {{ number_format($discrepancy, 2) }} {{ $currencySymbol }}**
@else
✅ **مطابق تماماً (لا توجد فروقات)**
@endif

---

### 📈 تفاصيل الإيرادات والمصروفات:
* **إيرادات الجلسات والخدمات:** {{ number_format($shift->playstation_amount, 2) }} {{ $currencySymbol }}
* **إيرادات المبيعات (البوفيه/المتجر):** {{ number_format($shift->sales_amount, 2) }} {{ $currencySymbol }}
* **مجموع الخدمات المضافة:** {{ number_format($shift->service_amount, 2) }} {{ $currencySymbol }}
* **مجموع الضرائب المحصلة:** {{ number_format($shift->tax_amount, 2) }} {{ $currencySymbol }}
* **إجمالي الخصومات الممنوحة:** {{ number_format($shift->discount_amount, 2) }} {{ $currencySymbol }}
* **المشتريات:** {{ number_format($shift->purchase_amount, 2) }} {{ $currencySymbol }}
* **المصروفات:** {{ number_format($shift->expenses_amount, 2) }} {{ $currencySymbol }}
* **الآجل (ديون الفواتير المتبقية):** {{ number_format($shift->credit_amount, 2) }} {{ $currencySymbol }}

---

### 📝 ملاحظات الكاشير:
{{ $shift->notes ?: 'لا توجد ملاحظات إضافية' }}

مع تحياتنا،  
نظام إدارة الصالونات
@endcomponent
