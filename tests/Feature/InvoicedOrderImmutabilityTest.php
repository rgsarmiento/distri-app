<?php

use App\Models\Company;
use App\Models\CustomerDetail;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderSubstitutionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

function setupInvoicedOrderFixture(): array {
    $company = Company::create([
        'nit'          => '900' . rand(100000, 999999),
        'name'         => 'Empresa Inmutable ' . Str::random(5),
        'phone'        => '3001112233',
        'address'      => 'Calle 123',
        'department'   => 'Valle',
        'municipality' => 'Cali',
        'alert_days'   => 3,
    ]);

    \Illuminate\Support\Facades\DB::table('roles')->insertOrIgnore([
        ['id' => 1, 'name' => 'Admin'],
        ['id' => 2, 'name' => 'Distribuidor'],
        ['id' => 3, 'name' => 'Supervisor'],
    ]);

    $user = User::create([
        'name'       => 'Admin Test',
        'email'      => 'imm_' . Str::random(6) . '@example.com',
        'password'   => Hash::make('secret'),
        'company_id' => $company->id,
        'role_id'    => 1,
    ]);

    $customer = CustomerDetail::create([
        'company_id'     => $company->id,
        'full_name'      => 'Cliente Inmutable',
        'identification' => '888' . rand(100000, 999999),
        'email'          => 'cust_imm_' . Str::random(5) . '@example.com',
        'address'        => 'Calle 10 # 20-30',
        'phone'          => '3001234567',
        'route_id'       => 1,
    ]);

    $p1 = Product::create([
        'company_id'   => $company->id,
        'code'         => 'IMM1_' . Str::random(5),
        'name'         => 'Producto Uno',
        'base_price'   => 10000,
        'base_price_1' => 10000,
        'tax_rate'     => 0,
        'stock'        => 50,
        'is_active'    => true,
    ]);

    $p2 = Product::create([
        'company_id'   => $company->id,
        'code'         => 'IMM2_' . Str::random(5),
        'name'         => 'Producto Dos',
        'base_price'   => 12000,
        'base_price_1' => 12000,
        'tax_rate'     => 0,
        'stock'        => 50,
        'is_active'    => true,
    ]);

    $originalInvoicedAt = now()->subDay()->startOfSecond();

    $order = Order::create([
        'company_id'  => $company->id,
        'user_id'     => $user->id,
        'customer_id' => $customer->id,
        'status'      => Order::STATUS_FACTURADO,
        'subtotal'    => 20000,
        'total_tax'   => 0,
        'total'       => 20000,
        'invoiced_at' => $originalInvoicedAt,
        'observations'=> 'Original observation',
    ]);

    $order->products()->attach($p1->id, [
        'quantity'    => 2,
        'price_final' => 10000,
        'subtotal'    => 20000,
        'total_tax'   => 0,
        'total'       => 20000,
    ]);

    return compact('company', 'user', 'customer', 'p1', 'p2', 'order', 'originalInvoicedAt');
}

test('invoiced order cannot be edited or updated via web routes', function () {
    extract(setupInvoicedOrderFixture());

    // Edit page redirects away
    $editResponse = $this->actingAs($user)->get("/orders/{$order->id}/edit");
    $editResponse->assertRedirect(route('orders.index'));

    // Update endpoint returns 403
    $updateResponse = $this->actingAs($user)->patch("/orders/{$order->id}", [
        'customer_id' => $customer->id,
        'status'      => 'CRUDO',
        'products'    => [$p2->id],
        'quantities'  => [5],
        'base_prices' => [12000],
    ]);
    $updateResponse->assertStatus(403);

    $order->refresh();
    expect($order->status)->toBe(Order::STATUS_FACTURADO);
    expect((float) $order->total)->toEqual(20000.0);
    expect($order->products->first()->id)->toBe($p1->id);
});

test('invoiced order cannot be deleted via web or model', function () {
    extract(setupInvoicedOrderFixture());

    $deleteResponse = $this->actingAs($user)->delete("/orders/{$order->id}");
    $deleteResponse->assertRedirect(route('orders.index'));

    expect(Order::find($order->id))->not->toBeNull();
    expect(fn () => $order->delete())->toThrow(\LogicException::class);
});

test('invoiced order cannot change status in warehouse module', function () {
    extract(setupInvoicedOrderFixture());

    $res = $this->actingAs($user)->post("/warehouse/orders/{$order->id}/status", [
        'status' => 'DEPURADO',
    ]);
    $res->assertRedirect();

    $order->refresh();
    expect($order->status)->toBe(Order::STATUS_FACTURADO);
});

test('invoiced order cannot be substituted, removed or quantity-adjusted via API or service', function () {
    extract(setupInvoicedOrderFixture());

    $apiRes = $this->actingAs($user)->postJson("/api/orders/{$order->id}/substitute-item", [
        'original_product_id' => $p1->id,
        'new_product_id'      => $p2->id,
        'new_quantity'        => 3,
        'action_type'         => 'SUBSTITUTE',
        'notes'               => 'Intento modificar facturada',
    ]);

    $apiRes->assertStatus(403)
        ->assertJson(['status' => false]);

    $service = new OrderSubstitutionService();
    expect(fn () => $service->execute($order, $p1->id, $p2->id, 3, 'SUBSTITUTE', 'Test', $user->id))
        ->toThrow(\Exception::class);

    $order->refresh();
    expect($order->products)->toHaveCount(1);
    expect($order->products->first()->id)->toBe($p1->id);
    expect((float) $order->total)->toEqual(20000.0);
});

test('API update endpoints do not modify already invoiced orders', function () {
    extract(setupInvoicedOrderFixture());

    // Single update endpoint blocks modifying already invoiced order
    $singleRes = $this->getJson("/api/orders/update/{$order->id}");
    $singleRes->assertStatus(403)
        ->assertJson(['success' => false]);

    // Multiple update endpoint skips already invoiced orders and preserves invoiced_at & status
    $multiRes = $this->postJson('/api/orders/update-multiple', [
        'order_ids' => [$order->id],
        'status'    => 'CRUDO',
    ]);
    $multiRes->assertStatus(200)
        ->assertJson([
            'success'       => true,
            'updated_count' => 0,
        ]);

    $order->refresh();
    $p1->refresh();
    expect($order->status)->toBe(Order::STATUS_FACTURADO);
    expect($order->invoiced_at->format('Y-m-d H:i:s'))->toBe($originalInvoicedAt->format('Y-m-d H:i:s'));
    expect((float) $p1->stock)->toEqual(50.0);
});

test('warehouse review page renders in read-only mode for invoiced order', function () {
    extract(setupInvoicedOrderFixture());

    $res = $this->actingAs($user)->get("/warehouse/orders/{$order->id}/review");
    $res->assertStatus(200)
        ->assertSee('Orden Facturada — Modo Solo Lectura')
        ->assertDontSee('🔄 Sustituir');
});
