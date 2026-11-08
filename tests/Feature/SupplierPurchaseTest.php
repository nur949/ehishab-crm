<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role): User
    {
        static $n = 0;
        $n++;

        $user = new User(['name' => ucfirst($role->value).' '.$n, 'email' => "{$role->value}{$n}@test.local", 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function sale(User $by, Product $printer): Deal
    {
        $this->actingAs($by)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678',
            'sale_date' => today()->toDateString(), 'software_price' => 10000,
            'billing_cycle' => 'monthly', 'branches' => 1,
            'items' => [['product_id' => $printer->id, 'name' => 'Thermal printer', 'quantity' => 2, 'unit_price' => 6000]],
        ])->assertSessionHasNoErrors();

        return Deal::sole();
    }

    public function test_only_people_with_the_suppliers_permission_get_in(): void
    {
        $this->actingAs($this->user(Role::Manager))->get('/purchases')->assertForbidden();
        $this->actingAs($this->user(Role::Manager))->get(route('resource.index', 'suppliers'))->assertForbidden();
        $this->actingAs($this->user(Role::Sales))->get('/purchases')->assertForbidden();
        $this->actingAs($this->user(Role::Accountant))->get('/purchases')->assertOk();

        $admin = $this->user(Role::Admin);
        $this->actingAs($admin)->get('/')->assertSee('Suppliers');
        $this->actingAs($admin)->postJson(route('resource.store', 'suppliers'), ['name' => 'Smart Tech BD', 'phone' => '01811-000000', 'is_active' => 1])->assertOk();
        $this->actingAs($admin)->postJson(route('resource.store', 'suppliers'), ['name' => 'Smart Tech BD'])->assertStatus(422);
        $this->assertSame(1, Supplier::count());
    }

    public function test_an_install_package_is_owed_once_the_install_is_done(): void
    {
        $admin = $this->user(Role::Admin);
        $printer = Product::create(['name' => 'Thermal printer', 'price' => 6000, 'is_active' => true]);
        $supplier = Supplier::create(['name' => 'Smart Tech BD']);
        $deal = $this->sale($admin, $printer);

        // The form starts from the sale's devices.
        $this->actingAs($admin)->get(route('purchases.create', ['deal' => $deal->id]))->assertOk()->assertSee('Thermal printer')->assertSee($deal->reference);

        $this->actingAs($admin)->postJson(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'deal_id' => $deal->id, 'purchased_on' => today()->toDateString(), 'invoice_no' => 'ST-881',
            'items' => [['product_id' => $printer->id, 'quantity' => 2, 'unit_cost' => 4500], ['name' => '', 'quantity' => 1, 'unit_cost' => '']],
        ])->assertOk();
        $purchase = SupplierPurchase::sole();
        $this->assertSame('P-00001', $purchase->reference);
        $this->assertEquals(9000, $purchase->total);
        $this->assertSame('Thermal printer', $purchase->items()->sole()->name);

        // Not owed yet: the install is still to come.
        $this->assertSame(0, SupplierPurchase::payNow()->count());
        $this->actingAs($admin)->get('/purchases?tab=waiting')->assertSee('P-00001');
        $this->actingAs($admin)->get('/')->assertDontSee('to pay suppliers');
        $this->actingAs($admin)->get(route('deals.show', $deal))->assertSee('Device purchase')->assertSee('margin Tk 3,000');

        $this->actingAs($admin)->putJson(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertOk();
        $this->assertSame(1, SupplierPurchase::payNow()->count());
        $this->assertSame('pay_supplier', $admin->notifications()->sole()->data['kind']);
        $this->actingAs($admin)->get('/')->assertSee('Tk 9,000</strong> to pay suppliers', false);
        $this->actingAs($admin)->get('/purchases')->assertSee('P-00001');

        // Paid in two parts; never more than owed.
        $pay = fn ($amount) => $this->actingAs($admin)->postJson(route('purchases.pay', $purchase), ['amount' => $amount, 'paid_on' => today()->toDateString(), 'method' => 'bkash', 'reference' => 'TRX1']);
        $pay(5000)->assertOk();
        $pay(4001)->assertStatus(422)->assertJsonValidationErrors('amount');
        $pay(4000)->assertOk();
        $this->assertEquals(9000, $purchase->fresh()->paid_total);
        $this->assertSame(0, SupplierPurchase::payNow()->count());
        $this->actingAs($admin)->get('/purchases?tab=paid')->assertSee('P-00001');

        // A purchase with payments is not deleted; the payments go first.
        $this->actingAs($admin)->deleteJson(route('purchases.destroy', $purchase))->assertStatus(422);
        foreach ($purchase->payments as $payment) {
            $this->actingAs($admin)->deleteJson(route('purchases.payments.destroy', $payment))->assertOk();
        }
        $this->assertEquals(0, $purchase->fresh()->paid_total);
        $this->actingAs($admin)->deleteJson(route('purchases.destroy', $purchase))->assertOk();
        $this->assertSame(0, SupplierPurchase::count());
    }

    public function test_a_manual_purchase_paid_on_the_spot(): void
    {
        $admin = $this->user(Role::Admin);
        $supplier = Supplier::create(['name' => 'Barcode House']);
        $base = ['supplier_id' => $supplier->id, 'purchased_on' => today()->toDateString(), 'items' => [['name' => 'Barcode scanner', 'quantity' => 3, 'unit_cost' => 2500]]];

        $this->actingAs($admin)->postJson(route('purchases.store'), $base + ['paid_now' => 8000, 'paid_method' => 'cash'])
            ->assertStatus(422)->assertJsonValidationErrors('paid_now');
        $this->assertSame(0, SupplierPurchase::count());

        $this->actingAs($admin)->postJson(route('purchases.store'), $base + ['paid_now' => 2500, 'paid_method' => 'cash'])->assertOk();
        $purchase = SupplierPurchase::sole();
        $this->assertNull($purchase->deal_id);
        $this->assertEquals(5000, $purchase->due);
        // A manual purchase on due is owed straight away.
        $this->assertSame(1, SupplierPurchase::payNow()->count());

        // Editing below what was paid is refused.
        $this->actingAs($admin)->putJson(route('purchases.update', $purchase), ['supplier_id' => $supplier->id, 'purchased_on' => today()->toDateString(), 'items' => [['name' => 'Barcode scanner', 'quantity' => 1, 'unit_cost' => 1000]]])
            ->assertStatus(422);
        $this->actingAs($admin)->get('/suppliers')->assertSee('Barcode House')->assertSee('Tk 5,000');
    }

    public function test_sales_staff_do_not_see_buying_prices(): void
    {
        $sales = $this->user(Role::Sales);
        $printer = Product::create(['name' => 'Thermal printer', 'price' => 6000, 'is_active' => true]);
        $deal = $this->sale($sales, $printer);

        $this->actingAs($sales)->get(route('deals.show', $deal))->assertOk()->assertDontSee('Device purchase');
    }
}
