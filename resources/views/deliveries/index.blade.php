<x-app-layout>
    <x-slot name="header">Entregas</x-slot>

    <style>
        .delivery-page { max-width: 980px; margin: 0 auto; }
        .delivery-intro { margin: 0 0 16px; color: #5f6474; font-size: 14px; line-height: 1.5; }
        .delivery-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        .delivery-filters .wide { grid-column: span 2; }
        .delivery-filters label, .delivery-field-title { display: block; font-size: 12px; font-weight: 700; color: #42445a; margin-bottom: 6px; }
        .delivery-filters input, .delivery-filters select, .delivery-card input[type="number"], .delivery-card textarea { width: 100%; min-height: 44px; border: 1px solid #d9dce7; border-radius: 10px; background: #fff; padding: 10px 12px; color: #24243a; font-size: 15px; }
        .delivery-filters .actions { display: flex; gap: 8px; align-items: end; }
        .delivery-filters .actions button, .delivery-filters .actions a { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; padding: 0 16px; border-radius: 10px; text-decoration: none; white-space: nowrap; }
        .delivery-list { display: grid; gap: 14px; margin-top: 18px; }
        .delivery-card { border: 1px solid #e5e6ed; border-radius: 16px; background: #fff; padding: 18px; box-shadow: 0 4px 16px rgba(28, 24, 60, .04); scroll-margin-top: 18px; }
        .delivery-top { display: flex; justify-content: space-between; gap: 12px; align-items: start; }
        .delivery-id { color: #6c3de0; font-size: 17px; font-weight: 800; text-decoration: none; }
        .delivery-customer { font-size: 16px; font-weight: 700; margin-top: 3px; color: #201d31; }
        .delivery-meta { margin-top: 5px; color: #63687b; font-size: 13px; line-height: 1.5; }
        .delivery-total { font-weight: 800; color: #201d31; white-space: nowrap; }
        .delivery-form { margin-top: 16px; padding-top: 15px; border-top: 1px solid #eeedf3; }
        .delivery-field { margin-bottom: 15px; }
        .delivery-options { display: flex; flex-wrap: wrap; gap: 8px; }
        .delivery-option { position: relative; cursor: pointer; }
        .delivery-option input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .delivery-option span { display: inline-flex; min-height: 44px; align-items: center; justify-content: center; gap: 6px; padding: 8px 13px; border: 1px solid #d9dce7; border-radius: 10px; background: #fafafe; color: #42445a; font-size: 14px; font-weight: 650; }
        .delivery-option input:checked + span { background: #efe9ff; border-color: #7747e5; color: #5c2ccd; box-shadow: inset 0 0 0 1px #7747e5; }
        .delivery-option input:focus-visible + span { outline: 3px solid #a78bfa; outline-offset: 2px; }
        .delivery-option input:disabled + span { opacity: .45; cursor: not-allowed; }
        .delivery-card textarea { min-height: 74px; resize: vertical; }
        .delivery-bottom { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .delivery-saved { font-size: 12px; color: #647084; }
        .delivery-history { margin-top: 14px; color: #52596e; font-size: 12px; }
        .delivery-history summary { cursor: pointer; font-weight: 700; }
        .delivery-history ul { padding-left: 19px; margin: 8px 0 0; }
        .delivery-history li { margin: 5px 0; }
        .delivery-empty { padding: 35px 18px; text-align: center; color: #697083; }
        @media (max-width: 700px) {
            .delivery-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .delivery-filters .wide { grid-column: span 2; }
            .delivery-card { padding: 15px; }
            .delivery-option { flex: 1 1 auto; }
            .delivery-option span { width: 100%; }
        }
        @media (max-width: 420px) {
            .delivery-filters { grid-template-columns: 1fr; }
            .delivery-filters .wide { grid-column: auto; }
            .delivery-filters .actions { grid-column: auto; }
            .delivery-bottom { align-items: stretch; flex-direction: column; }
            .delivery-bottom button { width: 100%; justify-content: center; }
        }
    </style>

    <div class="delivery-page">
        <p class="delivery-intro">Registra aquí el resultado de cada pedido facturado. Los pedidos antiguos sin seguimiento aparecen como «Sin registrar»; puedes encontrarlos por número o ampliar las fechas.</p>

        @if(session('success'))
            <div class="card" role="status" style="padding:12px 16px;margin-bottom:12px;background:#ecfdf5;color:#065f46;">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="card" role="alert" style="padding:12px 16px;margin-bottom:12px;background:#fef2f2;color:#991b1b;">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="card" style="padding:16px;">
            <form method="GET" action="{{ route('deliveries.index') }}" class="delivery-filters">
                <div class="wide">
                    <label for="delivery-order-id">Número de pedido</label>
                    <input id="delivery-order-id" name="order_id" type="number" min="1" inputmode="numeric" placeholder="Buscar pedido #" value="{{ request('order_id') }}">
                </div>
                <div class="wide">
                    <label for="delivery-route">Ruta</label>
                    <select id="delivery-route" name="route_id" @if(auth()->user()->role_id === 2 && auth()->user()->active_route_id) disabled @endif>
                        <option value="">{{ auth()->user()->role_id === 2 && !auth()->user()->active_route_id ? 'Mis pedidos' : 'Todas las rutas' }}</option>
                        @foreach($routes as $route)
                            <option value="{{ $route->id }}" @selected((int) ($filters['route_id'] ?? 0) === (int) $route->id)>[{{ $route->code }}] {{ $route->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="delivery-from">Facturado desde</label>
                    <input id="delivery-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
                </div>
                <div>
                    <label for="delivery-to">Hasta</label>
                    <input id="delivery-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
                </div>
                <div>
                    <label for="delivery-result">Resultado</label>
                    <select id="delivery-result" name="result">
                        <option value="ALL">Todos</option>
                        <option value="SIN_REGISTRO" @selected(($filters['result'] ?? '') === 'SIN_REGISTRO')>Sin registrar</option>
                        <option value="ENTREGADO" @selected(($filters['result'] ?? '') === 'ENTREGADO')>Entregados</option>
                        <option value="RECHAZADO" @selected(($filters['result'] ?? '') === 'RECHAZADO')>Rechazados</option>
                        <option value="NO_ENTREGADO" @selected(($filters['result'] ?? '') === 'NO_ENTREGADO')>No entregados</option>
                    </select>
                </div>
                <div class="actions">
                    <button type="submit" class="btn-primary">Buscar</button>
                    <a href="{{ route('deliveries.index') }}" class="btn-secondary">Limpiar</a>
                </div>
            </form>
        </div>

        <div class="delivery-list">
            @forelse($orders as $order)
                @php $delivery = $order->delivery; @endphp
                <article class="delivery-card" id="pedido-{{ $order->id }}">
                    <div class="delivery-top">
                        <div>
                            @if(auth()->user()->role_id !== 2 || (int) $order->user_id === (int) auth()->id())
                                <a class="delivery-id" href="{{ route('orders.show', $order) }}">Pedido #{{ $order->id }}</a>
                            @else
                                <span class="delivery-id">Pedido #{{ $order->id }}</span>
                            @endif
                            <div class="delivery-customer">{{ $order->customer?->full_name ?? 'Cliente no disponible' }}</div>
                            <div class="delivery-meta">
                                {{ $order->customer?->address ?? 'Sin dirección' }}<br>
                                {{ $order->customer?->phone ?? 'Sin teléfono' }} ·
                                {{ $order->route?->name ?? $routes->firstWhere('id', $order->customer?->route_id)?->name ?? 'Sin ruta' }}<br>
                                Facturado: {{ ($order->invoiced_at ?? $order->created_at)?->format('d/m/Y H:i') }}
                            </div>
                        </div>
                        <div class="delivery-total">${{ number_format($order->total, 0, ',', '.') }}</div>
                    </div>

                    <form method="POST" action="{{ route('deliveries.update', $order) }}" class="delivery-form">
                        @csrf
                        @method('PUT')
                        <div class="delivery-field">
                            <div class="delivery-field-title">Entrega {{ $delivery ? '' : '· Sin registrar' }}</div>
                            <div class="delivery-options">
                                @foreach(['ENTREGADO' => '✓ Entregado', 'RECHAZADO' => '✕ Rechazado', 'NO_ENTREGADO' => '↩ No entregado'] as $value => $label)
                                    <label class="delivery-option">
                                        <input type="radio" name="delivery_status" value="{{ $value }}" required @checked($delivery?->delivery_status === $value)>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="delivery-field">
                            <div class="delivery-field-title">Pago recibido</div>
                            <div class="delivery-options">
                                @foreach(['' => 'Sin registrar', 'PAGADO' => '✓ Completo', 'PARCIAL' => '◐ Parcial', 'PENDIENTE' => '○ Pendiente'] as $value => $label)
                                    <label class="delivery-option">
                                        <input type="radio" name="payment_status" value="{{ $value }}" @checked(($delivery?->payment_status ?? '') === $value)>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="delivery-field delivery-amount" @if($delivery?->payment_status !== 'PARCIAL') hidden @endif>
                            <label class="delivery-field-title" for="amount-{{ $order->id }}">Monto recibido (menor que el total)</label>
                            <input id="amount-{{ $order->id }}" name="amount_received" type="number" min="0.01" max="{{ $order->total }}" step="0.01" inputmode="decimal" value="{{ $delivery?->payment_status === 'PARCIAL' ? $delivery->amount_received : '' }}" @if($delivery?->payment_status !== 'PARCIAL') disabled @endif>
                        </div>

                        <div class="delivery-field">
                            <label class="delivery-field-title" for="observation-{{ $order->id }}">Novedad u observación</label>
                            <textarea id="observation-{{ $order->id }}" name="observation" maxlength="2000" placeholder="Ej.: cliente ausente, rechazo, saldo pendiente…">{{ $delivery?->observation }}</textarea>
                        </div>
                        <div class="delivery-bottom">
                            <span class="delivery-saved">
                                @if($delivery)Último registro: {{ $delivery->updated_at?->format('d/m/Y H:i') }} · {{ $delivery->updatedBy?->name ?? 'Usuario anterior' }}@else Sin seguimiento registrado @endif
                            </span>
                            <button type="submit" class="btn-primary">Guardar pedido #{{ $order->id }}</button>
                        </div>
                    </form>

                    @if($delivery?->events->isNotEmpty())
                        <details class="delivery-history">
                            <summary>Ver historial ({{ $delivery->events->count() }})</summary>
                            <ul>
                                @foreach($delivery->events as $event)
                                    <li>{{ $event->created_at?->format('d/m/Y H:i') }} · {{ $event->user?->name ?? 'Usuario anterior' }} · {{ str_replace('_', ' ', $event->delivery_status) }}@if($event->payment_status) · Pago {{ strtolower($event->payment_status) }}@endif @if($event->amount_received !== null)(${{ number_format($event->amount_received, 0, ',', '.') }})@endif @if($event->observation) · {{ $event->observation }}@endif</li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </article>
            @empty
                <div class="card delivery-empty">No hay pedidos facturados con estos filtros. Prueba otra fecha, ruta o número de pedido.</div>
            @endforelse
        </div>

        @if($orders->hasPages())
            <div style="margin-top:20px;">{{ $orders->links() }}</div>
        @endif
    </div>

    <script>
        document.querySelectorAll('.delivery-form').forEach(function (form) {
            const amountBox = form.querySelector('.delivery-amount');
            const amountInput = amountBox.querySelector('input');
            function syncAmount() {
                const partial = form.querySelector('input[name="payment_status"]:checked')?.value === 'PARCIAL';
                amountBox.hidden = !partial;
                amountInput.disabled = !partial;
                amountInput.required = partial;
                if (!partial) amountInput.value = '';
            }
            form.querySelectorAll('input[name="payment_status"]').forEach(input => input.addEventListener('change', syncAmount));
        });
    </script>
</x-app-layout>
