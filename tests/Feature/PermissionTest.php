<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Deal;
use App\Models\InstallAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionTest extends TestCase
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

    public function test_only_the_superadmin_sets_permissions_and_they_take_effect(): void
    {
        $super = $this->user(Role::Admin, ['is_superadmin' => true]);
        $admin = $this->user(Role::Admin);
        $manager = $this->user(Role::Manager);

        $this->actingAs($admin)->get(route('permissions.edit'))->assertForbidden();
        $this->actingAs($super)->get(route('permissions.edit'))->assertOk()->assertSee('Superadmin: everything')->assertSee($manager->name);

        // The manager may now manage the team; the admin loses settings.
        $this->actingAs($super)->putJson(route('permissions.update'), ['people' => [
            $manager->id => ['custom' => '1', 'allow' => ['see_all', 'office', 'team']],
            $admin->id => ['custom' => '1', 'allow' => ['see_all', 'office', 'team', 'activity']],
            $super->id => ['custom' => '1', 'allow' => []],
        ]])->assertOk();

        $this->actingAs($manager->fresh())->get('/users')->assertOk();
        $this->actingAs($admin->fresh())->get('/settings')->assertForbidden();
        $this->assertTrue($super->fresh()->is_superadmin);
        $this->assertNull($super->fresh()->permissions, 'The superadmin cannot be narrowed from the page.');

        // Back to role defaults.
        $this->actingAs($super)->putJson(route('permissions.update'), ['people' => [$admin->id => ['custom' => '0']]])->assertOk();
        $this->assertNull($admin->fresh()->permissions);
        $this->actingAs($admin->fresh())->get('/settings')->assertOk();
    }

    public function test_nobody_but_the_superadmin_touches_the_superadmin_account(): void
    {
        $super = $this->user(Role::Admin, ['is_superadmin' => true]);
        $accountant = $this->user(Role::Accountant);

        $this->actingAs($accountant)->get(route('users.edit', $super))->assertForbidden();
        $this->actingAs($accountant)->delete(route('users.destroy', $super))->assertForbidden();
        $this->actingAs($accountant)->post(route('users.impersonate', $super))->assertForbidden();
        $this->actingAs($super)->get(route('users.edit', $accountant))->assertOk();
    }

    public function test_names_are_unique_and_switched_off_office_staff_leave_the_engineer_list(): void
    {
        $admin = $this->user(Role::Admin, ['name' => 'Nur']);
        $this->user(Role::Manager, ['name' => 'Old Nur', 'is_active' => false]);
        $engineer = $this->user(Role::Engineer, ['name' => 'Arman', 'is_active' => false]);

        $this->assertSame(['Arman', 'Nur'], User::query()->engineers()->orderBy('name')->pluck('name')->all());

        $this->actingAs($admin)->postJson(route('users.store'), [
            'name' => 'Nur', 'email' => 'second@test.local', 'role' => 'engineer', 'is_active' => '1',
            'password' => 'Secret!23456A', 'password_confirmation' => 'Secret!23456A',
        ])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_an_engineer_can_be_deleted_and_past_work_keeps_the_name(): void
    {
        $admin = $this->user(Role::Admin);
        $fresh = $this->user(Role::Engineer, ['name' => 'Fresh']);
        $busy = $this->user(Role::Engineer, ['name' => 'Busy One']);
        $old = $this->user(Role::Engineer, ['name' => 'Old Hand']);

        // Nothing on record: gone for good.
        $this->actingAs($admin)->deleteJson(route('users.destroy', $fresh))->assertOk();
        $this->assertNull(User::find($fresh->id));

        // Open work: refused until it goes to someone else.
        $this->actingAs($admin)->post('/deals', ['owner_name' => 'A', 'phone' => '01711000091', 'sale_date' => today()->toDateString(), 'software_price' => 1000, 'billing_cycle' => 'monthly', 'branches' => 1]);
        $deal = Deal::sole();
        $this->actingAs($admin)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => today()->addDay()->toDateString(), 'engineer_id' => $busy->id])->assertOk();
        $this->actingAs($admin)->deleteJson(route('users.destroy', $busy))->assertStatus(422);

        // Past work only: removed from every list, cannot sign in, history keeps the name.
        $deal->forceFill(['status' => 'installed', 'installed_at' => today(), 'engineer_id' => $old->id])->save();
        InstallAssignment::query()->update(['status' => 'withdrawn']);
        $this->actingAs($admin)->deleteJson(route('users.destroy', $old))->assertOk();
        $old->refresh();
        $this->assertNotNull($old->removed_at);
        $this->assertFalse($old->is_active);
        $this->assertNotContains('Old Hand', User::pickList('engineers'));
        $this->actingAs($admin)->get(route('engineers.index'))->assertDontSee('Old Hand');
        $this->assertSame('Old Hand', $deal->fresh()->engineer->name);
        $this->actingAs($admin)->get(route('engineers.show', $busy))->assertSee('Delete');
    }

    public function test_the_superadmin_switches_any_account_on_and_off(): void
    {
        $super = $this->user(Role::Admin, ['is_superadmin' => true]);
        $admin = $this->user(Role::Admin);
        $seller = $this->user(Role::Sales);

        $this->actingAs($super)->get('/users')->assertOk()->assertSee('Can sign in')->assertSee(route('users.active', $seller), false)->assertDontSee(route('users.active', $super), false);
        $this->actingAs($admin)->get('/users')->assertOk()->assertDontSee('Can sign in')->assertDontSee(route('users.active', $seller), false);

        // Nobody else can, however they try.
        $this->actingAs($admin)->postJson(route('users.active', $seller))->assertForbidden();
        $this->actingAs($seller)->postJson(route('users.active', $admin))->assertForbidden();
        $this->assertTrue($seller->fresh()->is_active);

        // Off: signed out on the next click and cannot sign in.
        $this->actingAs($super)->postJson(route('users.active', $admin))->assertOk()->assertJson(['value' => false]);
        $this->assertFalse($admin->fresh()->is_active);
        $this->actingAs($admin->fresh())->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post('/login', ['email' => $admin->email, 'password' => 'Secret123456']);
        $this->assertGuest();

        // On again.
        $this->actingAs($super)->postJson(route('users.active', $admin))->assertOk()->assertJson(['value' => true]);
        $this->actingAs($admin->fresh())->get('/')->assertOk();

        // Not your own, and not someone removed.
        $this->actingAs($super)->postJson(route('users.active', $super))->assertStatus(422);
        $this->assertTrue($super->fresh()->is_active);
        $gone = $this->user(Role::Sales, ['removed_at' => now(), 'is_active' => false]);
        $this->actingAs($super)->postJson(route('users.active', $gone))->assertNotFound();
    }

    public function test_settings_have_a_tab_for_each_part_of_the_software(): void
    {
        $admin = $this->user(Role::Admin);

        $this->actingAs($admin)->get('/settings/general')->assertOk()->assertSee('Company name')->assertDontSee('maintenance charge');
        $this->actingAs($admin)->get('/settings/sales')->assertOk()->assertSee('Default maintenance charge');
        $this->actingAs($admin)->get('/settings/installs')->assertOk()->assertSee('Districts the full-time team covers')->assertDontSee('incentive');
        $this->actingAs($admin)->get('/settings/feedback')->assertOk()->assertSee('Client rating that earns the incentive')->assertSee('Ask for feedback up to');
        $this->actingAs($admin)->get('/settings/suppliers')->assertOk()->assertSee('Note on every challan');
    }
}
