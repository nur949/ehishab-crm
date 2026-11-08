<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeadOfSalesTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        $user = new User(['name' => ucfirst($role->value).' '.$n, 'email' => "{$role->value}{$n}@test.local", 'password' => 'Secret123456']);
        $user->forceFill($extra + ['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function person(array $extra = []): array
    {
        return $extra + ['name' => 'New Seller', 'email' => 'new.seller@test.local', 'role' => 'sales', 'is_active' => 1, 'password' => 'Str0ng!Pass#2026x', 'password_confirmation' => 'Str0ng!Pass#2026x'];
    }

    public function test_she_runs_the_sales_staff_and_nobody_else(): void
    {
        $head = $this->user(Role::HeadOfSales);
        $seller = $this->user(Role::Sales);
        $engineer = $this->user(Role::Engineer);
        $manager = $this->user(Role::Manager);
        $admin = $this->user(Role::Admin);

        $this->actingAs($head)->get('/users')->assertOk()->assertSee('Sales staff')->assertSee($seller->name)
            ->assertDontSee($engineer->name)->assertDontSee($manager->name)->assertDontSee($admin->name);
        $this->actingAs($head)->get(route('users.create'))->assertOk()->assertSee('value="sales"', false)->assertDontSee('value="admin"', false);

        $this->actingAs($head)->postJson(route('users.store'), $this->person())->assertOk();
        $new = User::where('email', 'new.seller@test.local')->sole();
        $this->assertSame(Role::Sales, $new->role);

        foreach (['admin', 'accountant', 'manager', 'head_of_sales', 'engineer'] as $role) {
            $this->actingAs($head)->postJson(route('users.store'), $this->person(['name' => 'X '.$role, 'email' => "x{$role}@test.local", 'role' => $role]))
                ->assertStatus(422)->assertJsonValidationErrors('role');
            $this->actingAs($head)->putJson(route('users.update', $new), $this->person(['role' => $role]))->assertStatus(422);
        }
        $this->assertSame(Role::Sales, $new->fresh()->role);

        // Nobody but sales staff, and no password resets on anyone above her.
        foreach ([$engineer, $manager, $admin] as $other) {
            $this->actingAs($head)->get(route('users.edit', $other))->assertForbidden();
            $this->actingAs($head)->putJson(route('users.update', $other), $this->person(['name' => $other->name, 'email' => $other->email]))->assertForbidden();
            $this->actingAs($head)->deleteJson(route('users.destroy', $other))->assertForbidden();
        }
        $this->actingAs($head)->get(route('users.edit', $head))->assertForbidden();

        // A salesperson the superadmin widened is out of her reach too.
        $wide = $this->user(Role::Sales, ['permissions' => ['see_all', 'settings']]);
        $this->actingAs($head)->get(route('users.edit', $wide))->assertForbidden();

        // Removal keeps past sales under the name.
        $this->actingAs($head)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678', 'sold_by' => $seller->id,
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($head)->deleteJson(route('users.destroy', $seller))->assertOk();
        $this->assertNotNull($seller->fresh()->removed_at);
        $this->assertSame($seller->id, Deal::sole()->sold_by);
        $this->actingAs($head)->deleteJson(route('users.destroy', $new))->assertOk();
        $this->assertNull(User::find($new->id));

        foreach (['/settings', '/activity', '/permissions', '/purchases', '/engineers'] as $page) {
            $this->actingAs($head)->get($page)->assertForbidden();
        }
    }

    public function test_she_sells_and_is_not_sent_to_installs(): void
    {
        $head = $this->user(Role::HeadOfSales);

        $this->assertArrayHasKey($head->id, User::query()->sellers()->pluck('name', 'id')->all());
        $this->assertFalse(User::query()->engineers()->whereKey($head->id)->exists());
        $this->actingAs($head)->get('/')->assertSee('My sales');
        $this->actingAs($head)->get(route('sellers.me'))->assertRedirect(route('sellers.show', $head));
    }

    public function test_the_reports_show_pending_hold_and_due_by_person_and_month(): void
    {
        $head = $this->user(Role::HeadOfSales);
        $mim = $this->user(Role::Sales, ['name' => 'Mim']);
        $riya = $this->user(Role::Sales, ['name' => 'Riya']);

        $sale = function (User $by, int $price, int $advance, DealStatus $status) use ($head) {
            $this->actingAs($head)->post('/deals', [
                'owner_name' => 'Client', 'business_name' => 'Shop '.uniqid(), 'phone' => '017'.random_int(10000000, 99999999), 'sold_by' => $by->id,
                'sale_date' => today()->toDateString(), 'software_price' => $price, 'advance' => $advance, 'billing_cycle' => 'monthly', 'branches' => 1,
            ])->assertSessionHasNoErrors();
            Deal::latest('id')->first()->forceFill(['status' => $status])->saveQuietly();
        };
        $sale($mim, 10000, 1000, DealStatus::Pending);
        $sale($mim, 8000, 2000, DealStatus::OnHold);
        $sale($riya, 9000, 9000, DealStatus::Pending);
        $sale($riya, 7000, 0, DealStatus::Cancelled);
        // Sold last month and still open: not in this month's numbers, but not out of sight.
        $this->actingAs($head)->post('/deals', [
            'owner_name' => 'Old', 'business_name' => 'Old Shop', 'phone' => '01812345678', 'sold_by' => $mim->id,
            'sale_date' => today()->startOfMonth()->subDay()->toDateString(), 'software_price' => 5000, 'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();

        $this->actingAs($head)->get('/sales-team')->assertOk()
            ->assertSeeInOrder(['Total sales', '4', 'Install pending', '2', 'On hold', '1', 'Due', 'Tk 15,000'])
            ->assertSee('1 sale from before')->assertSee('Manage staff');
        $this->actingAs($head)->get(route('sellers.show', $mim))->assertOk()
            ->assertSeeInOrder(['Pending', '1', 'On hold', '1', 'Due', 'Tk 15,000']);
        $this->actingAs($head)->get('/reports')->assertOk()->assertSeeInOrder(['Pending', 'On hold', 'Cancelled', 'Sale value', 'Collected', 'Due']);

        // A sale with no seller still counts in the team totals.
        $this->actingAs($head)->get('/sales-team')->assertDontSee('No seller set');
        Deal::whereDate('sale_date', today())->where('software_price', 10000)->sole()->forceFill(['sold_by' => null])->saveQuietly();
        $this->actingAs($head)->get('/sales-team')->assertSee('No seller set')->assertSeeInOrder(['Total sales', '4', 'Due', 'Tk 15,000']);

        // A plain manager gets the reports but not the staff.
        $this->actingAs($this->user(Role::Manager))->get('/sales-team')->assertOk()->assertDontSee('Manage staff');
        $this->actingAs($mim)->get('/sales-team')->assertForbidden();
        $this->actingAs($mim)->get('/users')->assertForbidden();
    }

    public function test_she_has_nothing_to_do_with_engineers_or_running_installs(): void
    {
        $head = $this->user(Role::HeadOfSales);
        $engineer = $this->user(Role::Engineer);
        $seller = $this->user(Role::Sales);

        $this->actingAs($head)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678', 'sold_by' => $seller->id,
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $this->assertSame($seller->id, $deal->sold_by);

        // What she keeps: every sale, the sales team and the reports.
        foreach (['/', '/deals', '/customers', '/payments', '/reports', '/sales-team', '/users', route('sellers.show', $seller), route('deals.show', $deal), route('deals.edit', $deal)] as $page) {
            $this->actingAs($head)->get($page)->assertOk();
        }

        // Engineers and everything that steers them are closed, whichever way she comes.
        foreach (['/engineers', route('engineers.show', $engineer), route('engineers.suggest'), '/feedback', route('resource.index', 'products')] as $page) {
            $this->actingAs($head)->get($page)->assertForbidden();
        }
        $this->actingAs($head)->postJson(route('holds.store', $engineer), ['day' => today()->addDay()->toDateString()])->assertForbidden();

        // She cannot put an engineer on a sale, from the form or the status popup.
        $this->actingAs($head)->putJson(route('deals.update', $deal), [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678', 'sold_by' => $seller->id, 'engineer_id' => $engineer->id,
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1, 'install_date' => today()->addDays(2)->toDateString(),
        ])->assertOk();
        $this->assertFalse($deal->fresh()->isOffered());
        $this->actingAs($head)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => today()->addDays(2)->toDateString(), 'engineer_id' => $engineer->id])->assertOk();
        $fresh = $deal->fresh();
        $this->assertNull($fresh->engineer_id);
        $this->assertFalse($fresh->isOffered());
        $this->assertSame(0, $engineer->notifications()->count());
        foreach (['in_progress', 'installed'] as $status) {
            $this->actingAs($head)->putJson(route('deals.status', $deal), ['status' => $status, 'installed_at' => today()->toDateString()])->assertForbidden();
        }
        // Sales matters are hers on anyone's sale.
        $this->actingAs($head)->putJson(route('deals.status', $deal), ['status' => 'on_hold'])->assertOk();

        // Nothing about engineers on her screens.
        $this->actingAs($head)->get('/')->assertDontSee('Install costs')->assertDontSee(route('engineers.index'), false)->assertDontSee('Engineers, ')->assertDontSee(route('feedback.index'), false);
        $this->actingAs($head)->get('/reports')->assertOk()->assertDontSee('Installs by engineer')->assertDontSee('Install cost');
        $this->actingAs($head)->get('/deals')->assertOk()->assertDontSee('name="engineer"', false);
        $this->actingAs($head)->get(route('deals.edit', $deal))->assertOk()->assertDontSee('name="engineer_id"', false);
        $this->actingAs($head)->get(route('deals.show', $deal))->assertOk()->assertDontSee('name="engineer_id"', false)->assertDontSee('value="assigned"', false);

        // A manager still runs all of it.
        $manager = $this->user(Role::Manager);
        foreach (['/engineers', route('engineers.show', $engineer), '/feedback', '/reports'] as $page) {
            $this->actingAs($manager)->get($page)->assertOk();
        }
        $this->actingAs($manager)->get('/reports')->assertSee('Installs by engineer')->assertSee('Install cost');
    }
}
