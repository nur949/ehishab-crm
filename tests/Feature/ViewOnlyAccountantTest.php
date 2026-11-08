<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewOnlyAccountantTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    private User $admin;

    private User $engineer;

    private Deal $deal;

    private Supplier $supplier;

    private SupplierPurchase $purchase;

    private function user(Role $role, string $name): User
    {
        $user = new User(['name' => $name, 'email' => strtolower($name).'@test.local', 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountant = $this->user(Role::Accountant, 'Srijan');
        $this->admin = $this->user(Role::Admin, 'Boss');
        $this->engineer = $this->user(Role::Engineer, 'Arman');
        $this->supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);

        $this->actingAs($this->admin)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712345678', 'sale_date' => today()->toDateString(),
            'software_price' => 10000, 'advance' => 1000, 'billing_cycle' => 'monthly', 'branches' => 1,
            'items' => [['name' => 'Thermal printer', 'quantity' => 2]],
        ])->assertSessionHasNoErrors();
        $this->deal = Deal::sole();
        $this->deal->forceFill(['engineer_id' => $this->engineer->id, 'status' => DealStatus::InProgress, 'install_date' => today()])->saveQuietly();

        $this->actingAs($this->admin)->postJson(route('purchases.store'), [
            'supplier_id' => $this->supplier->id, 'deal_id' => $this->deal->id, 'purchased_on' => today()->toDateString(),
            'items' => [['name' => 'Thermal printer', 'quantity' => 2, 'unit_cost' => 500]],
        ])->assertOk();
        $this->purchase = SupplierPurchase::sole();
    }

    public function test_they_can_read_every_report(): void
    {
        $pages = ['/', '/deals', '/deals?export=csv', route('deals.show', $this->deal), '/customers', '/installations', '/payments', '/expenses', '/reports', '/sales-team',
            '/engineers', route('engineers.show', $this->engineer), '/feedback', '/suppliers', route('suppliers.show', $this->supplier), '/challans', '/purchases', route('purchases.show', $this->purchase), route('resource.index', 'products'), '/notifications'];

        foreach ($pages as $page) {
            $this->actingAs($this->accountant)->get($page)->assertOk();
        }
        $this->actingAs($this->accountant)->get('/reports')->assertSee('Installs by engineer')->assertSee('Install cost');
    }

    public function test_they_cannot_open_a_form_or_a_page_that_runs_the_business(): void
    {
        $pages = ['/deals/create', route('deals.edit', $this->deal), route('customers.edit', $this->deal->customer_id), '/purchases/create', route('purchases.edit', $this->purchase),
            route('resource.create', 'suppliers'), route('resource.edit', ['suppliers', $this->supplier->id]), route('feedback.show', $this->deal), '/activity', '/users', '/users/create', '/settings', '/permissions'];

        foreach ($pages as $page) {
            $this->actingAs($this->accountant)->get($page)->assertForbidden();
        }
    }

    public function test_every_change_is_refused_whichever_way_it_is_sent(): void
    {
        $today = today()->toDateString();
        $payment = Payment::sole();
        $me = $this->actingAs($this->accountant);

        $me->postJson('/deals', ['owner_name' => 'X', 'phone' => '01799999999', 'sale_date' => $today, 'software_price' => 1, 'billing_cycle' => 'monthly', 'branches' => 1])->assertForbidden();
        $me->putJson(route('deals.update', $this->deal), ['owner_name' => 'Changed'])->assertForbidden();
        $me->deleteJson(route('deals.destroy', $this->deal))->assertForbidden();
        $me->putJson(route('deals.status', $this->deal), ['status' => 'installed', 'installed_at' => $today])->assertForbidden();
        $me->postJson(route('deals.payments', $this->deal), ['type' => 'collection', 'amount' => 100, 'method' => 'cash', 'paid_on' => $today])->assertForbidden();
        $me->deleteJson(route('payments.destroy', $payment))->assertForbidden();
        $me->postJson(route('deals.follow-ups', $this->deal), ['body' => 'note'])->assertForbidden();
        $me->putJson(route('customers.update', $this->deal->customer_id), ['owner_name' => 'Changed'])->assertForbidden();
        $me->postJson(route('purchases.store'), ['supplier_id' => $this->supplier->id])->assertForbidden();
        $me->deleteJson(route('purchases.destroy', $this->purchase))->assertForbidden();
        $me->postJson(route('purchases.pay', $this->purchase), ['amount' => 100, 'paid_on' => $today, 'method' => 'cash'])->assertForbidden();
        $me->postJson(route('challans.store', $this->deal), ['supplier_id' => $this->supplier->id])->assertForbidden();
        $me->postJson(route('resource.store', 'suppliers'), ['name' => 'New'])->assertForbidden();
        $me->deleteJson(route('resource.destroy', ['suppliers', $this->supplier->id]))->assertForbidden();
        $me->postJson(route('holds.store', $this->engineer), ['day' => today()->addDay()->toDateString()])->assertForbidden();
        $me->postJson(route('expenses.store'), ['user_id' => $this->engineer->id])->assertForbidden();
        $me->postJson(route('users.store'), ['name' => 'New', 'email' => 'n@test.local', 'role' => 'sales'])->assertForbidden();
        $me->deleteJson(route('users.destroy', $this->engineer))->assertForbidden();
        $me->putJson(route('settings.update', 'general'), ['site_name' => 'Hacked'])->assertForbidden();

        $this->deal->refresh();
        $this->assertSame(DealStatus::InProgress, $this->deal->status);
        $this->assertSame(1, Deal::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, SupplierPurchase::count());
        $this->assertEquals(0, (float) $this->purchase->fresh()->paid_total);
        $this->assertSame(0, ExpenseClaim::count());
        $this->assertSame(1, Supplier::count());
    }

    public function test_the_buttons_are_gone_and_their_own_account_still_works(): void
    {
        $page = $this->actingAs($this->accountant)->get(route('deals.show', $this->deal))->assertOk();
        $page->assertSee('Rahim Store')->assertDontSee('Update this sale')->assertDontSee('Edit sale')->assertDontSee('Finish this install')->assertDontSee('Send to ')->assertDontSee('name="engineer_id"', false);
        $this->actingAs($this->accountant)->get('/')->assertSee('view-only')->assertDontSee('New sale');
        $this->actingAs($this->admin)->get('/')->assertDontSee('is-view-only')->assertSee('New sale');

        // Their own name, password and sign out.
        $this->actingAs($this->accountant)->get('/profile')->assertOk();
        $this->actingAs($this->accountant)->putJson(route('profile.update'), ['name' => 'Srijan Roy', 'email' => $this->accountant->email])->assertOk();
        $this->assertSame('Srijan Roy', $this->accountant->fresh()->name);
        $this->actingAs($this->accountant)->post(route('notifications.read'))->assertRedirect();
        $this->actingAs($this->accountant)->post(route('logout'));
        $this->assertGuest();
    }

    public function test_an_administrator_keeps_changing_things(): void
    {
        $this->actingAs($this->admin)->putJson(route('deals.status', $this->deal), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertOk();
        $this->assertSame(DealStatus::Installed, $this->deal->fresh()->status);
    }

    public function test_the_device_list_shows_its_names_without_a_way_to_change_them(): void
    {
        $page = $this->actingAs($this->accountant)->get(route('resource.index', 'products'))->assertOk();
        $page->assertSee('<span class="fw-medium">Thermal printer</span>', false)->assertSee('disabled', false);
        $this->actingAs($this->accountant)->postJson(route('resource.toggle', ['products', Product::sole()->id]), ['field' => 'is_active'])->assertForbidden();
        $this->assertTrue(Product::sole()->is_active);

        $this->actingAs($this->admin)->get(route('resource.index', 'products'))->assertSee('class="fw-medium text-reset">Thermal printer', false);
        $this->actingAs($this->accountant)->get('/')->assertDontSee(route('activity.index'), false);
    }
}
