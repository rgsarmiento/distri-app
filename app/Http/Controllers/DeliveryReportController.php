<?php

namespace App\Http\Controllers;

use App\Models\Route as DeliveryRoute;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryReportController extends Controller
{
    private const METRICS = <<<'SQL'
        COUNT(*) AS orders_count,
        SUM(CASE WHEN d.id IS NULL THEN 1 ELSE 0 END) AS untracked,
        SUM(CASE WHEN d.delivery_status = 'ENTREGADO' THEN 1 ELSE 0 END) AS delivered,
        SUM(CASE WHEN d.delivery_status = 'RECHAZADO' THEN 1 ELSE 0 END) AS rejected,
        SUM(CASE WHEN d.delivery_status = 'NO_ENTREGADO' THEN 1 ELSE 0 END) AS not_delivered,
        SUM(CASE WHEN d.delivery_status = 'ENTREGADO' AND d.payment_status IS NULL THEN 1 ELSE 0 END) AS payment_untracked,
        SUM(o.total) AS invoiced_total,
        SUM(CASE WHEN d.delivery_status = 'ENTREGADO' AND d.payment_status IN ('PAGADO', 'PARCIAL') THEN COALESCE(d.amount_received, 0) ELSE 0 END) AS received,
        SUM(CASE WHEN d.delivery_status = 'ENTREGADO' AND d.payment_status IN ('PARCIAL', 'PENDIENTE') THEN GREATEST(o.total - COALESCE(d.amount_received, 0), 0) ELSE 0 END) AS due
    SQL;

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $base = $this->filteredOrders($request, $filters);

        $summary = (clone $base)->selectRaw(self::METRICS)->first();
        $groups = [
            'routes' => $this->group($base, 'COALESCE(o.route_id, c.route_id)', "COALESCE(MAX(r.name), 'Sin ruta')"),
            'creators' => $this->group($base, 'o.user_id', "COALESCE(MAX(creator.name), 'Usuario anterior')"),
            'handlers' => $this->group($base, 'd.updated_by', "COALESCE(MAX(handler.name), 'Sin registrar')"),
            'customers' => $this->group($base, 'o.customer_id', "COALESCE(MAX(c.full_name), 'Cliente anterior')"),
        ];

        $orders = (clone $base)
            ->select([
                'o.id as order_id', 'o.total', 'o.created_at', 'o.invoiced_at',
                'c.full_name as customer_name', 'creator.name as creator_name',
                'handler.name as handler_name', 'r.name as route_name',
                'd.delivery_status', 'd.payment_status', 'd.amount_received',
                'd.observation', 'd.updated_at as delivery_updated_at',
            ])
            ->orderByDesc('o.invoiced_at')->orderByDesc('o.id')
            ->paginate(25)->withQueryString();

        $user = $request->user();
        $routes = DeliveryRoute::query()
            ->when($user->role_id !== 1, fn ($q) => $q->where('company_id', $user->company_id))
            ->orderBy('code')->get(['id', 'code', 'name']);
        $users = User::query()
            ->when($user->role_id !== 1, fn ($q) => $q->where('company_id', $user->company_id))
            ->orderBy('name')->get(['id', 'name']);

        return view('deliveries.report', compact('filters', 'summary', 'groups', 'orders', 'routes', 'users'));
    }

    public function export(Request $request)
    {
        $filters = $this->filters($request);
        $rows = $this->filteredOrders($request, $filters)
            ->select([
                'o.id as order_id', 'o.created_at', 'o.invoiced_at', 'o.total',
                'r.name as route_name', 'creator.name as creator_name',
                'handler.name as handler_name', 'c.full_name as customer_name',
                'd.delivery_status', 'd.payment_status', 'd.amount_received',
                'd.observation', 'd.updated_at as delivery_updated_at',
            ])->orderBy('o.id');

        return response()->streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Pedido', 'Facturado', 'Ruta', 'Vendedor creador', 'Registrado por', 'Cliente', 'Total', 'Entrega', 'Pago', 'Recibido', 'Saldo registrado', 'Observación', 'Última actualización'], ';');
            foreach ($rows->cursor() as $row) {
                $received = (float) ($row->amount_received ?? 0);
                $due = $row->delivery_status === 'ENTREGADO' && in_array($row->payment_status, ['PARCIAL', 'PENDIENTE'], true)
                    ? max(0, (float) $row->total - $received) : null;
                $cells = [
                    $row->order_id, $row->invoiced_at ?? $row->created_at,
                    $row->route_name ?? 'Sin ruta', $row->creator_name ?? '',
                    $row->handler_name ?? '', $row->customer_name ?? '',
                    $row->total, $row->delivery_status ?? 'SIN_REGISTRO',
                    $row->payment_status ?? 'SIN_REGISTRO', $row->amount_received,
                    $due, $row->observation, $row->delivery_updated_at,
                ];
                // Evita que textos escritos por usuarios se ejecuten como fórmulas en Excel.
                fputcsv($file, array_map(function ($cell, $index) {
                    $value = (string) ($cell ?? '');
                    $textColumns = [2, 3, 4, 5, 7, 8, 11];
                    return in_array($index, $textColumns, true) && preg_match('/^[\s]*[=+@-]/u', $value) ? "'".$value : $value;
                }, $cells, array_keys($cells)), ';');
            }
            fclose($file);
        }, 'entregas-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'route_id' => ['nullable', 'integer', 'min:1'],
            'creator_id' => ['nullable', 'integer', 'min:1'],
            'handler_id' => ['nullable', 'integer', 'min:1'],
            'customer_search' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'result' => ['nullable', Rule::in(['ALL', 'SIN_REGISTRO', 'ENTREGADO', 'RECHAZADO', 'NO_ENTREGADO'])],
            'payment' => ['nullable', Rule::in(['ALL', 'SIN_REGISTRO', 'PAGADO', 'PARCIAL', 'PENDIENTE'])],
            'with_observation' => ['nullable', 'boolean'],
        ]);
    }

    private function filteredOrders(Request $request, array $filters): Builder
    {
        $query = DB::table('orders as o')
            ->leftJoin('customer_details as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('routes as r', function ($join) {
                $join->on('r.id', '=', DB::raw('COALESCE(o.route_id, c.route_id)'));
            })
            ->leftJoin('users as creator', 'creator.id', '=', 'o.user_id')
            ->leftJoin('order_deliveries as d', 'd.order_id', '=', 'o.id')
            ->leftJoin('users as handler', 'handler.id', '=', 'd.updated_by')
            ->whereIn('o.status', ['FACTURADO', 'facturado']);

        if ($request->user()->role_id !== 1) {
            $query->where('o.company_id', $request->user()->company_id);
        }
        if (!empty($filters['route_id'])) {
            $query->whereRaw('COALESCE(o.route_id, c.route_id) = ?', [(int) $filters['route_id']]);
        }
        if (!empty($filters['creator_id'])) $query->where('o.user_id', $filters['creator_id']);
        if (!empty($filters['handler_id'])) $query->where('d.updated_by', $filters['handler_id']);
        if (!empty($filters['customer_id'])) $query->where('o.customer_id', $filters['customer_id']);
        if (!empty($filters['customer_search'])) {
            $search = trim($filters['customer_search']);
            $query->where(function ($q) use ($search) {
                $q->where('c.full_name', 'like', '%'.$search.'%')
                    ->orWhere('c.identification', 'like', '%'.$search.'%');
            });
        }
        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;
        if ($from || $to) {
            $query->where(function ($q) use ($from, $to) {
                $q->where(function ($dated) use ($from, $to) {
                    if ($from) $dated->where('o.invoiced_at', '>=', $from.' 00:00:00');
                    if ($to) $dated->where('o.invoiced_at', '<=', $to.' 23:59:59');
                })->orWhere(function ($legacy) use ($from, $to) {
                    $legacy->whereNull('o.invoiced_at');
                    if ($from) $legacy->where('o.created_at', '>=', $from.' 00:00:00');
                    if ($to) $legacy->where('o.created_at', '<=', $to.' 23:59:59');
                });
            });
        }

        if (($filters['result'] ?? '') === 'SIN_REGISTRO') {
            $query->whereNull('d.id');
        } elseif (!empty($filters['result']) && $filters['result'] !== 'ALL') {
            $query->where('d.delivery_status', $filters['result']);
        }
        if (($filters['payment'] ?? '') === 'SIN_REGISTRO') {
            $query->whereNull('d.payment_status');
        } elseif (!empty($filters['payment']) && $filters['payment'] !== 'ALL') {
            $query->where('d.payment_status', $filters['payment']);
        }
        if (!empty($filters['with_observation'])) {
            $query->whereNotNull('d.observation')->where('d.observation', '!=', '');
        }

        return $query;
    }

    private function group(Builder $base, string $key, string $label)
    {
        return (clone $base)
            ->selectRaw($key.' AS group_id, '.$label.' AS group_name, '.self::METRICS)
            ->groupByRaw($key)
            ->orderByDesc('orders_count')
            ->limit(20)->get();
    }
}
