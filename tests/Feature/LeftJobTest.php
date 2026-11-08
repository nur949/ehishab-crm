<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeftJobTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, string $name): User
    {
        $user = new User(['name' => $name, 'email' => strtolower($name).'@test.local', 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function fields(User $user, string $status): array
    {
        return ['name' => $user->name, 'email' => $user->email, 'role' => $user->role->value, 'is_active' => 1, 'job_status' => $status];
    }

    private function sale(array $extra = []): array
    {
        return $extra + ['owner_name' => 'Client', 'business_name' => 'Rahim Store', 'phone' => '01712345678', 'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1];
    }

    public function test_someone_who_left_cannot_be_picked_anywhere_but_keeps_their_past_work(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $mim = $this->user(Role::Sales, 'Mim');
        $arman = $this->user(Role::Engineer, 'Arman');

        $this->actingAs($admin)->post('/deals', $this->sale(['sold_by' => $mim->id]))->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $deal->forceFill(['engineer_id' => $arman->id, 'status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();

        $this->actingAs($admin)->putJson(route('users.update', $mim), $this->fields($mim, 'left'))->assertOk();
        $this->actingAs($admin)->putJson(route('users.update', $arman), $this->fields($arman, 'left'))->assertOk();
        $this->assertSame(today()->toDateString(), $mim->fresh()->left_on->toDateString());
        $this->assertFalse($mim->fresh()->is_active);

        // Gone from every list that hands out work.
        $this->assertNotContains($mim->id, User::query()->sellers()->pluck('id')->all());
        $this->assertNotContains($arman->id, User::query()->engineers()->pluck('id')->all());
        $this->actingAs($admin)->get('/deals/create')->assertOk()->assertDontSee('>Mim<', false)->assertDontSee('Arman');
        $this->actingAs($admin)->get('/engineers')->assertDontSee('Arman');
        $this->actingAs($admin)->get(route('engineers.suggest'))->assertOk()->assertDontSee('Arman');

        // A new sale or an install cannot name them, whatever is posted.
        $this->actingAs($admin)->postJson('/deals', $this->sale(['phone' => '01712345679', 'sold_by' => $mim->id]))->assertStatus(422)->assertJsonValidationErrors('sold_by');
        $this->actingAs($admin)->postJson('/deals', $this->sale(['phone' => '01712345670', 'engineer_id' => $arman->id]))->assertStatus(422)->assertJsonValidationErrors('engineer_id');

        // Their old sale still shows them, and saving it does not lose them.
        $this->actingAs($admin)->get(route('deals.show', $deal))->assertSee('Mim')->assertSee('Arman');
        $this->actingAs($admin)->get(route('deals.edit', $deal))->assertSee('Mim')->assertSee('Arman');
        $this->actingAs($admin)->putJson(route('deals.update', $deal), $this->sale(['sold_by' => $mim->id, 'engineer_id' => $arman->id]))->assertOk();
        $this->assertSame($mim->id, $deal->fresh()->sold_by);

        // Still on the Team page, marked; no sign in.
        $this->actingAs($admin)->get('/users')->assertSee('Mim')->assertSee('Left '.today()->format('d M Y'));
        auth()->logout();
        $this->post('/login', ['email' => $mim->email, 'password' => 'Secret123456']);
        $this->assertGuest();

        // Back at work: pickable again.
        $this->actingAs($admin)->putJson(route('users.update', $mim), $this->fields($mim, 'working'))->assertOk();
        $this->assertNull($mim->fresh()->left_on);
        $this->assertContains($mim->id, User::query()->sellers()->pluck('id')->all());
    }

    public function test_open_work_has_to_go_first_and_the_right_people_mark_it(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $arman = $this->user(Role::Engineer, 'Arman');
        $mim = $this->user(Role::Sales, 'Mim');
        $head = $this->user(Role::HeadOfSales, 'Jannat');

        $this->actingAs($admin)->post('/deals', $this->sale())->assertSessionHasNoErrors();
        Deal::sole()->forceFill(['engineer_id' => $arman->id, 'status' => DealStatus::Scheduled, 'install_date' => today()->addDay()])->saveQuietly();
        $this->actingAs($admin)->putJson(route('users.update', $arman), $this->fields($arman, 'left'))->assertStatus(422);
        $this->assertNull($arman->fresh()->left_on);

        $this->actingAs($head)->putJson(route('users.update', $mim), $this->fields($mim, 'left'))->assertOk();
        $this->assertNotNull($mim->fresh()->left_on);
        $this->actingAs($head)->putJson(route('users.update', $arman), $this->fields($arman, 'left'))->assertForbidden();
        $this->actingAs($admin)->putJson(route('users.update', $admin), $this->fields($admin, 'left'))->assertStatus(422);

        // The superadmin's switch cannot bring back someone who left.
        $super = $this->user(Role::Admin, 'Nur');
        $super->forceFill(['is_superadmin' => true])->save();
        $this->actingAs($super)->postJson(route('users.active', $mim))->assertStatus(422);
        $this->assertFalse($mim->fresh()->is_active);
    }
}
