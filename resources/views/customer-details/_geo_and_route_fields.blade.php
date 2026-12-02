@php
    $currentCustomer = $customerDetail ?? null;
    $days = [
        'monday'    => 'Lunes',
        'tuesday'   => 'Martes',
        'wednesday' => 'Miércoles',
        'thursday'  => 'Jueves',
        'friday'    => 'Viernes',
        'saturday'  => 'Sábado',
        'sunday'    => 'Domingo',
    ];
@endphp

<div style="margin-top:20px;padding:18px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;">
    <div style="font-size:14px;font-weight:700;color:#1E293B;margin-bottom:14px;display:flex;align-items:center;gap:8px;">
        <span>🗺️</span> Ruta Comercial y Geolocalización (GPS)
    </div>

    <div style="display:grid;grid-template-columns:1fr 160px;gap:14px;margin-bottom:16px;" class="grid-cols-mobile-1">
        <div>
            <x-input-label for="route_id" :value="__('Ruta Asignada')" />
            <select id="route_id" name="route_id" class="block mt-1 w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm">
                <option value="">-- Sin ruta asignada --</option>
                @foreach($routes as $route)
                    <option value="{{ $route->id }}" {{ old('route_id', $currentCustomer->route_id ?? '') == $route->id ? 'selected' : '' }}>
                        [{{ $route->code }}] {{ $route->name }}
                    </option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('route_id')" class="mt-1" />
        </div>

        <div>
            <x-input-label for="visit_order" :value="__('Orden de Visita')" />
            <x-text-input id="visit_order" class="block mt-1 w-full" type="number" min="1" name="visit_order"
                :value="old('visit_order', $currentCustomer->visit_order ?? '')" placeholder="Ej: 1, 2, 3" />
            <x-input-error :messages="$errors->get('visit_order')" class="mt-1" />
        </div>
    </div>

    <div style="margin-bottom:12px;">
        <x-input-label for="gmaps_paste" :value="__('Pegar enlace de Google Maps (opcional, extrae coordenadas automáticamente)')" />
        <div style="display:flex;gap:8px;margin-top:4px;flex-wrap:wrap;">
            <input type="text" id="gmaps_paste" class="form-input" style="flex:1;min-width:200px;"
                   placeholder="Ej: https://www.google.com/maps/@3.4516,-76.5320,17z o 3.4516, -76.5320"
                   oninput="extractCoordsFromText(this.value)">
            <button type="button" onclick="captureCurrentGPS()" class="btn-primary" style="background:#059669;white-space:nowrap;">
                📍 Capturar Mi GPS Actual
            </button>
        </div>
        <div id="gps_status_msg" style="font-size:11px;color:#6B7280;margin-top:4px;"></div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px;" class="grid-cols-mobile-1">
        <div>
            <x-input-label for="latitude" :value="__('Latitud')" />
            <x-text-input id="latitude" class="block mt-1 w-full font-mono text-sm" type="number" step="0.0000001" name="latitude"
                :value="old('latitude', $currentCustomer->latitude ?? '')" placeholder="Ej: 3.4516467" />
            <x-input-error :messages="$errors->get('latitude')" class="mt-1" />
        </div>

        <div>
            <x-input-label for="longitude" :value="__('Longitud')" />
            <x-text-input id="longitude" class="block mt-1 w-full font-mono text-sm" type="number" step="0.0000001" name="longitude"
                :value="old('longitude', $currentCustomer->longitude ?? '')" placeholder="Ej: -76.5319854" />
            <x-input-error :messages="$errors->get('longitude')" class="mt-1" />
        </div>
    </div>

    <div>
        <x-input-label :value="__('Días de Visita')" />
        <div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:6px;">
            @foreach($days as $key => $label)
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#374151;cursor:pointer;background:#fff;padding:5px 10px;border:1px solid #E5E7EB;border-radius:6px;">
                    <input type="checkbox" name="visit_{{ $key }}" value="1"
                           {{ old("visit_{$key}", $currentCustomer->{"visit_{$key}"} ?? false) ? 'checked' : '' }}>
                    {{ $label }}
                </label>
            @endforeach
        </div>
    </div>
</div>

<script>
    function captureCurrentGPS() {
        const statusEl = document.getElementById('gps_status_msg');
        if (!navigator.geolocation) {
            statusEl.innerHTML = '<span style="color:#DC2626;">Tu navegador o dispositivo no soporta geolocalización.</span>';
            return;
        }
        statusEl.innerHTML = '<span style="color:#4F46E5;">Obteniendo ubicación GPS de precisión...</span>';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                document.getElementById('latitude').value = pos.coords.latitude.toFixed(7);
                document.getElementById('longitude').value = pos.coords.longitude.toFixed(7);
                statusEl.innerHTML = `<span style="color:#059669;font-weight:700;">✔️ Coordenadas capturadas (precisión ~${Math.round(pos.coords.accuracy)} m).</span>`;
            },
            (err) => {
                statusEl.innerHTML = `<span style="color:#DC2626;">No se pudo obtener GPS: ${err.message}</span>`;
            },
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
        );
    }

    function extractCoordsFromText(text) {
        if (!text) return;
        const match = text.match(/(-?\d{1,2}\.\d+)\s*[,/@]\s*(-?\d{1,3}\.\d+)/);
        if (match) {
            const lat = parseFloat(match[1]);
            const lng = parseFloat(match[2]);
            if (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                document.getElementById('latitude').value = lat.toFixed(7);
                document.getElementById('longitude').value = lng.toFixed(7);
                document.getElementById('gps_status_msg').innerHTML =
                    '<span style="color:#059669;font-weight:700;">✔️ Coordenadas extraídas del enlace/texto.</span>';
            }
        }
    }
</script>
