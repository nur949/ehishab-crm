<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, bool $active = true): User
    {
        static $n = 0;
        $n++;
        $user = new User(['name' => ucfirst($role->value).' '.$n, 'email' => "{$role->value}{$n}@test.local", 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => $active])->save();

        return $user;
    }

    public function test_admin_views_as_engineer_and_comes_back(): void
    {
        $admin = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);

        $this->actingAs($admin)->postJson(route('users.impersonate', $engineer))
            ->assertOk()->assertJsonPath('redirect', route('dashboard'));
        $this->assertAuthenticatedAs($engineer);
        $this->assertSame($admin->id, session('impersonator_id'));
        $this->assertNull($engineer->fresh()->last_login_at, 'Viewing as someone is not their sign in.');

        $this->get('/')->assertOk()->assertSee('Viewing as')->assertSee('Back to '.$admin->name);
        $this->get('/users')->assertForbidden();

        $this->postJson(route('impersonate.stop'))->assertOk();
        $this->assertAuthenticatedAs($admin);
        $this->assertFalse(session()->has('impersonator_id'));
        $this->get('/')->assertDontSee('Viewing as');
    }

    public function test_only_admins_and_never_into_admins_or_inactive_accounts(): void
    {
        $admin = $this->user(Role::Admin);
        $otherAdmin = $this->user(Role::Admin);
        $manager = $this->user(Role::Manager);
        $sales = $this->user(Role::Sales);
        $inactive = $this->user(Role::Engineer, false);

        $this->actingAs($manager)->postJson(route('users.impersonate', $sales))->assertForbidden();
        $this->actingAs($admin)->postJson(route('users.impersonate', $otherAdmin))->assertForbidden();
        $this->actingAs($admin)->postJson(route('users.impersonate', $admin))->assertForbidden();
        $this->actingAs($admin)->postJson(route('users.impersonate', $inactive))->assertForbidden();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_stop_without_an_impersonation_does_nothing(): void
    {
        $sales = $this->user(Role::Sales);

        $this->actingAs($sales)->postJson(route('impersonate.stop'))->assertForbidden();
        $this->assertAuthenticatedAs($sales);
    }

    public function test_team_list_shows_the_button_only_where_allowed(): void
    {
        $admin = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);
        $this->user(Role::Engineer, false);

        $html = $this->actingAs($admin)->get('/users')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'Sign in as</button>'));
        $this->actingAs($admin)->get(route('engineers.show', $engineer))->assertSee('Sign in as '.$engineer->name);
    }
}
