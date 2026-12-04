<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CustomerDetail;
use App\Models\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RouteController extends Controller
{
    /**
     * Listado de rutas de la empresa (o todas para Admin).
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $query = Route::with('company:id,name')
            ->withCount(['customers', 'orders']);

        if ($user->role_id !== 1) {
            $query->where('company_id', $user->company_id);
        } elseif ($request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $routes = $query->orderBy('company_id')->orderBy('code')->paginate(20)->withQueryString();
        $companies = $user->role_id === 1 ? Company::orderBy('name')->get(['id', 'name']) : collect();

        return view('routes.index', compact('routes', 'companies'));
    }

    /**
     * Formulario para crear una nueva ruta.
     */
    public function create()
    {
        $user = Auth::user();
        if (!in_array($user->role_id, [1, 3])) {
            abort(403, 'No tienes permiso para crear rutas.');
        }

        $companies = $user->role_id === 1
            ? Company::orderBy('name')->get(['id', 'name'])
            : Company::where('id', $user->company_id)->get(['id', 'name']);

        return view('routes.create', compact('companies'));
    }

    /**
     * Almacena una nueva ruta asociada a una empresa.
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        if (!in_array($user->role_id, [1, 3])) {
            abort(403, 'No tienes permiso para crear rutas.');
        }

        $companyId = $user->role_id === 1
            ? (int) $request->input('company_id')
            : (int) $user->company_id;

        $validated = $this->validateRoute($request, $companyId);

        Route::create([
            'company_id'  => $companyId,
            'code'        => (string) $validated['code'],
            'name'        => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active'   => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        $this->flashNotification('success', 'Ruta Creada', 'La ruta fue registrada correctamente.');
        return redirect()->route('routes.index');
    }

    /**
     * Formulario para editar una ruta existente.
     */
    public function edit(Route $route)
    {
        $user = Auth::user();
        if (!in_array($user->role_id, [1, 3]) || ($user->role_id === 3 && $route->company_id !== $user->company_id)) {
            abort(403, 'No tienes permiso para editar esta ruta.');
        }

        $companies = $user->role_id === 1
            ? Company::orderBy('name')->get(['id', 'name'])
            : Company::where('id', $user->company_id)->get(['id', 'name']);

        return view('routes.edit', compact('route', 'companies'));
    }

    /**
     * Actualiza los datos de una ruta.
     */
    public function update(Request $request, Route $route)
    {
        $user = Auth::user();
        if (!in_array($user->role_id, [1, 3]) || ($user->role_id === 3 && $route->company_id !== $user->company_id)) {
            abort(403, 'No tienes permiso para actualizar esta ruta.');
        }

        $companyId = $user->role_id === 1
            ? (int) $request->input('company_id', $route->company_id)
            : (int) $user->company_id;

        $validated = $this->validateRoute($request, $companyId, $route->id);

        $route->update([
            'company_id'  => $companyId,
            'code'        => (string) $validated['code'],
            'name'        => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active'   => $request->boolean('is_active'),
        ]);

        $this->flashNotification('success', 'Ruta Actualizada', 'Los cambios en la ruta han sido guardados.');
        return redirect()->route('routes.index');
    }

    /**
     * Valida los datos de una ruta asegurando código numérico entero y único por empresa.
     */
    private function validateRoute(Request $request, int $companyId, ?int $ignoreRouteId = null): array
    {
        $rawCode = trim((string) $request->input('code', ''));
        if ($rawCode !== '' && ctype_digit($rawCode)) {
            // Normalizar ceros a la izquierda (ej: "01" -> "1") para evitar colisión numérica en Nodo ERP
            $request->merge(['code' => (string) (int) $rawCode]);
        }

        $uniqueRule = Rule::unique('routes', 'code')
            ->where(fn ($q) => $q->where('company_id', $companyId));

        if ($ignoreRouteId !== null) {
            $uniqueRule->ignore($ignoreRouteId);
        }

        $user = Auth::user();

        return $request->validate([
            'company_id'  => $user->role_id === 1 ? 'required|exists:companies,id' : 'nullable',
            'code'        => ['required', 'integer', 'min:1', 'max:2147483647', $uniqueRule],
            'name'        => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
        ], [
            'code.integer' => 'El código de la ruta debe ser estrictamente un número entero (sin letras ni símbolos) para compatibilidad con Nodo ERP.',
            'code.min'     => 'El código de la ruta debe ser un número mayor o igual a 1.',
            'code.max'     => 'El código de la ruta excede el límite numérico permitido.',
            'code.unique'  => 'Ya existe una ruta con ese código en esta empresa.',
        ]);
    }

    /**
     * Elimina una ruta si no tiene clientes u órdenes asociadas.
     */
    public function destroy(Route $route)
    {
        $user = Auth::user();
        if (!in_array($user->role_id, [1, 3]) || ($user->role_id === 3 && $route->company_id !== $user->company_id)) {
            abort(403, 'No tienes permiso para eliminar esta ruta.');
        }

        if ($route->customers()->exists() || $route->orders()->exists()) {
            $this->flashNotification('error', 'No se puede eliminar', 'La ruta tiene clientes u órdenes asociadas. Desactívala en lugar de eliminarla.');
            return redirect()->route('routes.index');
        }

        $route->delete();
        $this->flashNotification('success', 'Ruta Eliminada', 'La ruta ha sido eliminada.');
        return redirect()->route('routes.index');
    }

    /**
     * Pantalla de selección de ruta activa (post-login o cambio en cualquier momento).
     */
    public function selectForm(Request $request)
    {
        $user = Auth::user();

        $query = Route::active()->with('company:id,name')->withCount('customers');
        if ($user->role_id !== 1) {
            $query->where('company_id', $user->company_id);
        }

        $routes = $query->orderBy('company_id')->orderBy('code')->get();

        return view('routes.select', compact('routes', 'user'));
    }

    /**
     * Guarda la ruta seleccionada para el usuario actual.
     */
    public function selectStore(Request $request)
    {
        $user = Auth::user();
        $routeId = $request->input('route_id');

        if (empty($routeId)) {
            $user->update(['active_route_id' => null]);
            session()->forget('active_route_id');

            $this->flashNotification('success', 'Ruta Limpiada', 'Trabajarás sin ruta fija seleccionada.');
            return redirect()->to($request->input('redirect_to') ?: route('dashboard'));
        }

        $route = Route::active()->findOrFail($routeId);

        if ($user->role_id !== 1 && (int) $route->company_id !== (int) $user->company_id) {
            abort(403, 'No puedes seleccionar una ruta de otra empresa.');
        }

        $user->update(['active_route_id' => $route->id]);
        session(['active_route_id' => $route->id]);

        $this->flashNotification('success', 'Ruta Activa Seleccionada', "Ruta actual: [{$route->code}] {$route->name}");

        $redirectTo = $request->input('redirect_to');
        if ($redirectTo && (
            str_starts_with($redirectTo, url('/'))
            || (str_starts_with($redirectTo, '/') && !str_starts_with($redirectTo, '//'))
        )) {
            return redirect()->to($redirectTo);
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Vista de Mapa y Exportación de Ruta a Google Maps / Waze.
     */
    public function map(Request $request, $routeId = null)
    {
        $user = Auth::user();

        $routesQuery = Route::active()->with('company:id,name');
        if ($user->role_id !== 1) {
            $routesQuery->where('company_id', $user->company_id);
        }
        $routes = $routesQuery->orderBy('code')->get();

        $requestedRouteId = $routeId ?: $request->query('route_id') ?: $user->active_route_id;
        $selectedRoute = $routes->firstWhere('id', (int) $requestedRouteId) ?: $routes->first();

        $customers = collect();
        $geolocatedCustomers = collect();
        $missingGeoCustomers = collect();
        $googleMapsSegments = [];

        if ($selectedRoute) {
            $custQuery = CustomerDetail::where('route_id', $selectedRoute->id);
            if ($user->role_id !== 1) {
                $custQuery->where('company_id', $user->company_id);
            }

            if ($request->boolean('today_only')) {
                $custQuery->visitToday();
            }

            if ($request->boolean('pending_orders')) {
                $custQuery->whereHas('orders', function ($oq) {
                    $oq->whereIn('status', ['CRUDO', 'SEPARADO', 'REVISADO', 'DEPURADO']);
                });
            }

            $customers = $custQuery
                ->orderByRaw('COALESCE(visit_order, 999999) ASC')
                ->orderBy('full_name')
                ->get();

            $geolocatedCustomers = $customers->filter(fn ($c) => $c->hasCoordinates())->values();
            $missingGeoCustomers = $customers->reject(fn ($c) => $c->hasCoordinates())->values();

            // Google Maps soporta hasta 10 paradas por URL (origen actual + hasta 9 waypoints + destino final, o 10 puntos)
            if ($geolocatedCustomers->isNotEmpty()) {
                $googleMapsSegments = $this->buildGoogleMapsSegments($geolocatedCustomers);
            }
        }

        $mapPoints = $geolocatedCustomers->values()->map(function ($c, $i) {
            return [
                'num'     => $i + 1,
                'id'      => $c->id,
                'name'    => $c->full_name,
                'address' => $c->address,
                'lat'     => (float) $c->latitude,
                'lng'     => (float) $c->longitude,
            ];
        })->all();

        return view('routes.map', compact(
            'routes',
            'selectedRoute',
            'customers',
            'geolocatedCustomers',
            'missingGeoCustomers',
            'googleMapsSegments',
            'mapPoints'
        ));
    }

    /**
     * Divide los clientes geolocalizados en tramos de hasta 10 paradas para Google Maps Directions.
     */
    private function buildGoogleMapsSegments($customers): array
    {
        $segments = [];
        $chunks = $customers->chunk(10);
        $offset = 0;

        foreach ($chunks as $chunkIndex => $chunk) {
            $list = $chunk->values();
            $count = $list->count();
            $startNum = $offset + 1;
            $endNum = $offset + $count;

            if ($count === 1) {
                $c = $list->first();
                $url = "https://www.google.com/maps/dir/?api=1&destination={$c->latitude},{$c->longitude}&travelmode=driving";
            } else {
                $destination = $list->last();
                // Para el primer tramo iniciamos desde ubicación actual ("Current Location"),
                // para los siguientes desde la última parada del tramo anterior o ubicación actual.
                $waypoints = $list->slice(0, $count - 1)
                    ->map(fn ($c) => "{$c->latitude},{$c->longitude}")
                    ->implode('|');

                $url = "https://www.google.com/maps/dir/?api=1"
                    . "&destination={$destination->latitude},{$destination->longitude}"
                    . "&waypoints=" . urlencode($waypoints)
                    . "&travelmode=driving";
            }

            $segments[] = [
                'index' => $chunkIndex + 1,
                'from'  => $startNum,
                'to'    => $endNum,
                'count' => $count,
                'url'   => $url,
            ];

            $offset += $count;
        }

        return $segments;
    }

    /**
     * API: Sincronización de rutas desde Nodo ERP.
     * POST /api/routes/store
     *
     * Acepta:
     * - { "company_id": 6, "routes": [ { "code": 1, "name": "Ruta Norte", "description": "...", "is_active": true } ] }
     * - { "routes": [ { "company_id": 6, "code": 1, "name": "Ruta Norte" } ] }
     * - { "data": [...] } / array directo [...] / objeto individual { ... }
     */
    public function syncRoutes(Request $request)
    {
        $items = $this->extractRoutePayloadItems($request);

        if (empty($items)) {
            return response()->json([
                'success' => false,
                'status'  => false,
                'message' => 'No se recibieron rutas para procesar. Envía un array en "routes" o un objeto de ruta válido.',
            ], 400);
        }

        $defaultCompanyId = $request->input('company_id')
            ?: $request->query('company_id')
            ?: ($request->header('X-Company-ID') ?: (Auth::check() ? Auth::user()->company_id : null));

        $normalized = [];
        $validCompanyIds = [];

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                return response()->json([
                    'success' => false,
                    'status'  => false,
                    'message' => "El registro en la posición {$index} no tiene un formato válido.",
                ], 422);
            }

            $companyId = $item['company_id'] ?? $defaultCompanyId;
            if (empty($companyId) || !is_numeric($companyId)) {
                return response()->json([
                    'success' => false,
                    'status'  => false,
                    'message' => "Falta company_id válido en la ruta #{$index}.",
                ], 422);
            }
            $companyId = (int) $companyId;

            if (!isset($validCompanyIds[$companyId])) {
                $validCompanyIds[$companyId] = Company::where('id', $companyId)->exists();
            }
            if (!$validCompanyIds[$companyId]) {
                return response()->json([
                    'success' => false,
                    'status'  => false,
                    'message' => "La empresa con ID {$companyId} no existe (posición #{$index}).",
                ], 422);
            }

            $rawCode = trim((string) ($item['code'] ?? $item['route_code'] ?? ''));
            if ($rawCode === '' || !ctype_digit($rawCode) || (int) $rawCode < 1 || (int) $rawCode > 2147483647) {
                return response()->json([
                    'success' => false,
                    'status'  => false,
                    'message' => "El código de ruta '{$rawCode}' en la posición #{$index} debe ser estrictamente un número entero positivo.",
                ], 422);
            }
            $code = (string) (int) $rawCode;

            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                return response()->json([
                    'success' => false,
                    'status'  => false,
                    'message' => "Falta el nombre de la ruta para el código {$code} (posición #{$index}).",
                ], 422);
            }

            $normalized[] = [
                'company_id'  => $companyId,
                'code'        => $code,
                'name'        => mb_substr($name, 0, 150),
                'description' => array_key_exists('description', $item) ? $item['description'] : null,
                'has_desc'    => array_key_exists('description', $item),
                'is_active'   => array_key_exists('is_active', $item)
                    ? filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN)
                    : (array_key_exists('active', $item) ? filter_var($item['active'], FILTER_VALIDATE_BOOLEAN) : null),
            ];
        }

        $inserted = 0;
        $updated = 0;
        $processedRoutes = [];

        DB::transaction(function () use ($normalized, &$inserted, &$updated, &$processedRoutes) {
            foreach ($normalized as $row) {
                $existing = Route::where('company_id', $row['company_id'])
                    ->where('code', $row['code'])
                    ->first();

                if ($existing) {
                    $updateData = ['name' => $row['name']];
                    if ($row['has_desc']) {
                        $updateData['description'] = $row['description'];
                    }
                    if ($row['is_active'] !== null) {
                        $updateData['is_active'] = $row['is_active'];
                    }

                    $existing->update($updateData);
                    $updated++;
                    $routeModel = $existing->fresh();
                } else {
                    $routeModel = Route::create([
                        'company_id'  => $row['company_id'],
                        'code'        => $row['code'],
                        'name'        => $row['name'],
                        'description' => $row['description'],
                        'is_active'   => $row['is_active'] ?? true,
                    ]);
                    $inserted++;
                }

                $processedRoutes[] = [
                    'id'          => $routeModel->id,
                    'company_id'  => (int) $routeModel->company_id,
                    'code'        => $routeModel->code,
                    'name'        => $routeModel->name,
                    'description' => $routeModel->description,
                    'is_active'   => (bool) $routeModel->is_active,
                ];
            }
        });

        return response()->json([
            'success'  => true,
            'status'   => true,
            'message'  => "Rutas procesadas correctamente. Insertadas: {$inserted}, Actualizadas: {$updated}.",
            'inserted' => $inserted,
            'updated'  => $updated,
            'routes'   => $processedRoutes,
        ], 200);
    }

    /**
     * API: Consulta las rutas configuradas para una empresa.
     * GET /api/routes/{companyId} o GET /api/routes?company_id={id}
     */
    public function getCompanyRoutes(Request $request, $companyId = null)
    {
        $effectiveCompanyId = $companyId ?: $request->query('company_id');

        if (empty($effectiveCompanyId) || !is_numeric($effectiveCompanyId) || (int) $effectiveCompanyId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Debe especificar un company_id válido.',
                'hint'    => 'Uso: GET /api/routes/{company_id}',
            ], 400);
        }

        $companyIdInt = (int) $effectiveCompanyId;
        if (!Company::where('id', $companyIdInt)->exists()) {
            return response()->json([
                'success' => false,
                'message' => "La empresa #{$companyIdInt} no existe.",
            ], 404);
        }

        $query = Route::where('company_id', $companyIdInt);
        if (!$request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }

        $routes = $query->orderByRaw('CAST(code AS UNSIGNED) ASC, code ASC')
            ->get(['id', 'company_id', 'code', 'name', 'description', 'is_active']);

        return response()->json([
            'success'    => true,
            'company_id' => $companyIdInt,
            'routes'     => $routes,
        ], 200);
    }

    /**
     * Extrae la lista de rutas desde distintos formatos de payload JSON/form-data.
     */
    private function extractRoutePayloadItems(Request $request): array
    {
        $raw = $request->json()->all();
        if (empty($raw)) {
            $raw = $request->all();
        }

        if (is_string($request->input('routes'))) {
            $decoded = json_decode($request->input('routes'), true);
            if (is_array($decoded)) {
                $raw = ['routes' => $decoded];
            }
        }

        if (!is_array($raw)) {
            return [];
        }

        if (isset($raw['routes']) && is_array($raw['routes'])) {
            return $raw['routes'];
        }
        if (isset($raw['data']) && is_array($raw['data'])) {
            return $raw['data'];
        }
        if (isset($raw['code']) || isset($raw['route_code']) || isset($raw['name'])) {
            return [$raw];
        }
        if (!empty($raw) && isset($raw[0]) && is_array($raw[0])) {
            return $raw;
        }

        return [];
    }

    private function flashNotification(string $type, string $title, string $message): void
    {
        session()->flash('notification', [
            'type'    => $type,
            'title'   => $title,
            'message' => $message,
        ]);
    }
}
