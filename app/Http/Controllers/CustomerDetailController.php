<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CustomerDetail;
use App\Models\Route;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerDetailController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        $query = CustomerDetail::with(['company', 'route']);

        if ($user->role_id !== 1) {
            $query->where('company_id', $user->company_id);
        }

        if ($request->filled('route_id')) {
            $query->where('route_id', $request->route_id);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('identification', 'like', "%{$search}%");
            });
        }

        $customerDetails = $query->orderBy('full_name')->paginate(15)->withQueryString();

        $routes = Route::active()
            ->when($user->role_id !== 1, fn ($q) => $q->where('company_id', $user->company_id))
            ->orderBy('code')
            ->get();

        return view('customer-details.index', compact('customerDetails', 'routes'));
    }

    public function create()
    {
        $user = auth()->user();
        $companies = $user->role_id === 1 ? Company::all() : Company::where('id', $user->company_id)->get();
        $routes = Route::active()
            ->when($user->role_id !== 1, fn ($q) => $q->where('company_id', $user->company_id))
            ->orderBy('company_id')->orderBy('code')
            ->get();

        return view('customer-details.create', compact('companies', 'routes'));
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $targetCompanyId = $user->role_id === 1 ? $request->input('company_id') : $user->company_id;

        $validatedData = $request->validate([
            'identification' => [
                'required',
                Rule::unique('customer_details', 'identification')
                    ->where(fn ($q) => $q->where('company_id', $targetCompanyId)),
            ],
            'full_name'      => 'required|string|max:255',
            'email'          => [
                'required',
                'email',
                Rule::unique('customer_details', 'email')
                    ->where(fn ($q) => $q->where('company_id', $targetCompanyId)),
            ],
            'phone'          => 'required|string|max:50',
            'address'        => 'required|string|max:255',
            'municipality'   => 'nullable|string|max:100',
            'company_id'     => $user->role_id === 1 ? 'required|exists:companies,id' : 'nullable',
            'route_id'       => 'nullable|integer|exists:routes,id',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'visit_order'    => 'nullable|integer|min:1',
        ]);

        $validatedData['company_id'] = $targetCompanyId;

        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
            $validatedData["visit_{$day}"] = $request->boolean("visit_{$day}");
        }

        CustomerDetail::create($validatedData);

        $this->flashNotification('success', 'Cliente Creado', 'El cliente ha sido creado exitosamente.');
        return redirect()->route('customer-details.index');
    }

    public function show($id)
    {
        $user = auth()->user();
        $customerDetail = CustomerDetail::with(['company', 'route'])->findOrFail($id);
        
        if ($user->role_id !== 1 && $customerDetail->company_id !== $user->company_id) abort(403);
        
        return view('customer-details.show', compact('customerDetail'));
    }

    public function edit($id)
    {
        $user = auth()->user();
        $customerDetail = CustomerDetail::findOrFail($id);
        
        if ($user->role_id !== 1 && $customerDetail->company_id !== $user->company_id) abort(403);

        $companies = $user->role_id === 1 ? Company::all() : Company::where('id', $user->company_id)->get();
        $routes = Route::active()
            ->where('company_id', $customerDetail->company_id)
            ->orderBy('code')
            ->get();

        return view('customer-details.edit', compact('customerDetail', 'companies', 'routes'));
    }

    public function update(Request $request, $id)
    {
        $user = auth()->user();
        $customerDetail = CustomerDetail::findOrFail($id);
        
        if ($user->role_id !== 1 && $customerDetail->company_id !== $user->company_id) abort(403);

        $targetCompanyId = $user->role_id === 1 ? $request->input('company_id', $customerDetail->company_id) : $user->company_id;

        $validated = $request->validate([
            'identification' => [
                'required',
                Rule::unique('customer_details', 'identification')
                    ->where(fn ($q) => $q->where('company_id', $targetCompanyId))
                    ->ignore($customerDetail->id),
            ],
            'full_name'      => 'required|string|max:255',
            'email'          => [
                'required',
                'email',
                Rule::unique('customer_details', 'email')
                    ->where(fn ($q) => $q->where('company_id', $targetCompanyId))
                    ->ignore($customerDetail->id),
            ],
            'phone'          => 'required|string|max:50',
            'address'        => 'required|string|max:255',
            'municipality'   => 'nullable|string|max:100',
            'company_id'     => 'required|exists:companies,id',
            'route_id'       => 'nullable|integer|exists:routes,id',
            'latitude'       => 'nullable|numeric|between:-90,90',
            'longitude'      => 'nullable|numeric|between:-180,180',
            'visit_order'    => 'nullable|integer|min:1',
        ]);

        $validated['company_id'] = $targetCompanyId;

        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
            $validated["visit_{$day}"] = $request->boolean("visit_{$day}");
        }

        $customerDetail->update($validated);

        $this->flashNotification('success', 'Cliente Actualizado', 'El cliente ha sido actualizado exitosamente.');
        return redirect()->route('customer-details.index');
    }

    public function destroy($id)
    {
        $user = auth()->user();
        $customerDetail = CustomerDetail::withCount('orders')->findOrFail($id);

        if ($user->role_id !== 1 && $customerDetail->company_id !== $user->company_id) abort(403);

        if ($user->role_id === 3 && $customerDetail->orders_count > 0) {
            $this->flashNotification('error', 'Error', 'No puedes eliminar un cliente que ya tiene pedidos registrados.');
            return redirect()->route('customer-details.index');
        }

        $customerDetail->delete();

        $this->flashNotification('success', 'Cliente Eliminado', 'El cliente ha sido eliminado exitosamente.');
        return redirect()->route('customer-details.index');
    }

    public function search(Request $request)
    {
        $user = auth()->user();
        $queryValue = $request->input('query');
        
        $query = CustomerDetail::with('route:id,code,name');

        if ($user && $user->role_id !== 1) {
            $query->where('company_id', $user->company_id);
        }

        // Filtro opcional por la ruta activa o ruta explícita
        if ($request->boolean('route_only') || $request->input('filter_route') == 1) {
            $routeId = $request->input('route_id') ?: ($user?->active_route_id);
            if ($routeId) {
                $query->where('route_id', $routeId);
            }
        } elseif ($request->filled('route_id')) {
            $query->where('route_id', $request->input('route_id'));
        }

        // Filtro opcional para clientes correspondientes a la visita de hoy
        if ($request->boolean('today_only') || $request->input('filter_today') == 1) {
            $query->visitToday();
            
            // Si el usuario es vendedor/preventista y tiene clientes asignados en customer_user
            if ($user && $user->role_id === 2) {
                $hasAssignments = \Illuminate\Support\Facades\DB::table('customer_user')
                    ->where('user_id', $user->id)
                    ->exists();
                if ($hasAssignments) {
                    $query->forSeller($user->id);
                }
            }
        }

        if (!empty($queryValue)) {
            $query->where(function($q) use ($queryValue) {
                $q->where('full_name', 'like', "%{$queryValue}%")
                  ->orWhere('identification', 'like', "%{$queryValue}%");
            });
        }

        $customers = $query->limit(50)->get();

        return response()->json($customers);
    }

    public function storeCustomers(Request $request)
    {
        try {
            $inserted = 0;
            $updated = 0;

            // Extraer el payload JSON o form-data
            $raw = $request->json()->all();
            if (empty($raw)) {
                $raw = $request->all();
            }

            // Si se envió un string JSON dentro de un campo 'customers' o 'data'
            if (is_string($request->input('customers'))) {
                $decoded = json_decode($request->input('customers'), true);
                if (is_array($decoded)) {
                    $raw = $decoded;
                }
            }

            $customers = [];

            if (is_array($raw)) {
                if (isset($raw['customers']) && is_array($raw['customers'])) {
                    // Formato: { "customers": [ {...}, ... ] }
                    $customers = $raw['customers'];
                } elseif (isset($raw['data']) && is_array($raw['data'])) {
                    // Formato: { "data": [ {...}, ... ] }
                    $customers = $raw['data'];
                } elseif (isset($raw['identification']) || isset($raw['full_name'])) {
                    // Formato: { "identification": "...", "full_name": "...", ... } (un solo cliente)
                    $customers = [$raw];
                } elseif (!empty($raw) && isset($raw[0]) && is_array($raw[0])) {
                    // Formato: [ { "identification": "...", ... }, ... ] (array directo)
                    $customers = $raw;
                }
            }

            if (empty($customers)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'No se recibieron datos de clientes para procesar. El cuerpo de la petición debe contener un cliente o lista de clientes.'
                ], 400);
            }

            $defaultCompanyId = $request->input('company_id')
                ?: $request->query('company_id')
                ?: ($request->header('X-Company-ID') ?: (auth()->check() ? auth()->user()->company_id : null));

            \Illuminate\Support\Facades\DB::transaction(function () use ($customers, $defaultCompanyId, &$inserted, &$updated) {
                foreach ($customers as $customer) {
                    if (!is_array($customer)) {
                        continue;
                    }

                    $identification = trim((string)($customer['identification'] ?? ''));
                    if ($identification === '') {
                        continue; // No procesar registros sin documento o código
                    }

                    $companyId = $customer['company_id'] ?? $defaultCompanyId;

                    // Resolver ruta por route_code o route_id (compatibilidad Nodo ERP)
                    $rawRouteCode = $customer['route_code'] ?? ($customer['route_id'] ?? null);
                    $routeId = 0;
                    if ($rawRouteCode !== null && $rawRouteCode !== '' && (string) $rawRouteCode !== '0' && $companyId) {
                        $matchedRoute = Route::where('company_id', $companyId)
                            ->where('code', trim((string) $rawRouteCode))
                            ->first();
                        if ($matchedRoute) {
                            $routeId = $matchedRoute->id;
                        } elseif (is_numeric($rawRouteCode)) {
                            $routeId = (int) $rawRouteCode;
                        }
                    }

                    $trimmedName = trim((string)($customer['full_name'] ?? ''));

                    $customerData = [
                        'identification'  => $identification,
                        'full_name'       => $trimmedName !== '' ? $trimmedName : 'Cliente Sin Nombre',
                        'email'           => !empty($customer['email']) ? trim((string)$customer['email']) : ($identification . '@cliente.local'),
                        'phone'           => !empty($customer['phone']) ? trim((string)$customer['phone']) : '-',
                        'address'         => !empty($customer['address']) ? trim((string)$customer['address']) : '-',
                        'company_id'      => $companyId,
                        'municipality'    => !empty($customer['municipality']) ? trim((string)$customer['municipality']) : null,
                        'route_id'        => $routeId,
                        'visit_monday'    => filter_var($customer['visit_monday'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'visit_tuesday'   => filter_var($customer['visit_tuesday'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'visit_wednesday' => filter_var($customer['visit_wednesday'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'visit_thursday'  => filter_var($customer['visit_thursday'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'visit_friday'    => filter_var($customer['visit_friday'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'visit_saturday'  => filter_var($customer['visit_saturday'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'visit_sunday'    => filter_var($customer['visit_sunday'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'web_access'      => filter_var($customer['web_access'] ?? false, FILTER_VALIDATE_BOOLEAN),
                        'web_user'        => !empty($customer['web_user']) ? trim((string)$customer['web_user']) : null,
                        'discount_rate'   => (float) ($customer['discount_rate'] ?? 0),
                        'updated_at'      => now(),
                    ];

                    // Solo actualizar geolocalización si se envía explícitamente (preserva GPS capturado en web/móvil)
                    if (isset($customer['latitude']) && is_numeric($customer['latitude'])) {
                        $customerData['latitude'] = (float) $customer['latitude'];
                    }
                    if (isset($customer['longitude']) && is_numeric($customer['longitude'])) {
                        $customerData['longitude'] = (float) $customer['longitude'];
                    }
                    if (isset($customer['visit_order']) && is_numeric($customer['visit_order'])) {
                        $customerData['visit_order'] = (int) $customer['visit_order'];
                    }

                    if (!empty($customer['web_password'])) {
                        $customerData['web_password'] = bcrypt($customer['web_password']);
                    }

                    $existingCustomer = CustomerDetail::where('identification', $identification)
                        ->where('company_id', $companyId)
                        ->first();

                    if ($existingCustomer) {
                        // Mantener contraseña anterior si no se envía una nueva
                        if (empty($customerData['web_password'])) {
                            unset($customerData['web_password']);
                        }
                        $existingCustomer->update($customerData);
                        $targetCustomer = $existingCustomer;
                        $updated++;
                    } else {
                        $customerData['created_at'] = now();
                        $targetCustomer = CustomerDetail::create($customerData);
                        $inserted++;
                    }

                    // Sincronizar vendedores asignados evitando violaciones de foreign key
                    $sellerIds = $customer['seller_ids'] ?? ($customer['user_ids'] ?? null);
                    if ($sellerIds !== null) {
                        $sellerIds = is_array($sellerIds) ? $sellerIds : [$sellerIds];
                        $validUserIds = \App\Models\User::whereIn('id', $sellerIds)->pluck('id')->all();
                        $targetCustomer->sellers()->sync($validUserIds);
                    } elseif (!empty($customer['seller_id'])) {
                        $userExists = \App\Models\User::where('id', $customer['seller_id'])->exists();
                        if ($userExists) {
                            $targetCustomer->sellers()->sync([$customer['seller_id']]);
                        }
                    }
                }
            });

            return response()->json([
                'status'  => true,
                'message' => "Clientes procesados correctamente. Insertados: $inserted, Actualizados: $updated"
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    private function flashNotification($type, $title, $message)
    {
        session()->flash('notification', [
            'type' => $type,
            'title' => $title,
            'message' => $message
        ]);
    }
}
