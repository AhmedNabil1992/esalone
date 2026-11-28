@php
    $locationState = \Illuminate\Support\Str::beforeLast($getStatePath(), '.');
@endphp

<div
    x-data="(() => {
        let map;
        let marker;
        let resizeObserver;
        let destroyed = false;

        return {
            opened: false,
            loading: false,
            unavailable: false,
            async openMap() {
                this.opened = true;
                if (map || this.loading) return;

                this.loading = true;
                this.unavailable = false;
                try {
                    const loadAsset = (tag, attributes) => new Promise((resolve, reject) => {
                        const element = Object.assign(document.createElement(tag), attributes, { crossOrigin: 'anonymous' });
                        element.onload = resolve;
                        element.onerror = () => {
                            element.remove();
                            reject(new Error('Map asset unavailable'));
                        };
                        document.head.appendChild(element);
                    });
                    window.esaloneWalletLeaflet ??= Promise.all([
                        loadAsset('link', {
                            rel: 'stylesheet',
                            href: 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css',
                            integrity: 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=',
                        }),
                        loadAsset('script', {
                            src: 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js',
                            integrity: 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=',
                        }),
                    ]).then(() => window.L).catch(error => {
                        delete window.esaloneWalletLeaflet;
                        throw error;
                    });

                    const leaflet = await window.esaloneWalletLeaflet;
                    if (destroyed) return;

                    const latitudePath = @js($locationState.'.latitude');
                    const longitudePath = @js($locationState.'.longitude');
                    const latitude = this.$wire.$get(latitudePath);
                    const longitude = this.$wire.$get(longitudePath);
                    const hasLocation = latitude !== null && latitude !== '' && longitude !== null && longitude !== ''
                        && Number.isFinite(Number(latitude)) && Number.isFinite(Number(longitude));
                    const position = hasLocation ? [Number(latitude), Number(longitude)] : [26.8, 30.8];

                    map = leaflet.map(this.$refs.map, { scrollWheelZoom: false }).setView(position, hasLocation ? 16 : 6);
                    leaflet.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19,
                        attribution: '&copy; <a href=https://www.openstreetmap.org/copyright>OpenStreetMap</a>',
                    }).addTo(map);

                    const mark = point => {
                        if (marker) marker.setLatLng(point);
                        else marker = leaflet.circleMarker(point, { radius: 8 }).addTo(map);
                    };
                    if (hasLocation) mark(position);
                    map.on('click', ({ latlng }) => {
                        const longitude = latlng.wrap().lng;
                        mark([latlng.lat, longitude]);
                        this.$wire.$set(latitudePath, latlng.lat.toFixed(6), false);
                        this.$wire.$set(longitudePath, longitude.toFixed(6), false);
                    });
                    resizeObserver = new ResizeObserver(() => map?.invalidateSize());
                    resizeObserver.observe(this.$refs.map);
                } catch (error) {
                    map?.remove();
                    map = null;
                    marker = null;
                    this.unavailable = true;
                } finally {
                    this.loading = false;
                }
            },
            destroy() {
                destroyed = true;
                resizeObserver?.disconnect();
                map?.remove();
                map = null;
            },
        };
    })()"
>
    <x-filament::button type="button" color="gray" icon="heroicon-o-map-pin" x-on:click="openMap()" x-bind:disabled="loading">
        تحديد الموقع على الخريطة
    </x-filament::button>
    <p x-show="loading" x-cloak role="status">جاري تحميل الخريطة…</p>
    <p x-show="unavailable" x-cloak role="status">تعذّر تحميل الخريطة. يمكنك إدخال الإحداثيات يدويًا.</p>
    <div x-show="opened && !unavailable" x-cloak class="mt-3">
        <p class="mb-2 text-sm">اضغط على موقع الصالون أو الفرع لتحديده.</p>
        <div wire:ignore x-ref="map" aria-label="خريطة اختيار الموقع" style="height: 20rem; isolation: isolate;" class="rounded-lg"></div>
    </div>
</div>
