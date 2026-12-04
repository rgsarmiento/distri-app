<x-app-layout>
    <x-slot name="header">Seleccionar Ruta de Trabajo</x-slot>

    <div style="max-width:900px;margin:0 auto;">
        <div class="card" style="padding:28px;margin-bottom:20px;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
                <div>
                    <h2 style="font-size:20px;font-weight:800;color:#1E1B2E;margin:0;">📍 Elige tu Ruta de Trabajo</h2>
                    <p style="font-size:13px;color:#6B7280;margin:6px 0 0 0;">
                        Los pedidos que registres quedarán asociados al código de la ruta seleccionada para sincronizarse con Nodo ERP y podrás trazar el mapa de clientes. Puedes cambiarla en cualquier momento desde la barra superior.
                    </p>
                </div>

                @if(!str_contains((string) request('redirect_to'), 'orders/create'))
                <form method="POST" action="{{ route('routes.select.store') }}">
                    @csrf
                    <input type="hidden" name="route_id" value="">
                    <button type="submit" class="btn-secondary" style="font-size:12px;">
                        Continuar sin ruta fija
                    </button>
                </form>
                @endif
            </div>

            @if($routes->isEmpty())
                <div style="text-align:center;padding:48px 20px;background:#F9FAFB;border-radius:12px;border:1px dashed #D1D5DB;">
                    <div style="font-size:40px;margin-bottom:10px;">🗺️</div>
                    <div style="font-size:15px;font-weight:700;color:#374151;">No hay rutas activas disponibles para tu empresa</div>
                    <p style="font-size:13px;color:#6B7280;margin-top:6px;">
                        Un Administrador o Supervisor debe crear las rutas primero en <strong>Administrar Rutas</strong>.
                    </p>
                    <div style="margin-top:16px;display:flex;gap:10px;justify-content:center;">
                        @if(in_array($user->role_id, [1, 3]))
                            <a href="{{ route('routes.create') }}" class="btn-primary">+ Crear Primera Ruta</a>
                        @endif
                        <a href="{{ route('dashboard') }}" class="btn-secondary">Ir al Dashboard</a>
                    </div>
                </div>
            @else
                <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(250px, 1fr));gap:16px;">
                    @foreach($routes as $route)
                        @php $isSelected = (int) $user->active_route_id === (int) $route->id; @endphp
                        <form method="POST" action="{{ route('routes.select.store') }}" style="margin:0;">
                            @csrf
                            <input type="hidden" name="route_id" value="{{ $route->id }}">
                            <input type="hidden" name="redirect_to" value="{{ request('redirect_to') }}">
                            <button type="submit"
                                    style="width:100%;text-align:left;padding:18px;border-radius:14px;cursor:pointer;transition:all .15s;border:2px solid {{ $isSelected ? '#6C3DE0' : '#E5E7EB' }};background:{{ $isSelected ? '#F5F3FF' : '#FFFFFF' }};">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                                    <span style="font-family:monospace;font-weight:800;font-size:13px;background:{{ $isSelected ? '#6C3DE0' : '#EDE9FE' }};color:{{ $isSelected ? '#FFFFFF' : '#5B21B6' }};padding:4px 10px;border-radius:6px;">
                                        {{ $route->code }}
                                    </span>
                                    @if($isSelected)
                                        <span style="font-size:11px;font-weight:800;color:#6C3DE0;">✔️ Activa</span>
                                    @else
                                        <span style="font-size:11px;color:#9CA3AF;">Seleccionar →</span>
                                    @endif
                                </div>

                                <div style="font-size:16px;font-weight:700;color:#1E1B2E;">{{ $route->name }}</div>
                                @if($user->role_id === 1 && $route->company)
                                    <div style="font-size:11px;color:#6C3DE0;font-weight:600;margin-top:2px;">{{ $route->company->name }}</div>
                                @endif
                                @if($route->description)
                                    <div style="font-size:12px;color:#6B7280;margin-top:6px;">{{ $route->description }}</div>
                                @endif
                                <div style="font-size:11px;color:#6B7280;margin-top:10px;font-weight:600;">
                                    👥 {{ $route->customers_count }} clientes asignados
                                </div>
                            </button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
