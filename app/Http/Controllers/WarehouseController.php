<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Services\OrderSubstitutionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class WarehouseController extends Controller
{
    /**
     * Bandeja de pedidos en bodega filtrable por estado
     */
    public function index(Request $request)
    {
        $dates = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $dateFrom = $dates['date_from'] ?? null;
        $dateTo = $dates['date_to'] ?? null;
        if ($dateFrom && $dateTo && $dateFrom > $dateTo) {
            throw ValidationException::withMessages([
                'date_to' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            ]);
        }

        $user = Auth::user();

        $query = Order::with([
            'customer:id,full_name,identification,address,phone,route_id',
            'route:id,code,name',
            'user:id,name',
            'products:id,name,code,stock'
        ]);

        // Multi-tenant por empresa
        if ($user->role_id !== 1 && $user->company_id) {
            $query->where('company_id', $user->company_id);
        }

        $search = trim((string) $request->query('search', ''));
        $statusFilter = strtoupper(trim((string) $request->query('status', '')));

        // La bandeja inicial muestra pedidos pendientes; una búsqueda sin estado
        // explícito debe poder encontrar también pedidos ya depurados o facturados.
        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        } elseif ($search === '') {
            $query->whereIn('status', [Order::STATUS_CRUDO, Order::STATUS_SEPARADO, Order::STATUS_REVISADO]);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('customer', function ($cq) use ($search) {
                    $cq->where('full_name', 'like', "%{$search}%")
                       ->orWhere('identification', 'like', "%{$search}%");
                });

                if (preg_match('/^#?\s*(\d+)$/', $search, $matches)) {
                    $q->orWhere('id', (int) $matches[1]);
                }
            });
        }

        if ($dateFrom) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $orders = $query->orderBy('created_at', 'asc')->paginate(15)->withQueryString();

        return view('warehouse.index', compact('orders', 'statusFilter'));
    }

    /**
     * Pantalla de revisión física y auditoría de un pedido
     */
    public function review($id)
    {
        $user = Auth::user();

        $order = Order::with([
            'customer',
            'route',
            'user',
            'separator',
            'reviewer',
            'debugger',
            'products',
            'audits.originalProduct',
            'audits.newProduct',
            'audits.user'
        ])->findOrFail($id);

        if ($user->role_id !== 1 && $order->company_id && $order->company_id != $user->company_id) {
            abort(403, 'No tienes permiso para auditar órdenes de otra empresa.');
        }

        // Catálogo de productos disponibles y habilitados de la empresa para sustitución
        $availableProducts = Product::active()
            ->when($order->company_id, fn($q) => $q->where('company_id', $order->company_id))
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'base_price', 'base_price_1', 'tax_rate', 'stock']);

        return view('warehouse.review', compact('order', 'availableProducts'));
    }

    /**
     * Actualiza el estado del pedido en el flujo de bodega (SEPARADO, REVISADO, DEPURADO)
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:SEPARADO,REVISADO,DEPURADO,FACTURADO,ANULADO'
        ]);

        $order = Order::findOrFail($id);

        if ($order->isInvoiced()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => "La orden #{$order->id} ya fue facturada y no puede ser modificada."
                ], 403);
            }

            session()->flash('notification', [
                'type'    => 'error',
                'title'   => 'Orden Facturada',
                'message' => "No se puede modificar una orden que ya fue facturada."
            ]);

            return redirect()->back();
        }

        $newStatus = strtoupper($request->status);
        $userId = Auth::id();

        $updateData = [
            'status'     => $newStatus,
            'updated_at' => now(),
        ];

        if ($newStatus === Order::STATUS_SEPARADO) {
            $updateData['separator_id'] = $userId ?: $order->separator_id;
        } elseif ($newStatus === Order::STATUS_REVISADO) {
            $updateData['reviewer_id'] = $userId ?: $order->reviewer_id;
        } elseif ($newStatus === Order::STATUS_DEPURADO) {
            $updateData['debugger_id'] = $userId ?: $order->debugger_id;
        } elseif ($newStatus === Order::STATUS_FACTURADO) {
            $updateData['invoiced_at'] = now();
        }

        $order->update($updateData);

        $messages = [
            'SEPARADO'  => 'El pedido ha sido marcado como SEPARADO (en alistamiento).',
            'REVISADO'  => 'El pedido ha sido marcado como REVISADO (inventario validado).',
            'DEPURADO'  => 'El pedido ha sido DEPURADO y está listo para descarga en Nodo ERP.',
            'FACTURADO' => 'El pedido ha sido marcado como FACTURADO.',
            'ANULADO'   => 'El pedido ha sido ANULADO.',
        ];

        session()->flash('notification', [
            'type'    => 'success',
            'title'   => 'Estado Actualizado',
            'message' => $messages[$newStatus] ?? 'Estado actualizado correctamente.'
        ]);

        return redirect()->back();
    }
}
