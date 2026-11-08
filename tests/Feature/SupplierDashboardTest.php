<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\DeviceChallan;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierDashboardTest extends TestCase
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

    private function buy(User $by, Supplier $supplier, int $cost, ?Deal $deal = null, string $device = 'Thermal printer'): SupplierPurchase
    {
        $this->actingAs($by)->postJson(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'deal_id' => $deal?->id, 'purchased_on' => today()->toDateString(),
            'items' => [['name' => $device, 'quantity' => 2, 'unit_cost' => $cost]],
        ])->assertOk();

        return SupplierPurchase::latest('id')->first();
    }

    private function sale(User $by, string $shop, string $phone, DealStatus $status): Deal
    {
        $this->actingAs($by)->post('/deals', [
            'owner_name' => 'Owner', 'business_name' => $shop, 'phone' => $phone, 'sale_date' => today()->toDateString(),
            'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1,
            'items' => [['name' => 'Thermal printer', 'quantity' => 2]],
        ])->assertSessionHasNoErrors();
        $deal = Deal::latest('id')->first();
        $deal->forceFill(['status' => $status])->saveQuietly();

        return $deal;
    }

    public function test_one_menu_holds_everything_about_suppliers(): void
    {
        $admin = $this->user(Role::Admin);

        $nav = $this->actingAs($admin)->get('/')->assertOk()->assertSee(route('suppliers.index'), false);
        $nav->assertDontSee('>Purchases<', false)->assertDontSee('>Supplier challan<', false);

        foreach ([route('suppliers.index'), route('challans.index'), route('purchases.index')] as $page) {
            $this->actingAs($admin)->get($page)->assertOk()->assertSee('Dashboard')->assertSee('Challan')->assertSee('Purchases and dues');
        }

        foreach ([Role::Manager, Role::HeadOfSales, Role::Sales, Role::Engineer] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('suppliers.index'))->assertForbidden();
            $this->actingAs($user)->get('/')->assertDontSee(route('suppliers.index'), false);
        }
    }

    public function test_the_dashboard_adds_up_supplier_by_supplier(): void
    {
        $admin = $this->user(Role::Admin);
        $smart = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $barcode = Supplier::create(['name' => 'Barcode House']);
        $done = $this->sale($admin, 'Done Shop', '01711111111', DealStatus::Installed);
        $coming = $this->sale($admin, 'Coming Shop', '01711111112', DealStatus::Scheduled);

        $paid = $this->buy($admin, $smart, 1000, $done);
        $this->buy($admin, $smart, 500, $coming);
        $this->buy($admin, $barcode, 300, null, 'Barcode scanner');
        $this->actingAs($admin)->postJson(route('purchases.pay', $paid), ['amount' => 1500, 'paid_on' => today()->toDateString(), 'method' => 'cash'])->assertOk();

        $this->actingAs($admin)->get(route('suppliers.index'))->assertOk()
            ->assertSeeInOrder(['Pay now', 'Tk 1,100', 'Waiting for install', 'Tk 1,000', 'Bought in', 'Tk 3,600', 'Paid in', 'Tk 1,500'])
            ->assertSee('01811000000')->assertSee('No phone')
            ->assertSeeInOrder(['Barcode House', 'Tk 600', 'Tk 0', 'Tk 600', 'Tk 600', 'Smart Tech BD'])
            ->assertSee('Oldest to pay');
    }

    public function test_each_supplier_has_its_own_page_with_only_its_own_work(): void
    {
        $admin = $this->user(Role::Admin);
        $smart = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000', 'address' => 'Motijheel']);
        $barcode = Supplier::create(['name' => 'Barcode House']);
        $deal = $this->sale($admin, 'Rahim Store', '01711111111', DealStatus::Scheduled);
        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => $smart->id])->assertOk();
        $deal->forceFill(['status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();

        $purchase = $this->buy($admin, $smart, 1000, $deal);
        $theirs = $this->buy($admin, $barcode, 300, null, 'Barcode scanner');
        $this->actingAs($admin)->postJson(route('purchases.pay', $purchase), ['amount' => 500, 'paid_on' => today()->toDateString(), 'method' => 'bkash', 'reference' => 'TRX77'])->assertOk();

        $page = fn (string $tab) => $this->actingAs($admin)->get(route('suppliers.show', ['supplier' => $smart, 'tab' => $tab]))->assertOk();

        $page('due')->assertSeeInOrder(['Pay now', 'Tk 1,500', 'Total owed', 'Tk 1,500', 'Bought', 'Tk 2,000', 'Paid', 'Tk 500'])
            ->assertSee('Motijheel')->assertSee('wa.me/8801811000000', false)
            ->assertSee($purchase->reference)->assertSee('Rahim Store')->assertDontSee($theirs->reference);
        $page('purchases')->assertSee($purchase->reference)->assertDontSee($theirs->reference);
        $page('payments')->assertSee('TRX77')->assertSee('Tk 500');
        $page('challans')->assertSee('2 x Thermal printer')->assertSee('Rahim Store');
        $page('devices')->assertSee('Thermal printer')->assertSee('Tk 2,000')->assertDontSee('Barcode scanner');

        $this->assertSame(1, DeviceChallan::count());
        $this->actingAs($this->user(Role::Manager))->get(route('suppliers.show', $smart))->assertForbidden();
    }

    public function test_adding_a_supplier_comes_back_here_and_one_with_history_stays(): void
    {
        $admin = $this->user(Role::Admin);

        $this->actingAs($admin)->get(route('resource.index', 'suppliers'))->assertRedirect(route('suppliers.index'));
        $this->actingAs($admin)->postJson(route('resource.store', 'suppliers'), ['name' => 'Smart Tech BD', 'phone' => '01811000000', 'is_active' => 1])
            ->assertOk()->assertJsonPath('redirect', route('suppliers.index'));

        $supplier = Supplier::sole();
        $this->buy($admin, $supplier, 1000);
        $this->actingAs($admin)->deleteJson(route('resource.destroy', ['suppliers', $supplier->id]))->assertStatus(422);
        $this->assertSame(1, Supplier::count());

        $spare = Supplier::create(['name' => 'Spare']);
        $this->actingAs($admin)->deleteJson(route('resource.destroy', ['suppliers', $spare->id]))->assertOk();
        $this->assertSame(1, Supplier::count());
    }
}
