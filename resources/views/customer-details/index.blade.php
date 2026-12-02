<x-app-layout>
    <x-slot name="header">Clientes</x-slot>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;padding:20px 24px;border-bottom:1px solid #F3F4F8;flex-wrap:wrap;gap:12px;">
            <div>
                <div style="font-size:15px;font-weight:700;color:#1E1B2E;">Directorio de Clientes</div>
                <div style="font-size:12px;color:#9CA3AF;margin-top:2px;">
                    Gestiona la información de contacto, ruta comercial y ubicación GPS de tus clientes
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <form method="GET" action="{{ route('customer-details.index') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <input type="text" name="search" class="form-input" value="{{ request('search') }}" placeholder="Buscar cliente o NIT..." style="width:190px;padding:7px 12px;font-size:12px;">
                    <select name="route_id" class="form-input" style="width:180px;padding:7px 10px;font-size:12px;" onchange="this.form.submit()">
                        <option value="">Todas las rutas</option>
                        @foreach($routes as $route)
                            <option value="{{ $route->id }}" {{ request('route_id') == $route->id ? 'selected' : '' }}>
                                [{{ $route->code }}] {{ $route->name }}
                            </option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn-secondary" style="padding:7px 12px;font-size:12px;">Buscar</button>
                </form>
                <a href="{{ route('customer-details.create') }}" class="btn-primary">
                    <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    Nuevo Cliente
                </a>
            </div>
        </div>

        <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nombre / Razón Social</th>
                        <th>Identificación</th>
                        <th>Teléfono</th>
                        <th>Ruta / GPS</th>
                        @if(Auth::user()->role_id === 1)
                        <th>Empresa</th>
                        @endif
                        <th style="text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($customerDetails as $customer)
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <div style="width:32px;height:32px;border-radius:8px;background:#F8F7FF;color:#6C3DE0;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;">
                                    {{ strtoupper(substr($customer->full_name, 0, 1)) }}
                                </div>
                                <div>
                                    <div style="font-weight:600;color:#1E1B2E;">{{ $customer->full_name }}</div>
                                    <div style="font-size:11px;color:#9CA3AF;">{{ $customer->municipality ?: $customer->address }}</div>
                                </div>
                            </div>
                        </td>
                        <td style="color:#6B7280;font-family:monospace;">{{ $customer->identification }}</td>
                        <td>{{ $customer->phone }}</td>
                        <td>
                            <div style="display:flex;flex-direction:column;gap:3px;">
                                @if($customer->route)
                                    <span style="font-size:11px;background:#EDE9FE;color:#5B21B6;padding:2px 8px;border-radius:4px;font-weight:700;width:fit-content;">
                                        [{{ $customer->route->code }}] {{ $customer->route->name }}
                                    </span>
                                @elseif($customer->route_id)
                                    <span style="font-size:11px;background:#F3F4F6;color:#4B5563;padding:2px 8px;border-radius:4px;font-weight:600;width:fit-content;">
                                        Ruta #{{ $customer->route_id }}
                                    </span>
                                @else
                                    <span style="font-size:11px;color:#9CA3AF;">Sin ruta</span>
                                @endif

                                @if($customer->hasCoordinates())
                                    <span style="font-size:10px;color:#059669;font-weight:700;">📍 GPS listo</span>
                                @else
                                    <span style="font-size:10px;color:#D97706;">⚠️ Sin GPS</span>
                                @endif
                            </div>
                        </td>
                        @if(Auth::user()->role_id === 1)
                        <td>
                            <span style="font-size:12px;color:#6C3DE0;background:#EDE9FF;padding:2px 8px;border-radius:4px;font-weight:600;">
                                {{ $customer->company->name ?? 'N/A' }}
                            </span>
                        </td>
                        @endif
                        <td style="text-align:center;">
                            <div style="display:flex;gap:6px;justify-content:center;">
                                <a href="{{ route('customer-details.show', $customer->id) }}" class="btn-secondary" style="padding:6px 10px;font-size:12px;">Ver</a>
                                <a href="{{ route('customer-details.edit', $customer->id) }}" class="btn-edit" style="padding:6px 10px;font-size:12px;">Editar</a>
                                <form action="{{ route('customer-details.destroy', $customer->id) }}" method="POST" onsubmit="return confirm('¿Eliminar cliente?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-danger" style="padding:6px 10px;font-size:12px;">Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" style="text-align:center;padding:48px;color:#9CA3AF;">No se encontraron clientes.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="padding:16px 24px;border-top:1px solid #F3F4F8;">
            {{ $customerDetails->links() }}
        </div>
    </div>
</x-app-layout>
