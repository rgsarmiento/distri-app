<x-app-layout>
    <x-slot name="header">Administración de Rutas</x-slot>

    {{-- Filtros --}}
    <div class="card" style="padding:20px;margin-bottom:20px;">
        <form method="GET" action="{{ route('routes.index') }}"
              style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;">
            <div style="flex:1;min-width:220px;">
                <label class="form-label">Buscar ruta</label>
                <input type="text" name="search" class="form-input"
                       value="{{ request('search') }}"
                       placeholder="Código o nombre de la ruta…">
            </div>

            @if(Auth::user()->role_id === 1 && $companies->isNotEmpty())
            <div style="min-width:200px;">
                <label class="form-label">Empresa</label>
                <select name="company_id" class="form-input">
                    <option value="">Todas las empresas</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}" {{ request('company_id') == $company->id ? 'selected' : '' }}>
                            {{ $company->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            @endif

            <div style="display:flex;gap:8px;">
                <button type="submit" class="btn-primary">Filtrar</button>
                <a href="{{ route('routes.index') }}" class="btn-secondary">Limpiar</a>
            </div>
        </form>
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;padding:20px 24px;border-bottom:1px solid #F3F4F8;flex-wrap:wrap;gap:12px;">
            <div>
                <div style="font-size:15px;font-weight:700;color:#1E1B2E;">Rutas Configuradas</div>
                <div style="font-size:12px;color:#9CA3AF;margin-top:2px;">
                    El campo <strong>Código</strong> se devuelve en <code>route_id</code> de <code>/api/orders/search</code> para empatar con Nodo ERP.
                </div>
            </div>
            <div style="display:flex;gap:10px;">
                <a href="{{ route('routes.select') }}" class="btn-secondary">
                    📍 Seleccionar Mi Ruta
                </a>
                <a href="{{ route('routes.create') }}" class="btn-primary">
                    <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    Nueva Ruta
                </a>
            </div>
        </div>

        <div style="overflow-x:auto;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="text-align:center;width:120px;">Código (Nodo)</th>
                        <th>Nombre de la Ruta</th>
                        @if(Auth::user()->role_id === 1)
                        <th>Empresa</th>
                        @endif
                        <th style="text-align:center;">Clientes</th>
                        <th style="text-align:center;">Órdenes</th>
                        <th style="text-align:center;">Estado</th>
                        <th style="text-align:center;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($routes as $route)
                    <tr>
                        <td style="text-align:center;">
                            <span style="font-family:monospace;font-weight:800;font-size:13px;background:#EDE9FE;color:#5B21B6;padding:4px 10px;border-radius:6px;border:1px solid #DDD6FE;display:inline-block;">
                                {{ $route->code }}
                            </span>
                        </td>
                        <td>
                            <div style="font-weight:700;color:#1E1B2E;">{{ $route->name }}</div>
                            @if($route->description)
                                <div style="font-size:12px;color:#6B7280;margin-top:2px;">{{ $route->description }}</div>
                            @endif
                        </td>
                        @if(Auth::user()->role_id === 1)
                        <td>
                            <span style="font-size:12px;color:#6C3DE0;background:#F5F3FF;padding:2px 8px;border-radius:4px;font-weight:600;">
                                {{ $route->company->name ?? 'N/A' }}
                            </span>
                        </td>
                        @endif
                        <td style="text-align:center;font-weight:700;color:#374151;">{{ $route->customers_count }}</td>
                        <td style="text-align:center;font-weight:700;color:#374151;">{{ $route->orders_count }}</td>
                        <td style="text-align:center;">
                            @if($route->is_active)
                                <span style="background:#D1FAE5;color:#065F46;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:700;">Activa</span>
                            @else
                                <span style="background:#F3F4F6;color:#6B7280;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:700;">Inactiva</span>
                            @endif
                        </td>
                        <td style="text-align:center;">
                            <div style="display:flex;gap:6px;justify-content:center;align-items:center;">
                                <a href="{{ route('routes.map.show', $route->id) }}" class="btn-primary" style="padding:6px 10px;font-size:11px;background:#059669;" title="Ver mapa y exportar a Maps/Waze">
                                    🗺️ Mapa
                                </a>
                                <a href="{{ route('routes.edit', $route->id) }}" class="btn-edit" style="padding:6px 10px;font-size:11px;">Editar</a>
                                <form action="{{ route('routes.destroy', $route->id) }}" method="POST" onsubmit="return confirm('¿Eliminar esta ruta?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-danger" style="padding:6px 10px;font-size:11px;">Eliminar</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" style="text-align:center;padding:48px;color:#9CA3AF;">
                            <div style="font-size:36px;margin-bottom:10px;">🗺️</div>
                            <div style="font-size:14px;font-weight:600;color:#6B7280;">Aún no hay rutas registradas</div>
                            <div style="font-size:12px;margin-top:4px;">Crea la primera ruta con su código de Nodo ERP para asignarla a usuarios y clientes.</div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="padding:16px 24px;border-top:1px solid #F3F4F8;">
            {{ $routes->links() }}
        </div>
    </div>
</x-app-layout>
