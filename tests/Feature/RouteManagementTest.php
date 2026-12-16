<?php

use App\Models\Company;
use App\Models\CustomerDetail;
use App\Models\Order;
use App\Models\Product;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function setupRouteFixture(): array {
    \Illuminate\Support\Facades\DB::table('roles')->insertOrIgnore([
        ['id' => 1, 'name' => 'Admin'],
        ['id' => 2, 'name' => 'Distribuidor'],
        ['id' => 3, 'name' => 'Supervisor'],
    ]);

    $company = Company::create([
        'nit'          => '900' . rand(100000, 999999),
        'name'         => 'Empresa Rutas ' . Str::random(4),
        'phone'        => '3001112233',
        'address'      => 'Calle 10',
        'department'   => 'Valle',
        'municipality' => 'Cali',
        'alert_days'   => 3,
    ]);

    $otherCompany = Company::create([
        'nit'          => '900' . rand(100000, 999999),
        'name'         => 'Otra Empresa ' . Str::random(4),
        'phone'        => '3004445566',
        'address'      => 'Calle 20',
        'department'   => 'Valle',
        'municipality' => 'Cali',
        'alert_days'   => 3,
    ]);

    $supervisor = User::create([
        'name'       => 'Supervisor Ruta',
        'email'      => 'sup_r_' . Str::random(5) . '@example.com',
        'password'   => Hash::make('secret123'),
        'company_id' => $company->id,
        'role_id'    => 3,
    ]);

    $seller = User::create([
        'name'       => 'Vendedor Ruta',
        'email'      => 'vend_r_' . Str::random(5) . '@example.com',
        'password'   => Hash::make('secret123'),
        'company_id' => $company->id,
        'role_id'    => 2,
    ]);

    return compact('company', 'otherCompany', 'supervisor', 'seller');
}

test('supervisor can create routes for their company only with unique numeric integer codes per company', function () {
    extract(setupRouteFixture());

    // Reject non-numeric or invalid integer codes
    foreach (['R-01', 'NORTE', '12.5', '0', '-3'] as $invalidCode) {
        $badRes = $this->actingAs($supervisor)->post('/routes', [
            'code' => $invalidCode,
            'name' => 'Ruta Invalida',
        ]);
        $badRes->assertSessionHasErrors('code');
    }

    $res = $this->actingAs($supervisor)->post('/routes', [
        'code'        => '0101', // Leading zero normalizes to '101'
        'name'        => 'Ruta Norte',
        'description' => 'Zona industrial norte',
        'is_active'   => '1',
    ]);
    $res->assertRedirect(route('routes.index'));

    $route = Route::where('company_id', $company->id)->where('code', '101')->first();
    expect($route)->not->toBeNull();
    expect($route->name)->toBe('Ruta Norte');

    // Duplicate code in same company fails validation (both '101' and '00101')
    $dupRes = $this->actingAs($supervisor)->post('/routes', [
        'code' => '101',
        'name' => 'Duplicada',
    ]);
    $dupRes->assertSessionHasErrors('code');

    // Create second valid route and verify update rejects duplicate or non-numeric code
    $this->actingAs($supervisor)->post('/routes', [
        'code' => '102',
        'name' => 'Ruta Sur',
    ])->assertRedirect(route('routes.index'));

    $route2 = Route::where('company_id', $company->id)->where('code', '102')->first();

    $this->actingAs($supervisor)->put("/routes/{$route2->id}", [
        'code' => '101',
        'name' => 'Intento Duplicado',
    ])->assertSessionHasErrors('code');

    $this->actingAs($supervisor)->put("/routes/{$route2->id}", [
        'code' => 'ABC',
        'name' => 'Intento Texto',
    ])->assertSessionHasErrors('code');

    // Same code in another company is allowed
    $otherRoute = Route::create([
        'company_id' => $otherCompany->id,
        'code'       => '101',
        'name'       => 'Ruta 101 Otra Empresa',
        'is_active'  => true,
    ]);
    expect($otherRoute->id)->not->toBe($route->id);
});

test('user is prompted to select route on login when company has active routes and can switch anytime', function () {
    extract(setupRouteFixture());

    // Without active routes: goes to dashboard
    $loginNoRoutes = $this->post('/login', [
        'email'    => $seller->email,
        'password' => 'secret123',
    ]);
    $loginNoRoutes->assertRedirect(route('dashboard', absolute: false));
    $this->post('/logout');

    // Create active routes for company
    $r1 = Route::create(['company_id' => $company->id, 'code' => '1', 'name' => 'Ruta 1', 'is_active' => true]);
    $r2 = Route::create(['company_id' => $company->id, 'code' => '2', 'name' => 'Ruta 2', 'is_active' => true]);
    $otherRoute = Route::create(['company_id' => $otherCompany->id, 'code' => '99', 'name' => 'Ajena', 'is_active' => true]);

    // Login redirects to route selector
    $loginWithRoutes = $this->post('/login', [
        'email'    => $seller->email,
        'password' => 'secret123',
    ]);
    $loginWithRoutes->assertRedirect(route('routes.select'));

    // Select R1
    $this->actingAs($seller)->post('/select-route', ['route_id' => $r1->id])
        ->assertRedirect(route('dashboard'));
    $seller->refresh();
    expect($seller->active_route_id)->toBe($r1->id);

    // Switch anytime to R2
    $this->actingAs($seller)->post('/select-route', ['route_id' => $r2->id])
        ->assertRedirect(route('dashboard'));
    $seller->refresh();
    expect($seller->active_route_id)->toBe($r2->id);

    // Cannot select another company's route
    $this->actingAs($seller)->post('/select-route', ['route_id' => $otherRoute->id])
        ->assertStatus(403);
});

test('orders use selected active route and search API returns route code in route_id', function () {
    extract(setupRouteFixture());

    $route = Route::create([
        'company_id' => $company->id,
        'code'       => '205',
        'name'       => 'Ruta Sur 205',
        'is_active'  => true,
    ]);

    $seller->update(['active_route_id' => $route->id]);

    $customer = CustomerDetail::create([
        'company_id'     => $company->id,
        'full_name'      => 'Tienda La Esquina',
        'identification' => '777' . rand(100000, 999999),
        'email'          => 'tienda_' . Str::random(5) . '@example.com',
        'address'        => 'Cra 5 # 10-20',
        'phone'          => '3009998877',
        'route_id'       => $route->id,
        'latitude'       => 3.4516467,
        'longitude'      => -76.5319854,
        'visit_order'    => 1,
    ]);

    $product = Product::create([
        'company_id'   => $company->id,
        'code'         => 'PR_R_' . Str::random(4),
        'name'         => 'Producto Ruta',
        'base_price'   => 5000,
        'base_price_1' => 5000,
        'tax_rate'     => 0,
        'stock'        => 100,
        'is_active'    => true,
    ]);

    // Filter customer search by active route
    $searchCustRes = $this->actingAs($seller)->getJson('/customers/search?route_only=1');
    $searchCustRes->assertStatus(200);
    expect(collect($searchCustRes->json())->pluck('id'))->toContain($customer->id);

    // Create order without explicitly sending route_id -> takes active_route_id from seller
    $createRes = $this->actingAs($seller)->post('/orders', [
        'customer_id' => $customer->id,
        'products'    => [$product->id],
        'quantities'  => [2],
        'base_prices' => [5000],
    ]);
    $createRes->assertRedirect(route('orders.index'));

    $order = Order::where('company_id', $company->id)->latest('id')->first();
    expect($order->route_id)->toBe($route->id);

    // Query API orders/search -> route_id must return the route CODE ("205")
    $apiRes = $this->getJson("/api/orders/search/{$company->id}/TODOS");
    $apiRes->assertStatus(200);

    $item = collect($apiRes->json())->firstWhere('document', $order->id);
    expect($item)->not->toBeNull();
    expect($item['route_id'])->toBe('205');
    expect($item['route_code'])->toBe('205');
    expect($item['route']['id'])->toBe($route->id);
    expect($item['route']['code'])->toBe('205');
    expect($item['route']['name'])->toBe('Ruta Sur 205');
    expect($item['customer']['route_id'])->toBe('205');
    expect((float) $item['customer']['latitude'])->toEqual(3.4516467);
    expect((float) $item['customer']['longitude'])->toEqual(-76.5319854);
});

test('manual orders require a valid route and editing preserves the existing route', function () {
    extract(setupRouteFixture());

    $route = Route::create([
        'company_id' => $company->id,
        'code' => '206',
        'name' => 'Ruta de prueba',
        'is_active' => true,
    ]);
    $customer = CustomerDetail::create([
        'company_id' => $company->id,
        'full_name' => 'Cliente sin ruta',
        'identification' => '876' . rand(100000, 999999),
        'email' => 'sin_ruta_' . Str::random(5) . '@example.com',
        'address' => 'Calle 1',
        'phone' => '3001234567',
        'route_id' => null,
    ]);
    $product = Product::create([
        'company_id' => $company->id,
        'code' => 'RUTA_' . Str::random(5),
        'name' => 'Producto de prueba',
        'base_price' => 5000,
        'base_price_1' => 5000,
        'tax_rate' => 0,
        'stock' => 20,
        'is_active' => true,
    ]);
    $payload = [
        'customer_id' => $customer->id,
        'status' => 'CRUDO',
        'products' => [$product->id],
        'quantities' => [1],
        'base_prices' => [5000],
    ];

    $this->actingAs($seller)->post('/orders', $payload)->assertSessionHasErrors('route_id');
    expect(Order::where('customer_id', $customer->id)->count())->toBe(0);

    $seller->update(['active_route_id' => $route->id]);
    $this->actingAs($seller)->post('/orders', $payload)->assertRedirect(route('orders.index'));
    $order = Order::where('customer_id', $customer->id)->firstOrFail();
    expect((int) $order->route_id)->toBe($route->id);

    $seller->update(['active_route_id' => null]);
    $this->actingAs($seller)->patch("/orders/{$order->id}", $payload)
        ->assertRedirect(route('orders.index'));
    expect((int) $order->fresh()->route_id)->toBe($route->id);
});

test('B2B orders use the customer route or null when no route is assigned', function () {
    extract(setupRouteFixture());

    $route = Route::create([
        'company_id' => $company->id,
        'code' => '207',
        'name' => 'Ruta B2B',
        'is_active' => true,
    ]);
    $customer = CustomerDetail::create([
        'company_id' => $company->id,
        'full_name' => 'Cliente B2B',
        'identification' => '877' . rand(100000, 999999),
        'email' => 'b2b_ruta_' . Str::random(5) . '@example.com',
        'address' => 'Calle 2',
        'phone' => '3001234567',
        'route_id' => $route->id,
    ]);
    $product = Product::create([
        'company_id' => $company->id,
        'code' => 'B2BR_' . Str::random(5),
        'name' => 'Producto B2B',
        'base_price' => 5000,
        'base_price_1' => 5000,
        'tax_rate' => 0,
        'stock' => 20,
        'is_active' => true,
    ]);
    $payload = ['products' => [$product->id], 'quantities' => [1]];

    $this->withSession(['b2b_customer_id' => $customer->id])
        ->post('/b2b/order', $payload)->assertRedirect(route('b2b.portal'));
    expect((int) Order::where('customer_id', $customer->id)->latest('id')->firstOrFail()->route_id)->toBe($route->id);

    $customer->update(['route_id' => null]);
    $this->withSession(['b2b_customer_id' => $customer->id])
        ->post('/b2b/order', $payload)->assertRedirect(route('b2b.portal'));
    expect(Order::where('customer_id', $customer->id)->latest('id')->firstOrFail()->route_id)->toBeNull();

    // La sincronización del ERP usa 0 para indicar que no encontró ruta.
    $customer->update(['route_id' => 0]);
    $this->withSession(['b2b_customer_id' => $customer->id])
        ->post('/b2b/order', $payload)->assertRedirect(route('b2b.portal'));
    expect(Order::where('customer_id', $customer->id)->latest('id')->firstOrFail()->route_id)->toBeNull();
});

test('route map generates Google Maps multi-stop segments and Waze navigation links', function () {
    extract(setupRouteFixture());

    $route = Route::create([
        'company_id' => $company->id,
        'code'       => '301',
        'name'       => 'Ruta Centro GPS',
        'is_active'  => true,
    ]);

    // Create 12 geolocated customers to test multi-segment (>10 stops) Google Maps links
    for ($i = 1; $i <= 12; $i++) {
        CustomerDetail::create([
            'company_id'     => $company->id,
            'full_name'      => "Cliente GPS {$i}",
            'identification' => "666{$i}" . rand(1000, 9999),
            'email'          => "gps{$i}_" . Str::random(4) . "@example.com",
            'address'        => "Calle {$i}",
            'phone'          => '3001110000',
            'route_id'       => $route->id,
            'latitude'       => 3.45 + ($i * 0.001),
            'longitude'      => -76.53 - ($i * 0.001),
            'visit_order'    => $i,
        ]);
    }

    $res = $this->actingAs($seller)->get("/routes/{$route->id}/map");
    $res->assertStatus(200)
        ->assertSee('Ruta Centro GPS')
        ->assertSee('Tramo 1: #1-10')
        ->assertSee('Tramo 2: #11-12')
        ->assertSee('https://waze.com/ul?ll=')
        ->assertSee('https://www.google.com/maps/dir/?api=1');
});

test('ERP API endpoint /api/routes/store creates, updates, and validates numeric routes per company', function () {
    extract(setupRouteFixture());

    // 1. Batch insert con top-level company_id y código con cero a la izquierda
    $createRes = $this->postJson('/api/routes/store', [
        'company_id' => $company->id,
        'routes'     => [
            ['code' => '01', 'name' => 'Ruta Uno', 'description' => 'Zona A'],
            ['code' => 10,   'name' => 'Ruta Diez', 'is_active' => true],
        ],
    ]);

    $createRes->assertStatus(200)
        ->assertJson([
            'success'  => true,
            'inserted' => 2,
            'updated'  => 0,
        ]);

    expect(Route::where('company_id', $company->id)->where('code', '1')->first()?->name)->toBe('Ruta Uno');
    expect(Route::where('company_id', $company->id)->where('code', '10')->first()?->name)->toBe('Ruta Diez');

    // 2. Upsert actualizando una existente y creando otra nueva
    $upsertRes = $this->postJson('/api/routes/store', [
        'routes' => [
            ['company_id' => $company->id, 'code' => 1, 'name' => 'Ruta Uno Actualizada', 'is_active' => true],
            ['company_id' => $company->id, 'code' => 2, 'name' => 'Ruta Dos Nueva'],
        ],
    ]);

    $upsertRes->assertStatus(200)
        ->assertJson([
            'success'  => true,
            'inserted' => 1,
            'updated'  => 1,
        ]);

    expect(Route::where('company_id', $company->id)->where('code', '1')->first()?->name)->toBe('Ruta Uno Actualizada');

    // 3. Rechaza código no numérico (ej. "R-99") con 422 sin insertar parciales
    $badRes = $this->postJson('/api/routes/store', [
        'company_id' => $company->id,
        'routes'     => [
            ['code' => 50, 'name' => 'Ruta Cincuenta'],
            ['code' => 'R-99', 'name' => 'Ruta Invalida'],
        ],
    ]);
    $badRes->assertStatus(422)
        ->assertJson(['success' => false]);
    expect(Route::where('company_id', $company->id)->where('code', '50')->exists())->toBeFalse();

    // 4. Consultar rutas de la empresa vía GET /api/routes/{companyId}
    $listRes = $this->getJson("/api/routes/{$company->id}");
    $listRes->assertStatus(200)
        ->assertJson(['success' => true, 'company_id' => $company->id]);

    $codes = collect($listRes->json('routes'))->pluck('code')->all();
    expect($codes)->toBe(['1', '2', '10']);
});

test('creating order without active route redirects to route selection and hides payment_term', function () {
    extract(setupRouteFixture());

    $route = Route::create([
        'company_id' => $company->id,
        'code'       => '7',
        'name'       => 'Ruta Siete',
        'is_active'  => true,
    ]);

    // Sin ruta seleccionada: /orders/create redirige a /select-route con redirect_to=/orders/create
    $res = $this->actingAs($seller)->get('/orders/create');
    $res->assertRedirect(route('routes.select', ['redirect_to' => '/orders/create']));

    // Al seleccionar la ruta con redirect_to, vuelve a /orders/create
    $selectRes = $this->actingAs($seller)->post('/select-route', [
        'route_id'    => $route->id,
        'redirect_to' => '/orders/create',
    ]);
    $selectRes->assertRedirect('/orders/create');

    // Con ruta seleccionada: carga orders.create y no muestra Condición de Pago
    $createView = $this->actingAs($seller->fresh())->get('/orders/create');
    $createView->assertStatus(200)
        ->assertDontSee('Condición de Pago')
        ->assertDontSee('name="payment_term"', false);
});

test('customer sync resolves route_id by code and preserves existing GPS coordinates when omitted', function () {
    extract(setupRouteFixture());

    $route = Route::create([
        'company_id' => $company->id,
        'code'       => '15',
        'name'       => 'Ruta Quince',
        'is_active'  => true,
    ]);

    // Creamos el cliente inicialmente con GPS desde la web
    $customer = CustomerDetail::create([
        'company_id'     => $company->id,
        'identification' => 'SYNC_CUST_1',
        'full_name'      => 'Cliente GPS Guardado',
        'email'          => 'sync1@example.com',
        'phone'          => '3001112233',
        'address'        => 'Calle 1',
        'route_id'       => $route->id,
        'latitude'       => 3.4516467,
        'longitude'      => -76.5319854,
        'visit_order'    => 2,
    ]);

    // Simulamos transmisión desde Nodo ERP (con el mismo payload que CreateClientesAsync)
    $res = $this->postJson('/api/customer-details/create-customers', [
        'customers' => [
            [
                'identification'  => 'SYNC_CUST_1',
                'full_name'       => 'Cliente GPS Actualizado ',
                'email'           => 'sync1@example.com',
                'phone'           => '3009998877',
                'address'         => 'Calle 2',
                'company_id'      => $company->id,
                'route_id'        => 15, // Código de la ruta en Nodo ERP
                'visit_monday'    => true,
                'visit_tuesday'   => false,
                'visit_wednesday' => false,
                'visit_thursday'  => false,
                'visit_friday'    => false,
                'visit_saturday'  => false,
                'visit_sunday'    => false,
                'web_access'      => true,
                'web_user'        => 'SYNC_CUST_1',
                'web_password'    => '',
                'discount_rate'   => 5,
            ],
        ],
    ]);

    $res->assertStatus(200)->assertJson(['status' => true]);

    $customer->refresh();
    expect($customer->full_name)->toBe('Cliente GPS Actualizado');
    expect((int) $customer->route_id)->toBe($route->id);
    // Las coordenadas y orden de visita deben conservarse intactos
    expect((float) $customer->latitude)->toEqual(3.4516467);
    expect((float) $customer->longitude)->toEqual(-76.5319854);
    expect((int) $customer->visit_order)->toBe(2);
});

test('two different companies can sync customers with the same identification', function () {
    extract(setupRouteFixture());

    $sharedIdentification = '65751921';

    $resCompanyA = $this->postJson('/api/customer-details/create-customers', [
        'customers' => [
            [
                'company_id'     => $company->id,
                'identification' => $sharedIdentification,
                'full_name'      => 'Gladys Empresa A',
                'phone'          => '3001111111',
                'address'        => 'Dir A',
                'route_id'       => 0,
            ],
        ],
    ]);
    $resCompanyA->assertStatus(200)->assertJson(['status' => true]);

    $resCompanyB = $this->postJson('/api/customer-details/create-customers', [
        'customers' => [
            [
                'company_id'     => $otherCompany->id,
                'identification' => $sharedIdentification,
                'full_name'      => 'Gladys Empresa B',
                'phone'          => '3002222222',
                'address'        => 'Dir B',
                'route_id'       => 0,
            ],
        ],
    ]);
    $resCompanyB->assertStatus(200)->assertJson(['status' => true]);

    expect(CustomerDetail::where('identification', $sharedIdentification)->where('company_id', $company->id)->first()?->full_name)->toBe('Gladys Empresa A');
    expect(CustomerDetail::where('identification', $sharedIdentification)->where('company_id', $otherCompany->id)->first()?->full_name)->toBe('Gladys Empresa B');
});




