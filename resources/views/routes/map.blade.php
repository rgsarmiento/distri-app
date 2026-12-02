<x-app-layout>
    <x-slot name="header">Mapa de Ruta y Exportación GPS</x-slot>

    {{-- Leaflet CSS/JS (gratuito, sin API key) --}}
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>

    {{-- Barra de Selección y Filtros --}}
    <div class="card" style="padding:20px;margin-bottom:20px;">
        <form method="GET" action="{{ route('routes.map') }}"
              style="display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end;">

            <div style="flex:1;min-width:240px;">
                <label class="form-label">Ruta a Trazar</label>
                <select name="route_id" class="form-input" onchange="this.form.submit()">
                    @if($routes->isEmpty())
                        <option value="">No hay rutas activas</option>
                    @else
                        @foreach($routes as $route)
                            <option value="{{ $route->id }}" {{ ($selectedRoute && $selectedRoute->id === $route->id) ? 'selected' : '' }}>
                                [{{ $route->code }}] {{ $route->name }}
                            </option>
                        @endforeach
                    @endif
                </select>
            </div>

            <div style="display:flex;gap:14px;align-items:center;padding-bottom:6px;flex-wrap:wrap;">
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#374151;cursor:pointer;">
                    <input type="checkbox" name="today_only" value="1" {{ request()->boolean('today_only') ? 'checked' : '' }} onchange="this.form.submit()">
                    Solo visita hoy
                </label>
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#374151;cursor:pointer;">
                    <input type="checkbox" name="pending_orders" value="1" {{ request()->boolean('pending_orders') ? 'checked' : '' }} onchange="this.form.submit()">
                    Solo con pedidos pendientes
                </label>
            </div>

            <div style="display:flex;gap:8px;">
                <button type="submit" class="btn-primary">Actualizar Mapa</button>
                <a href="{{ route('routes.select') }}" class="btn-secondary">Cambiar Ruta Activa</a>
            </div>
        </form>
    </div>

    @if(!$selectedRoute)
        <div class="card" style="padding:48px;text-align:center;color:#9CA3AF;">
            <div style="font-size:40px;margin-bottom:10px;">🗺️</div>
            <div style="font-size:15px;font-weight:700;color:#374151;">No hay rutas disponibles para trazar</div>
            <p style="font-size:13px;margin-top:4px;">Crea una ruta primero y asigna clientes con coordenadas GPS.</p>
        </div>
    @else
        {{-- Resumen y Botones de Exportación a Google Maps --}}
        <div class="card" style="padding:20px;margin-bottom:20px;">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px;">
                <div>
                    <div style="font-size:12px;font-weight:700;color:#6C3DE0;text-transform:uppercase;">
                        Ruta Seleccionada • Código {{ $selectedRoute->code }}
                    </div>
                    <h2 style="font-size:18px;font-weight:800;color:#1E1B2E;margin:2px 0 0 0;">
                        {{ $selectedRoute->name }}
                    </h2>
                    <div style="font-size:12px;color:#6B7280;margin-top:4px;">
                        Total clientes: <strong>{{ $customers->count() }}</strong> •
                        Con GPS: <strong style="color:#059669;">{{ $geolocatedCustomers->count() }}</strong> •
                        Sin GPS: <strong style="color:#D97706;">{{ $missingGeoCustomers->count() }}</strong>
                    </div>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:8px;">
                    @forelse($googleMapsSegments as $seg)
                        <a href="{{ $seg['url'] }}" target="_blank" rel="noopener noreferrer"
                           class="btn-primary" style="background:#059669;font-size:12px;padding:9px 14px;">
                            🗺️ Abrir en Google Maps
                            @if(count($googleMapsSegments) > 1)
                                (Tramo {{ $seg['index'] }}: #{{ $seg['from'] }}-{{ $seg['to'] }})
                            @else
                                ({{ $seg['count'] }} paradas)
                            @endif
                        </a>
                    @empty
                        <span style="font-size:12px;color:#D97706;background:#FEF3C7;padding:8px 14px;border-radius:8px;font-weight:600;">
                            ⚠️ Agrega coordenadas GPS a los clientes para exportar la ruta
                        </span>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="grid-cols-mobile-1" style="display:grid;grid-template-columns:1.25fr 1fr;gap:20px;align-items:start;">
            {{-- Mapa Interactivo Leaflet --}}
            <div class="card" style="padding:16px;">
                <div style="font-size:14px;font-weight:700;color:#1E1B2E;margin-bottom:10px;display:flex;justify-content:space-between;align-items:center;">
                    <span>📍 Vista Previa del Recorrido</span>
                    <span style="font-size:11px;color:#6B7280;">Haz clic en un marcador para ir con Waze o Maps</span>
                </div>
                <div id="route_map" style="height:460px;border-radius:12px;border:1px solid #E5E7EB;z-index:1;"></div>
            </div>

            {{-- Lista de Paradas con Navegación Individual --}}
            <div class="card" style="padding:20px;">
                <div style="font-size:14px;font-weight:700;color:#1E1B2E;margin-bottom:12px;">
                    🚗 Paradas de la Ruta ({{ $geolocatedCustomers->count() }} geolocalizadas)
                </div>

                @if($geolocatedCustomers->isEmpty())
                    <div style="padding:24px;text-align:center;color:#9CA3AF;font-size:13px;">
                        Ningún cliente de esta ruta tiene coordenadas GPS configuradas todavía.
                    </div>
                @else
                    <div style="display:flex;flex-direction:column;gap:10px;max-height:430px;overflow-y:auto;padding-right:4px;">
                        @foreach($geolocatedCustomers as $idx => $cust)
                            <div style="padding:12px;border:1px solid #E5E7EB;border-radius:10px;background:#FAFAFF;">
                                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                                    <div>
                                        <span style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#6C3DE0;color:#fff;font-size:11px;font-weight:800;margin-right:6px;">
                                            {{ $idx + 1 }}
                                        </span>
                                        <strong style="font-size:13.5px;color:#1E1B2E;">{{ $cust->full_name }}</strong>
                                        <div style="font-size:11px;color:#6B7280;margin-top:3px;">
                                            {{ $cust->address }} {{ $cust->municipality ? '• ' . $cust->municipality : '' }}
                                        </div>
                                        <div style="font-size:11px;color:#9CA3AF;font-family:monospace;margin-top:2px;">
                                            Tel: {{ $cust->phone }} • GPS: {{ $cust->latitude }}, {{ $cust->longitude }}
                                        </div>
                                    </div>
                                </div>

                                <div style="display:flex;gap:6px;margin-top:10px;flex-wrap:wrap;">
                                    <a href="https://waze.com/ul?ll={{ $cust->latitude }},{{ $cust->longitude }}&navigate=yes"
                                       target="_blank" rel="noopener noreferrer"
                                       class="btn-primary" style="padding:5px 10px;font-size:11px;background:#0891B2;">
                                        🚗 Ir con Waze
                                    </a>
                                    <a href="https://www.google.com/maps/dir/?api=1&destination={{ $cust->latitude }},{{ $cust->longitude }}&travelmode=driving"
                                       target="_blank" rel="noopener noreferrer"
                                       class="btn-secondary" style="padding:5px 10px;font-size:11px;">
                                        🗺️ Google Maps
                                    </a>
                                    <a href="{{ route('orders.create') }}?customer_id={{ $cust->id }}"
                                       class="btn-secondary" style="padding:5px 10px;font-size:11px;">
                                        + Pedido
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($missingGeoCustomers->isNotEmpty())
                    <div style="margin-top:18px;padding-top:14px;border-top:1px solid #E5E7EB;">
                        <div style="font-size:12px;font-weight:700;color:#B45309;margin-bottom:8px;">
                            ⚠️ Clientes en esta ruta sin coordenadas GPS ({{ $missingGeoCustomers->count() }})
                        </div>
                        <div style="display:flex;flex-direction:column;gap:6px;max-height:150px;overflow-y:auto;">
                            @foreach($missingGeoCustomers as $mc)
                                <div style="display:flex;justify-content:space-between;align-items:center;font-size:12px;padding:6px 10px;background:#FFFBEB;border:1px solid #FDE68A;border-radius:6px;">
                                    <span style="color:#92400E;font-weight:600;">{{ $mc->full_name }}</span>
                                    <a href="{{ route('customer-details.edit', $mc->id) }}" style="color:#6C3DE0;font-weight:700;text-decoration:none;">
                                        Agregar GPS →
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const points = @json($mapPoints);

                const defaultCenter = points.length > 0 ? [points[0].lat, points[0].lng] : [3.4516, -76.5320];
                const map = L.map('route_map').setView(defaultCenter, points.length > 0 ? 13 : 6);

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap'
                }).addTo(map);

                if (points.length > 0) {
                    const latlngs = [];
                    points.forEach(p => {
                        const pos = [p.lat, p.lng];
                        latlngs.push(pos);

                        const icon = L.divIcon({
                            className: 'custom-route-marker',
                            html: `<div style="background:#6C3DE0;color:#fff;width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:12px;border:2px solid #fff;box-shadow:0 2px 6px rgba(0,0,0,0.3);">${p.num}</div>`,
                            iconSize: [26, 26],
                            iconAnchor: [13, 13],
                        });

                        const wazeUrl = `https://waze.com/ul?ll=${p.lat},${p.lng}&navigate=yes`;
                        const gmapsUrl = `https://www.google.com/maps/dir/?api=1&destination=${p.lat},${p.lng}&travelmode=driving`;

                        L.marker(pos, { icon }).addTo(map).bindPopup(`
                            <div style="min-width:180px;">
                                <div style="font-weight:800;color:#1E1B2E;">#${p.num} ${p.name}</div>
                                <div style="font-size:11px;color:#6B7280;margin:3px 0 8px 0;">${p.address}</div>
                                <div style="display:flex;gap:6px;">
                                    <a href="${wazeUrl}" target="_blank" style="background:#0891B2;color:#fff;padding:4px 8px;border-radius:4px;text-decoration:none;font-size:11px;font-weight:700;">Waze</a>
                                    <a href="${gmapsUrl}" target="_blank" style="background:#059669;color:#fff;padding:4px 8px;border-radius:4px;text-decoration:none;font-size:11px;font-weight:700;">Maps</a>
                                </div>
                            </div>
                        `);
                    });

                    if (latlngs.length > 1) {
                        L.polyline(latlngs, { color: '#6C3DE0', weight: 3, dashArray: '6, 6' }).addTo(map);
                    }

                    map.fitBounds(L.latLngBounds(latlngs), { padding: [35, 35] });
                }
            });
        </script>
    @endif
</x-app-layout>
