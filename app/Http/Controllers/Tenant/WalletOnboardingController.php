<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Customer;
use App\Services\Tenant\GoogleWalletDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class WalletOnboardingController extends Controller
{
    public function show(): Response|RedirectResponse
    {
        abort_unless(tenancy()->initialized, 404);

        $authenticated = Auth::guard('customer')->user();
        if ($authenticated instanceof Customer && $authenticated->is_active) {
            return redirect()->route('tenant.wallet.hub', [
                'token' => $authenticated->ensureWalletToken(),
            ]);
        }

        $design = GoogleWalletDesign::resolveConfig();
        $shopName = $design['program_title'];

        return response()
            ->view('tenant.wallet.join', compact('shopName', 'design'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(tenancy()->initialized, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'phone' => ['required', 'string', 'min:7', 'max:20'],
            'pin' => ['nullable', 'regex:/^\d{4,6}$/'],
        ], [
            'name.required' => 'يرجى إدخال الاسم.',
            'name.min' => 'الاسم قصير جدًا.',
            'phone.required' => 'يرجى إدخال رقم الهاتف.',
            'phone.min' => 'يرجى إدخال رقم هاتف صحيح.',
            'pin.regex' => 'رمز الدخول السريع (PIN) يجب أن يتكون من 4 إلى 6 أرقام.',
        ]);

        $normalized = Customer::normalizePhone($validated['phone']);
        if ($normalized === '' || strlen(preg_replace('/\D+/', '', $normalized) ?? '') < 7) {
            return back()
                ->withInput()
                ->withErrors(['phone' => 'رقم الهاتف غير صالح. أدخل أرقام الهاتف بشكل صحيح.']);
        }

        $existing = self::findCustomerByPhone($validated['phone'], $normalized);
        if ($existing instanceof Customer) {
            $authenticated = Auth::guard('customer')->user();
            if ($authenticated instanceof Customer && (int) $authenticated->id === (int) $existing->id && $existing->is_active) {
                return redirect()->route('tenant.wallet.hub', [
                    'token' => $existing->ensureWalletToken(),
                ]);
            }

            return back()
                ->withInput()
                ->with('wallet_existing_phone', 'هذا الرقم مسجّل بالفعل لدينا. لحماية بياناتك وخصوصية رصيدك، اطلب رابط بطاقة الولاء من الاستقبال أو سجّل الدخول لحسابك.');
        }

        $pin = filled($validated['pin'] ?? null) ? (string) $validated['pin'] : null;

        $customer = Customer::on('tenant')->create([
            'name' => trim($validated['name']),
            'phone' => $normalized,
            'email' => null,
            'password' => $pin,
            'is_active' => true,
            'wallet_token' => bin2hex(random_bytes(32)),
        ]);

        if ($pin !== null) {
            Auth::guard('customer')->login($customer, true);
            $request->session()->regenerate();
        }

        return redirect()
            ->route('tenant.wallet.hub', ['token' => $customer->wallet_token])
            ->with('wallet_success', 'تم تجهيز بطاقة الولاء الخاصة بك! يمكنك إضافتها لمحفظة هاتفك أو حجز موعدك الآن.');
    }

    public static function findCustomerByPhone(string $raw, string $normalized): ?Customer
    {
        $candidates = array_values(array_unique(array_filter([
            trim($raw),
            $normalized,
            ltrim($normalized, '+'),
        ])));

        $direct = Customer::on('tenant')->whereIn('phone', $candidates)->first();
        if ($direct instanceof Customer) {
            return $direct;
        }

        $digits = preg_replace('/\D+/', '', $normalized) ?? '';
        if ($digits === '') {
            return null;
        }

        return Customer::on('tenant')
            ->whereNotNull('phone')
            ->get(['id', 'phone', 'is_active', 'wallet_token'])
            ->first(fn (Customer $candidate): bool => (preg_replace('/\D+/', '', (string) $candidate->phone) ?? '') === $digits);
    }
}
