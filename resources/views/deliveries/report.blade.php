<x-app-layout>
    <x-slot name="header">Reportes de Entregas</x-slot>

    <style>
        .dr-page { max-width: 1280px; margin: 0 auto; }
        .dr-toolbar { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px; margin-bottom:16px; }
        .dr-muted { color:#647084; font-size:13px; line-height:1.5; }
        .dr-filters { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; padding:18px; }
        .dr-filters label { display:block; font-size:12px; font-weight:700; color:#4B5563; margin-bottom:5px; }
        .dr-filters input, .dr-filters select { width:100%; min-height:44px; border:1px solid #d9dce7; border-radius:9px; background:#fff; padding:8px 10px; font-size:14px; }
        .dr-actions { display:flex; flex-wrap:wrap; align-items:end; gap:8px; }
        .dr-actions a, .dr-actions button { min-height:44px; display:inline-flex; align-items:center; justify-content:center; padding:0 15px; text-decoration:none; border-radius:9px; }
        .dr-kpis { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; margin:16px 0; }
        .dr-kpi { padding:17px; border:1px solid #e9e8f0; border-radius:13px; background:#fff; }
        .dr-kpi-label { color:#647084; font-size:12px; font-weight:700; }
        .dr-kpi-value { color:#211b35; font-size:24px; font-weight:800; margin-top:5px; }
        .dr-kpi-sub { color:#818798; font-size:11px; margin-top:4px; }
        .dr-progress { display:flex; width:100%; height:11px; overflow:hidden; border-radius:99px; background:#e8eaf0; margin:18px 0 8px; }
        .dr-progress span { height:100%; display:block; }
        .dr-legend { display:flex; flex-wrap:wrap; gap:12px; color:#526073; font-size:12px; margin-bottom:20px; }
        .dr-legend b { display:inline-block; width:10px; height:10px; border-radius:3px; margin-right:4px; }
        .dr-groups { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; margin:16px 0; }
        .dr-section { overflow:hidden; }
        .dr-section h2 { font-size:15px; font-weight:800; padding:17px 18px; margin:0; border-bottom:1px solid #eef0f4; }
        .dr-table-wrap { overflow-x:auto; }
        .dr-table { width:100%; border-collapse:collapse; font-size:12px; }
        .dr-table th { background:#f8f8fc; color:#5d6172; text-align:left; font-size:11px; padding:10px; white-space:nowrap; }
        .dr-table td { padding:10px; border-top:1px solid #eef0f4; color:#343847; vertical-align:top; }
        .dr-table td.num, .dr-table th.num { text-align:right; white-space:nowrap; }
        .dr-table a { color:#6c3de0; font-weight:700; text-decoration:none; }
        .dr-table a:hover { text-decoration:underline; }
        .dr-mini-track { background:#ececf5; height:5px; border-radius:20px; margin-top:5px; min-width:65px; }
        .dr-mini-track span { display:block; height:100%; border-radius:20px; background:#10b981; }
        .dr-detail { margin-top:18px; }
        .dr-detail-head { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; padding:16px 18px; }
        .dr-detail-head h2 { margin:0; font-size:16px; }
        .dr-badge { display:inline-block; white-space:nowrap; padding:3px 7px; border-radius:6px; background:#f1f0f8; font-size:11px; font-weight:700; }
        @media(max-width:900px) { .dr-filters { grid-template-columns:repeat(2,minmax(0,1fr)); } .dr-kpis { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media(max-width:650px) { .dr-groups { grid-template-columns:1fr; } }
        @media(max-width:420px) { .dr-filters { grid-template-columns:1fr; } .dr-kpi-value { font-size:20px; } }
    </style>

    @php
        $total = (int) ($summary->orders_count ?? 0);
        $untracked = (int) ($summary->untracked ?? 0);
        $tracked = $total - $untracked;
        $delivered = (int) ($summary->delivered ?? 0);
        $rejected = (int) ($summary->rejected ?? 0);
        $notDelivered = (int) ($summary->not_delivered ?? 0);
        $deliveryRate = $tracked ? round($delivered * 100 / $tracked, 1) : 0;
        $formatMoney = fn ($value) => '$'.number_format((float) $value, 2, ',', '.');
    @endphp

    <div class="dr-page">
        <div class="dr-toolbar">
            <div class="dr-muted">Los pedidos facturados antiguos sin seguimiento cuentan como «Sin registrar», no como entregados. Las cifras reflejan el resultado actual; si una orden antigua no tiene fecha de facturación, se usa su fecha de creación para el filtro.</div>
            <a href="{{ route('deliveries.index') }}" class="btn-secondary">← Volver a Entregas</a>
        </div>

        @if($errors->any())
            <div class="card" role="alert" style="padding:12px 16px;margin-bottom:12px;background:#fef2f2;color:#991b1b;">{{ $errors->first() }}</div>
        @endif

        <form class="card dr-filters" method="GET" action="{{ route('deliveries.report') }}">
            @if(!empty($filters['customer_id']))
                <input type="hidden" name="customer_id" value="{{ $filters['customer_id'] }}">
                <div style="grid-column:1/-1;font-size:13px;color:#5c2ccd;font-weight:700;">Filtrando cliente #{{ $filters['customer_id'] }} · <a href="{{ route('deliveries.report', request()->except('customer_id', 'page')) }}">Quitar filtro de cliente</a></div>
            @endif
            <div>
                <label for="dr-from">Facturado desde</label>
                <input id="dr-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div>
                <label for="dr-to">Hasta</label>
                <input id="dr-to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div>
                <label for="dr-route">Ruta</label>
                <select id="dr-route" name="route_id">
                    <option value="">Todas las rutas</option>
                    @foreach($routes as $route)
                        <option value="{{ $route->id }}" @selected((int) ($filters['route_id'] ?? 0) === (int) $route->id)>[{{ $route->code }}] {{ $route->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="dr-customer">Cliente (nombre o identificación)</label>
                <input id="dr-customer" type="search" name="customer_search" value="{{ $filters['customer_search'] ?? '' }}" placeholder="Buscar cliente">
            </div>
            <div>
                <label for="dr-creator">Vendedor que creó el pedido</label>
                <select id="dr-creator" name="creator_id">
                    <option value="">Todos</option>
                    @foreach($users as $account)
                        <option value="{{ $account->id }}" @selected((int) ($filters['creator_id'] ?? 0) === (int) $account->id)>{{ $account->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="dr-handler">Registrado por</label>
                <select id="dr-handler" name="handler_id">
                    <option value="">Todos</option>
                    @foreach($users as $account)
                        <option value="{{ $account->id }}" @selected((int) ($filters['handler_id'] ?? 0) === (int) $account->id)>{{ $account->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="dr-result">Resultado de entrega</label>
                <select id="dr-result" name="result">
                    @foreach(['ALL' => 'Todos', 'SIN_REGISTRO' => 'Sin registrar', 'ENTREGADO' => 'Entregado', 'RECHAZADO' => 'Rechazado', 'NO_ENTREGADO' => 'No entregado'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['result'] ?? 'ALL') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="dr-payment">Estado del pago</label>
                <select id="dr-payment" name="payment">
                    @foreach(['ALL' => 'Todos', 'SIN_REGISTRO' => 'Sin registrar', 'PAGADO' => 'Completo', 'PARCIAL' => 'Parcial', 'PENDIENTE' => 'Pendiente'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['payment'] ?? 'ALL') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="dr-actions">
                <button class="btn-primary" type="submit">Aplicar filtros</button>
                <a href="{{ route('deliveries.report') }}" class="btn-secondary">Limpiar</a>
            </div>
            <label style="display:flex;align-items:center;gap:9px;align-self:end;min-height:44px;cursor:pointer;">
                <input type="checkbox" name="with_observation" value="1" @checked(!empty($filters['with_observation'])) style="width:20px;min-height:20px;">
                Solo pedidos con novedad escrita
            </label>
        </form>

        <div class="dr-kpis">
            <div class="dr-kpi"><div class="dr-kpi-label">Pedidos facturados</div><div class="dr-kpi-value">{{ number_format($total, 0, ',', '.') }}</div><div class="dr-kpi-sub">Con los filtros aplicados</div></div>
            <div class="dr-kpi"><div class="dr-kpi-label">Sin seguimiento</div><div class="dr-kpi-value">{{ number_format($untracked, 0, ',', '.') }}</div><div class="dr-kpi-sub">No se presume su entrega</div></div>
            <div class="dr-kpi"><div class="dr-kpi-label">Entregados</div><div class="dr-kpi-value" style="color:#047857;">{{ number_format($delivered, 0, ',', '.') }}</div><div class="dr-kpi-sub">{{ $deliveryRate }}% de {{ $tracked }} pedidos registrados</div></div>
            <div class="dr-kpi"><div class="dr-kpi-label">Rechazados / no entregados</div><div class="dr-kpi-value" style="color:#b45309;">{{ $rejected }} / {{ $notDelivered }}</div><div class="dr-kpi-sub">Resultado actual</div></div>
            <div class="dr-kpi"><div class="dr-kpi-label">Total facturado</div><div class="dr-kpi-value" style="font-size:20px;">{{ $formatMoney($summary->invoiced_total ?? 0) }}</div><div class="dr-kpi-sub">No equivale a recaudo</div></div>
            <div class="dr-kpi"><div class="dr-kpi-label">Recibido en entregas</div><div class="dr-kpi-value" style="font-size:20px;color:#047857;">{{ $formatMoney($summary->received ?? 0) }}</div><div class="dr-kpi-sub">Pagos completos o parciales registrados</div></div>
            <div class="dr-kpi"><div class="dr-kpi-label">Saldo pendiente registrado</div><div class="dr-kpi-value" style="font-size:20px;color:#b45309;">{{ $formatMoney($summary->due ?? 0) }}</div><div class="dr-kpi-sub">En entregas con pago parcial o pendiente</div></div>
            <div class="dr-kpi"><div class="dr-kpi-label">Entrega sin dato de pago</div><div class="dr-kpi-value">{{ number_format((int) ($summary->payment_untracked ?? 0), 0, ',', '.') }}</div><div class="dr-kpi-sub">No se incluye en el saldo pendiente</div></div>
        </div>

        @if($total)
            <div class="dr-progress" role="img" aria-label="Entregados {{ $delivered }}, rechazados {{ $rejected }}, no entregados {{ $notDelivered }}, sin registrar {{ $untracked }}">
                <span style="width:{{ $delivered * 100 / $total }}%;background:#10b981;"></span>
                <span style="width:{{ $rejected * 100 / $total }}%;background:#ef4444;"></span>
                <span style="width:{{ $notDelivered * 100 / $total }}%;background:#f59e0b;"></span>
            </div>
            <div class="dr-legend"><span><b style="background:#10b981;"></b>Entregados</span><span><b style="background:#ef4444;"></b>Rechazados</span><span><b style="background:#f59e0b;"></b>No entregados</span><span><b style="background:#e8eaf0;"></b>Sin registrar</span></div>
        @endif

        <div class="dr-groups">
            @foreach(['routes' => ['Por ruta', 'route_id'], 'creators' => ['Por vendedor creador', 'creator_id'], 'handlers' => ['Por quien registró la entrega', 'handler_id'], 'customers' => ['Por cliente', 'customer_id']] as $kind => [$title, $filterName])
                <section class="card dr-section">
                    <h2>{{ $title }} <span class="dr-muted">· hasta 20 resultados · % sobre pedidos registrados</span></h2>
                    <div class="dr-table-wrap">
                        <table class="dr-table">
                            <thead><tr><th>{{ $kind === 'customers' ? 'Cliente' : ($kind === 'routes' ? 'Ruta' : 'Usuario') }}</th><th class="num">Pedidos</th><th class="num">Sin registro</th><th class="num">Entregados</th><th class="num">Éxito</th></tr></thead>
                            <tbody>
                                @forelse($groups[$kind] as $row)
                                    @php $registered = (int) $row->orders_count - (int) $row->untracked; $rate = $registered ? round((int) $row->delivered * 100 / $registered) : 0; @endphp
                                    <tr>
                                        <td>
                                            @if($row->group_id)
                                                <a href="{{ route('deliveries.report', array_merge(request()->except('page'), [$filterName => $row->group_id])) }}">{{ $row->group_name }}</a>
                                            @else
                                                {{ $row->group_name }}
                                            @endif
                                            <div class="dr-muted" style="font-size:10px;margin-top:3px;">Facturado {{ $formatMoney($row->invoiced_total) }} · Recibido {{ $formatMoney($row->received) }} · Saldo {{ $formatMoney($row->due) }}</div>
                                        </td>
                                        <td class="num">{{ $row->orders_count }}</td>
                                        <td class="num">{{ $row->untracked }}</td>
                                        <td class="num">{{ $row->delivered }}</td>
                                        <td class="num">{{ $rate }}%<div class="dr-mini-track"><span style="width:{{ $rate }}%"></span></div></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5">Sin datos para estos filtros.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>

        <section class="card dr-detail">
            <div class="dr-detail-head">
                <div><h2>Detalle de pedidos</h2><div class="dr-muted">{{ $orders->total() }} pedido(s) · el CSV incluye todos los resultados filtrados</div></div>
                <a href="{{ route('deliveries.report.export', request()->query()) }}" class="btn-primary">Descargar CSV</a>
            </div>
            <div class="dr-table-wrap">
                <table class="dr-table">
                    <thead><tr><th>Pedido</th><th>Facturado</th><th>Ruta</th><th>Vendedor creador</th><th>Registrado por</th><th>Cliente</th><th class="num">Total</th><th>Entrega</th><th>Pago</th><th class="num">Recibido</th><th>Novedad</th></tr></thead>
                    <tbody>
                        @forelse($orders as $order)
                            <tr>
                                <td><a href="{{ route('orders.show', $order->order_id) }}">#{{ $order->order_id }}</a></td>
                                <td>{{ \Illuminate\Support\Carbon::parse($order->invoiced_at ?? $order->created_at)->format('d/m/Y') }}</td>
                                <td>{{ $order->route_name ?? 'Sin ruta' }}</td>
                                <td>{{ $order->creator_name ?? 'Usuario anterior' }}</td>
                                <td>{{ $order->handler_name ?? 'Sin registrar' }}</td>
                                <td>{{ $order->customer_name ?? 'Cliente anterior' }}</td>
                                <td class="num">{{ $formatMoney($order->total) }}</td>
                                <td><span class="dr-badge">{{ str_replace('_', ' ', $order->delivery_status ?? 'SIN_REGISTRO') }}</span></td>
                                <td>{{ $order->payment_status ?? 'Sin registrar' }}</td>
                                <td class="num">{{ $order->amount_received !== null ? $formatMoney($order->amount_received) : '—' }}</td>
                                <td>{{ \Illuminate\Support\Str::limit($order->observation ?? '—', 70) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="11">No hay pedidos con estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if($orders->hasPages())<div style="margin-top:18px;">{{ $orders->links() }}</div>@endif
    </div>
</x-app-layout>
