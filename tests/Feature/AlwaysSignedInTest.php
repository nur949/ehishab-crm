<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AlwaysSignedInTest extends TestCase
{
    use RefreshDatabase;

    private function seller(): User
    {
        $user = new User(['name' => 'Mim', 'email' => 'mim@test.local', 'password' => 'Secret-Pass-2026x']);
        $user->forceFill(['role' => Role::Sales, 'is_active' => true])->save();

        return $user;
    }

    public function test_signing_in_always_remembers_the_device(): void
    {
        $user = $this->seller();
        $this->get('/login')->assertDontSee('Keep me signed in');

        $response = $this->postJson('/login', ['email' => 'mim@test.local', 'password' => 'Secret-Pass-2026x'])->assertOk();

        $recaller = Auth::guard('web')->getRecallerName();
        $response->assertCookie($recaller);
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_a_password_changed_elsewhere_ends_the_remembered_device(): void
    {
        $user = $this->seller();
        $this->postJson('/login', ['email' => 'mim@test.local', 'password' => 'Secret-Pass-2026x'])->assertOk();
        $old = $user->fresh()->remember_token;

        $admin = new User(['name' => 'Boss', 'email' => 'boss@test.local', 'password' => 'Secret-Pass-2026x']);
        $admin->forceFill(['role' => Role::Admin, 'is_active' => true])->save();
        $this->actingAs($admin)->putJson(route('users.update', $user), [
            'name' => 'Mim', 'email' => 'mim@test.local', 'role' => 'sales', 'password' => 'Another-Pass-2026x', 'password_confirmation' => 'Another-Pass-2026x',
        ])->assertOk();

        $this->assertNotSame($old, $user->fresh()->remember_token);
    }
}
