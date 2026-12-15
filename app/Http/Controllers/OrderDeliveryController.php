<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderDelivery;
use App\Models\Route as DeliveryRoute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderDeliveryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'route_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'result' => ['nullable', Rule::in(['ALL', 'SIN_REGISTRO', 'ENTREGADO', 'RECHAZADO', 'NO_ENTREGADO'])],
        ]);

        $user = $request->user();
        $routeId = $user->role_id === 2 && $user->active_route_id
            ? (int) $user->active_route_id
            : (int) ($filters['route_id'] ?? 0);

        $routes = DeliveryRoute::query()
            ->when($user->role_id !== 1 || $user->company_id, fn ($q) => $q->where('company_id', $user->company_id))
            ->orderBy('code')->get(['id', 'code', 'name']);

        $query = Order::query()->with([
            'customer:id,full_name,address,phone,route_id',
            'route:id,code,name',
            'delivery.updatedBy:id,name',
            'delivery.events.user:id,name',
        ])->whereIn('status', [Order::STATUS_FACTURADO, 'facturado']);

        if ($user->role_id !== 1) {
            $query->where('company_id', $user->company_id);
        }
        if ($user->role_id === 2 && !$user->active_route_id) {
            $query->where('user_id', $user->id);
        }
        if ($routeId) {
            $query->where(function ($q) use ($routeId) {
                $q->where('route_id', $routeId)
                    ->orWhere(function ($fallback) use ($routeId) {
                        $fallback->whereNull('route_id')
                            ->whereHas('customer', fn ($customer) => $customer->where('route_id', $routeId));
                    });
            });
        }

        if (!empty($filters['order_id'])) {
            $query->whereKey($filters['order_id']);
        } else {
            // Vista reciente por defecto; los históricos siguen disponibles con fechas o número.
            $from = $filters['date_from'] ?? now()->subDays(7)->toDateString();
            $to = $filters['date_to'] ?? now()->toDateString();
            $query->where(function ($q) use ($from, $to) {
                $q->whereBetween('invoiced_at', [$from.' 00:00:00', $to.' 23:59:59'])
                    ->orWhere(function ($legacy) use ($from, $to) {
                        $legacy->whereNull('invoiced_at')
                            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']);
                    });
            });
            $filters['date_from'] = $from;
            $filters['date_to'] = $to;
        }

        if (($filters['result'] ?? '') === 'SIN_REGISTRO') {
            $query->doesntHave('delivery');
        } elseif (!empty($filters['result']) && $filters['result'] !== 'ALL') {
            $query->whereHas('delivery', fn ($q) => $q->where('delivery_status', $filters['result']));
        }

        $orders = $query->orderByDesc('invoiced_at')->orderByDesc('id')->paginate(15)->withQueryString();
        $filters['route_id'] = $routeId ?: null;

        return view('deliveries.index', compact('orders', 'routes', 'filters'));
    }

    public function update(Request $request, Order $order)
    {
        $user = $request->user();
        if (!$order->isInvoiced()) {
            abort(422, 'Solo se puede registrar la entrega de pedidos facturados.');
        }
        if ($user->role_id !== 1 && (int) $order->company_id !== (int) $user->company_id) {
            abort(403);
        }
        if ($user->role_id === 2) {
            if ($user->active_route_id) {
                $orderRouteId = $order->route_id ?: $order->customer?->route_id;
                if ((int) $orderRouteId !== (int) $user->active_route_id) {
                    abort(403);
                }
            } elseif ((int) $order->user_id !== (int) $user->id) {
                abort(403);
            }
        }

        $data = $request->validate([
            'delivery_status' => ['required', Rule::in([OrderDelivery::DELIVERED, OrderDelivery::REJECTED, OrderDelivery::NOT_DELIVERED])],
            'payment_status' => ['nullable', Rule::in(['PAGADO', 'PARCIAL', 'PENDIENTE'])],
            'amount_received' => ['nullable', 'numeric', 'min:0'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ]);

        $paymentStatus = $data['payment_status'] ?? null;
        $amount = $data['amount_received'] ?? null;
        if ($paymentStatus === 'PARCIAL') {
            if ($amount === null || (int) round($amount * 100) <= 0 || (int) round($amount * 100) >= (int) round($order->total * 100)) {
                throw ValidationException::withMessages(['amount_received' => 'Ingresa un valor mayor a cero y menor al total del pedido.']);
            }
        } elseif ($amount !== null && $paymentStatus !== 'PARCIAL') {
            throw ValidationException::withMessages(['amount_received' => 'El valor recibido solo se escribe cuando el pago es parcial.']);
        }

        $data['payment_status'] = $paymentStatus;
        $data['amount_received'] = $paymentStatus === 'PARCIAL' ? $amount : ($paymentStatus === 'PAGADO' ? $order->total : ($paymentStatus === 'PENDIENTE' ? 0 : null));
        $data['observation'] = trim($data['observation'] ?? '') ?: null;

        DB::transaction(function () use ($order, $user, $data) {
            // El bloqueo del pedido serializa dos registros simultáneos para la misma orden.
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $delivery = OrderDelivery::firstOrNew(['order_id' => $order->id]);
            $delivery->fill($data + ['company_id' => $order->company_id, 'updated_by' => $user->id]);
            if (!$delivery->isDirty()) {
                return;
            }
            $delivery->save();
            $delivery->events()->create([
                'delivery_status' => $data['delivery_status'],
                'payment_status' => $data['payment_status'],
                'amount_received' => $data['amount_received'],
                'observation' => $data['observation'],
                'user_id' => $user->id,
            ]);
        });

        return back()->with('success', "Entrega del pedido #{$order->id} guardada.")->withFragment('pedido-'.$order->id);
    }
}
