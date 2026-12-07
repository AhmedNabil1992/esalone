@php
    $inCustomerPanel = $inCustomerPanel ?? false;
    $walletCustomer = auth()->guard('customer')->user();
    $walletLinks = [];
    $alertPreferences = collect();
    $walletToken = null;

    if (tenancy()->initialized && $walletCustomer instanceof \App\Models\Tenant\Customer && $walletCustomer->is_active) {
        $walletToken = $walletCustomer->ensureWalletToken();
        if (filled(config('services.apple_wallet.pass_type_id'))) {
            $walletLinks['apple'] = ['name' => 'Apple Wallet', 'route' => 'tenant.customer.wallet.apple'];
        }
        if (\App\Services\Tenant\GoogleLoyaltyPass::canIssue((int) $walletCustomer->id)) {
            $walletLinks['google'] = ['name' => 'Google Wallet', 'route' => 'tenant.customer.wallet.google'];
        }
        if (str_contains(request()->userAgent() ?? '', 'Android')) {
            $walletLinks = array_reverse($walletLinks, true);
        }
        if ($walletLinks !== []) {
            $alertPreferences = \Illuminate\Support\Facades\DB::connection('tenant')->table('wallet_passes')
                ->where('customer_id', $walletCustomer->id)->whereIn('provider', array_keys($walletLinks))
                ->pluck('offer_alerts', 'provider');
        }
    }
@endphp

@if ($walletLinks !== [] || ($inCustomerPanel && $walletToken))
    <nav @class(['fi-ac fi-align-start flex flex-wrap gap-2' => $inCustomerPanel, 'hero-actions' => ! $inCustomerPanel]) aria-label="بطاقة الولاء">
        @foreach ($walletLinks as $provider => $wallet)
            @php
                $label = $alertPreferences->has($provider)
                    ? 'فتح البطاقة في '.$wallet['name']
                    : 'أضف البطاقة إلى '.$wallet['name'];
                $url = route($wallet['route'], absolute: false);
            @endphp
            @if ($inCustomerPanel)
                <x-filament::button tag="a" :href="$url" icon="heroicon-o-wallet">{{ $label }}</x-filament::button>
            @else
                <a href="{{ $url }}" class="btn {{ $loop->first ? 'btn-primary' : 'btn-outline' }}">{{ $label }}</a>
            @endif

            @if ($alertPreferences->has($provider))
                @php
                    $enabled = (bool) $alertPreferences->get($provider);
                    $alertLabel = ($enabled ? 'إيقاف' : 'تفعيل').' تنبيهات عروض '.$wallet['name'];
                @endphp
                <form method="POST" action="{{ route('tenant.customer.wallet.alerts', absolute: false) }}">
                    @csrf
                    <input type="hidden" name="provider" value="{{ $provider }}">
                    <input type="hidden" name="enabled" value="{{ $enabled ? 0 : 1 }}">
                    @if ($inCustomerPanel)
                        <input type="hidden" name="return_to" value="dashboard">
                        <x-filament::button type="submit" color="gray">{{ $alertLabel }}</x-filament::button>
                    @else
                        <button type="submit" class="btn btn-outline">{{ $alertLabel }}</button>
                    @endif
                </form>
            @endif
        @endforeach

        @if ($walletToken)
            @if ($inCustomerPanel)
                <x-filament::button tag="a" :href="route('tenant.wallet.hub', ['token' => $walletToken], false)" color="primary" outlined icon="heroicon-o-identification">إضافة للـ Wallet والحجز السريع</x-filament::button>
            @else
                <a href="{{ route('tenant.wallet.hub', ['token' => $walletToken], false) }}" class="btn btn-outline">بطاقة الولاء والحجز السريع</a>
            @endif
        @endif
    </nav>
@endif
