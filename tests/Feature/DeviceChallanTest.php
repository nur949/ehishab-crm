<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\DeviceChallan;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceChallanTest extends TestCase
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

    private function sale(User $by, string $shop, string $phone, array $items = []): Deal
    {
        $this->actingAs($by)->post('/deals', [
            'owner_name' => 'Owner of '.$shop, 'business_name' => $shop, 'phone' => $phone, 'address' => 'Mirpur, Dhaka',
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1, 'items' => $items,
        ])->assertSessionHasNoErrors();

        return Deal::latest('id')->first();
    }

    private function devices(): array
    {
        return [['name' => 'Thermal printer', 'quantity' => 2, 'unit_price' => 6789], ['name' => 'Barcode scanner', 'quantity' => 1, 'unit_price' => 4321]];
    }

    public function test_only_people_with_the_suppliers_permission_get_in(): void
    {
        $this->actingAs($this->user(Role::Admin))->get('/challans')->assertOk();
        $this->actingAs($this->user(Role::Accountant))->get('/challans')->assertOk();
        foreach ([Role::Manager, Role::HeadOfSales, Role::Sales, Role::Engineer] as $role) {
            $this->actingAs($this->user($role))->get('/challans')->assertForbidden();
        }
        $admin = $this->user(Role::Admin);
        $this->actingAs($admin)->get('/challans')->assertSee('Supplier challan');
        $deal = $this->sale($admin, 'Rahim Store', '01712345678', $this->devices());
        $supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $this->actingAs($this->user(Role::Sales))->postJson(route('challans.store', $deal), ['supplier_id' => $supplier->id])->assertForbidden();
    }

    public function test_the_list_goes_out_with_names_and_quantities_and_no_prices(): void
    {
        $admin = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);
        $supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $deal = $this->sale($admin, 'Rahim Store', '01712345678', $this->devices());
        $deal->forceFill(['engineer_id' => $engineer->id, 'install_date' => today()->addDays(2)])->saveQuietly();
        $noDevices = $this->sale($admin, 'Soft Only', '01712345679');
        $cancelled = $this->sale($admin, 'Gone Shop', '01712345670', $this->devices());
        $cancelled->forceFill(['status' => DealStatus::Cancelled])->saveQuietly();

        $this->actingAs($admin)->get('/challans')->assertOk()
            ->assertSee('Rahim Store')->assertSee('Thermal printer')->assertSee('01811000000')->assertSee('data-phone="01811000000"', false)
            ->assertDontSee('Soft Only')->assertDontSee('Gone Shop')
            ->assertDontSee('6,789')->assertDontSee('6789')->assertDontSee('4321');

        $message = DeviceChallan::message($deal->fresh()->load(['items', 'engineer']));
        $this->assertStringContainsString('*CHALLAN*', $message);
        $this->assertStringContainsString('1. Thermal printer - Qty: 2', $message);
        $this->assertStringContainsString('2. Barcode scanner - Qty: 1', $message);
        $this->assertStringContainsString('Total qty: 3', $message);
        foreach (['6789', '4321', 'Tk', '01712345678', 'Owner of', 'Rahim Store', 'Mirpur', $deal->reference, $engineer->name, 'Date:'] as $private) {
            $this->assertStringNotContainsString($private, $message);
        }

        // Sending moves it to Sent and remembers who to.
        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => 0])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => $supplier->id])->assertOk();
        $challan = DeviceChallan::sole();
        $this->assertSame($admin->id, $challan->sent_by);
        $this->assertSame([['name' => 'Thermal printer', 'quantity' => 2], ['name' => 'Barcode scanner', 'quantity' => 1]], $challan->lines);

        $this->actingAs($admin)->get('/challans')->assertOk()->assertDontSee('Rahim Store');
        $this->actingAs($admin)->get('/challans?tab=sent')->assertOk()->assertSee('Rahim Store')->assertSee('Sent to Smart Tech BD')->assertSee('Send again')
            ->assertSee('Record purchase on due')->assertSee('supplier='.$supplier->id, false);

        // The purchase form picks up the supplier.
        $this->actingAs($admin)->get(route('purchases.create', ['deal' => $deal->id, 'supplier' => $supplier->id]))->assertOk()
            ->assertSee('<option value="'.$supplier->id.'" selected', false);

        // A switched off supplier gets nothing; a sale with no devices has nothing to send.
        $old = Supplier::create(['name' => 'Old Supplier', 'phone' => '01811000001', 'is_active' => false]);
        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => $old->id])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('challans.store', $noDevices), ['supplier_id' => $supplier->id])->assertStatus(422);
    }

    public function test_a_package_bought_on_due_shows_on_its_install_until_paid(): void
    {
        $admin = $this->user(Role::Admin);
        $supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $deal = $this->sale($admin, 'Rahim Store', '01712345678', $this->devices());

        $this->actingAs($admin)->get('/challans')->assertSee('Record purchase on due');

        $this->actingAs($admin)->postJson(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'deal_id' => $deal->id, 'purchased_on' => today()->toDateString(),
            'items' => [['name' => 'Thermal printer', 'quantity' => 2, 'unit_cost' => 4500]],
        ])->assertOk();
        $purchase = $deal->purchases()->sole();

        $this->actingAs($admin)->get('/challans')->assertSee('Smart Tech BD, Tk 9,000')->assertSee('Due Tk 9,000')->assertDontSee('Record purchase on due');

        $this->actingAs($admin)->postJson(route('purchases.pay', $purchase), ['amount' => 9000, 'paid_on' => today()->toDateString(), 'method' => 'cash'])->assertOk();
        $this->actingAs($admin)->get('/challans')->assertSee('Smart Tech BD, Tk 9,000')->assertDontSee('Due Tk 9,000');
    }

    public function test_a_device_costs_nothing_on_a_sale_unless_someone_sets_a_price(): void
    {
        $admin = $this->user(Role::Admin);

        $this->actingAs($admin)->get('/deals/create')->assertOk();
        $deal = $this->sale($admin, 'Rahim Store', '01712345678', [['name' => 'Brand New Device', 'quantity' => 1]]);
        $this->assertEquals(0, $deal->items()->sole()->unit_price);
        $this->assertEquals(10000, $deal->fresh()->total);
        $this->assertEquals(0, Product::where('name', 'Brand New Device')->sole()->price);
    }

    public function test_a_note_goes_with_the_list_and_is_remembered(): void
    {
        $admin = $this->user(Role::Admin);
        $supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $deal = $this->sale($admin, 'Rahim Store', '01712345678', $this->devices());

        $this->actingAs($admin)->get('/challans')->assertSee('Note or instruction for the supplier')->assertSee('data-challan-note', false);

        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => $supplier->id, 'note' => str_repeat('x', 1001)])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => $supplier->id, 'note' => '  Deliver by Sunday <b>please</b>  '])->assertOk();
        $this->assertSame('Deliver by Sunday <b>please</b>', DeviceChallan::sole()->note);

        // Shown back when sending again and on the supplier's page, as plain text.
        $this->actingAs($admin)->get('/challans?tab=sent')->assertSee('Deliver by Sunday')->assertDontSee('<b>please</b>', false);
        $this->actingAs($admin)->get(route('suppliers.show', ['supplier' => $supplier, 'tab' => 'challans']))->assertSee('Deliver by Sunday')->assertDontSee('<b>please</b>', false);
    }

    public function test_an_installed_sale_cannot_have_its_list_sent(): void
    {
        $admin = $this->user(Role::Admin);
        $supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $deal = $this->sale($admin, 'Rahim Store', '01712345678', $this->devices());
        $deal->forceFill(['status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();

        $this->actingAs($admin)->get('/challans')->assertDontSee('Rahim Store');
        $this->actingAs($admin)->get('/challans?tab=all')->assertOk()->assertSee('Rahim Store')->assertSee('Thermal printer')
            ->assertDontSee('Send on WhatsApp')->assertDontSee('Send again')->assertDontSee('data-challan-note', false)->assertSee('Record purchase on due');

        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => $supplier->id])->assertStatus(422);
        $this->assertSame(0, DeviceChallan::count());
    }

    public function test_a_challan_moves_from_not_sent_to_sent_to_device_received(): void
    {
        $admin = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);
        $supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $deal = $this->sale($admin, 'Rahim Store', '01712345678', $this->devices());
        $deal->forceFill(['engineer_id' => $engineer->id])->saveQuietly();
        $status = fn (array $body) => $this->actingAs($admin)->postJson(route('challans.status', $deal), $body);

        $this->actingAs($admin)->get('/challans')->assertSee('Rahim Store')->assertSee('Not sent')->assertSee('Device received');

        // Sent without WhatsApp needs to say who it went to.
        $status(['status' => 'sent'])->assertStatus(422)->assertJsonValidationErrors('supplier_id');
        $status(['status' => 'sent', 'supplier_id' => $supplier->id])->assertOk();
        $this->assertSame($supplier->id, DeviceChallan::sole()->supplier_id);
        $this->actingAs($admin)->get('/challans')->assertDontSee('Rahim Store');
        $this->actingAs($admin)->get('/challans?tab=sent')->assertSee('Rahim Store');
        $this->actingAs($admin)->get('/challans?tab=received')->assertDontSee('Rahim Store');
        $this->assertSame(0, $engineer->notifications()->count());

        $status(['status' => 'received'])->assertOk();
        $challan = DeviceChallan::sole();
        $this->assertNotNull($challan->received_at);
        $this->assertSame($admin->id, $challan->received_by);
        $this->actingAs($admin)->get('/challans?tab=sent')->assertDontSee('Rahim Store');
        $this->actingAs($admin)->get('/challans?tab=received')->assertSee('Rahim Store')->assertSee('Received ');
        $this->actingAs($admin)->get(route('suppliers.show', ['supplier' => $supplier, 'tab' => 'challans']))->assertSee('Device received');

        // The engineer hears once; devices, no prices.
        $notice = $engineer->notifications()->sole();
        $this->assertSame('devices', $notice->data['kind']);
        $this->assertStringContainsString('2 x Thermal printer', $notice->data['body']);
        $status(['status' => 'received'])->assertOk();
        $this->assertSame(1, $engineer->notifications()->count());

        // Marked by mistake: back a step, or all the way.
        $status(['status' => 'sent'])->assertOk();
        $this->assertNull(DeviceChallan::sole()->received_at);
        $status(['status' => 'not_sent'])->assertOk();
        $this->assertSame(0, DeviceChallan::count());

        // Received straight away, with no challan before it.
        $status(['status' => 'received', 'supplier_id' => $supplier->id])->assertOk();
        $this->assertNotNull(DeviceChallan::sole()->received_at);

        // A closed install stays as it is.
        $deal->forceFill(['status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();
        $status(['status' => 'not_sent'])->assertStatus(422);
        $this->assertSame(1, DeviceChallan::count());
        $this->actingAs($admin)->get('/challans?tab=received')->assertSee('Rahim Store')->assertDontSee('data-challan-status', false);

        $this->actingAs($this->user(Role::Accountant))->postJson(route('challans.status', $deal), ['status' => 'sent'])->assertForbidden();
        $this->actingAs($this->user(Role::Manager))->postJson(route('challans.status', $deal), ['status' => 'sent'])->assertForbidden();
    }
}
