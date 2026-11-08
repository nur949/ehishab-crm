<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class QcHardeningTest extends TestCase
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

    private function saleFields(array $extra = []): array
    {
        return $extra + [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678',
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'maintenance_fee' => 500,
            'billing_cycle' => 'monthly', 'branches' => 1,
        ];
    }

    public function test_team_managers_cannot_reach_above_their_own_permissions(): void
    {
        $lead = $this->user(Role::Manager, ['permissions' => ['see_all', 'office', 'team']]);
        $accountant = $this->user(Role::Accountant);
        $sales = $this->user(Role::Sales);

        $this->actingAs($lead)->get(route('users.edit', $accountant))->assertForbidden();
        $this->actingAs($lead)->putJson(route('users.update', $accountant), ['name' => $accountant->name, 'email' => $accountant->email, 'role' => 'sales', 'is_active' => 1, 'password' => 'NewPass!2026x', 'password_confirmation' => 'NewPass!2026x'])->assertForbidden();
        $this->actingAs($lead)->postJson(route('users.store'), ['name' => 'New Admin', 'email' => 'na@test.local', 'role' => 'admin', 'password' => 'NewPass!2026x', 'password_confirmation' => 'NewPass!2026x'])
            ->assertStatus(422)->assertJsonValidationErrors('role');
        $this->actingAs($lead)->get(route('users.edit', $sales))->assertOk();

        $this->assertFalse(Gate::forUser($this->user(Role::Manager, ['permissions' => ['see_all', 'impersonate']]))->allows('impersonate', $accountant));
    }

    public function test_a_removed_account_stays_out(): void
    {
        $admin = $this->user(Role::Admin);
        $gone = $this->user(Role::Sales, ['removed_at' => now(), 'is_active' => false]);

        $this->actingAs($admin)->get(route('users.edit', $gone))->assertNotFound();
        $this->actingAs($admin)->putJson(route('users.update', $gone), ['name' => $gone->name, 'email' => $gone->email, 'role' => 'sales', 'is_active' => 1])->assertNotFound();

        $gone->forceFill(['is_active' => true])->save();
        auth()->logout();
        $this->post('/login', ['email' => $gone->email, 'password' => 'Secret123456']);
        $this->assertGuest();
        $this->actingAs($gone)->get('/')->assertRedirect(route('login'));
    }

    public function test_the_query_string_cannot_carry_payments_or_an_engineer(): void
    {
        $sales = $this->user(Role::Sales);
        $engineer = $this->user(Role::Engineer);
        $this->actingAs($sales)->post('/deals', $this->saleFields())->assertSessionHasNoErrors();
        $deal = Deal::sole();

        $query = http_build_query(['engineer_id' => $engineer->id, 'payments' => ['new1' => ['type' => 'collection', 'amount' => 3000, 'paid_on' => today()->toDateString(), 'method' => 'cash']]]);
        $this->actingAs($sales)->putJson(route('deals.update', $deal).'?'.$query, $this->saleFields(['install_date' => today()->addDays(2)->toDateString()]))->assertOk();

        $deal->refresh();
        $this->assertNull($deal->engineer_id);
        $this->assertFalse($deal->isOffered());
        $this->assertEquals(0, $deal->paid_total);
    }

    public function test_an_overpaid_old_sale_can_still_be_edited(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleFields(['advance' => 10000]))->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $deal->items()->delete();
        $deal->forceFill(['software_price' => 4000])->saveQuietly();
        $deal->refreshTotals();
        $this->assertTrue($deal->fresh()->paid_total > $deal->fresh()->total);

        $this->actingAs($manager)->putJson(route('deals.update', $deal), $this->saleFields(['software_price' => 4000, 'phone' => '01812-345678']))->assertOk();
    }

    public function test_an_engineer_cannot_reopen_a_cancelled_or_installed_job(): void
    {
        $engineer = $this->user(Role::Engineer);
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleFields())->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $deal->forceFill(['engineer_id' => $engineer->id, 'status' => DealStatus::Cancelled])->saveQuietly();

        $this->actingAs($engineer)->putJson(route('deals.status', $deal), ['status' => 'in_progress'])->assertForbidden();
        $deal->forceFill(['status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();
        $this->actingAs($engineer)->putJson(route('deals.status', $deal), ['status' => 'in_progress'])->assertForbidden();
    }

    public function test_installations_survive_a_bad_day_and_show_on_hold_sales(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleFields())->assertSessionHasNoErrors();
        Deal::sole()->forceFill(['status' => DealStatus::OnHold])->saveQuietly();

        foreach (['2026-13-01', '2026-02-31', '0000-00-00', 'junk'] as $day) {
            $this->actingAs($manager)->get('/installations?day='.$day)->assertOk()->assertDontSee('Back to all days');
        }
        $this->actingAs($manager)->get('/installations')->assertOk()->assertSee('Rahim Store');
    }

    public function test_a_used_hold_comes_back_when_the_engineer_declines(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $day = today()->addDays(3)->toDateString();
        $this->actingAs($manager)->postJson(route('holds.store', $engineer), ['day' => $day])->assertOk();

        $this->actingAs($manager)->post('/deals', $this->saleFields())->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => $day, 'engineer_id' => $engineer->id])->assertOk();
        $this->assertSame($deal->id, EngineerHold::sole()->deal_id);

        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'decline', 'reply' => 'Out of town'])->assertOk();
        $this->assertNull(EngineerHold::sole()->deal_id);

        // Used again, then the sale is cancelled: the day is kept again.
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => $day, 'engineer_id' => $engineer->id])->assertOk();
        $this->assertSame($deal->id, EngineerHold::sole()->deal_id);
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'cancelled', 'cancel_reason' => 'Client changed mind'])->assertOk();
        $this->assertNull(EngineerHold::sole()->deal_id);
    }
}
