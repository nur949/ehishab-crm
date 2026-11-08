<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Support\Performance;
use App\Support\Period;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamPerformanceTest extends TestCase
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

    private function sell(User $seller, string $shop, string $phone, array $extra = []): Deal
    {
        $this->actingAs($seller)->postJson('/deals', array_merge([
            'owner_name' => 'Owner of '.$shop, 'business_name' => $shop, 'phone' => $phone,
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'maintenance_fee' => 500,
            'billing_cycle' => 'monthly', 'branches' => 1,
        ], $extra))->assertOk();

        return Deal::whereHas('customer', fn ($q) => $q->where('business_name', $shop))->sole();
    }

    public function test_salespeople_see_their_own_page_and_managers_see_everyone(): void
    {
        $rina = $this->user(Role::Sales, ['name' => 'Rina']);
        $tamim = $this->user(Role::Sales, ['name' => 'Tamim']);
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);

        $this->actingAs($rina)->get(route('sellers.me'))->assertRedirect(route('sellers.show', $rina));
        $this->actingAs($rina)->get(route('sellers.show', $rina))->assertOk()->assertSee('My sales')->assertSee('Performance, '.today()->format('F Y'));
        $this->actingAs($rina)->get(route('sellers.show', $tamim))->assertForbidden();
        $this->actingAs($rina)->get(route('sellers.index'))->assertForbidden();
        $this->actingAs($rina)->get('/')->assertSee(route('sellers.me'), false);

        $this->actingAs($manager)->get(route('sellers.show', $tamim))->assertOk()->assertSee('Tamim');
        $this->actingAs($manager)->get(route('sellers.show', $engineer))->assertNotFound();
        $this->actingAs($manager)->get(route('sellers.index'))->assertOk()->assertSee('Rina')->assertSee('Tamim')->assertSee('Sales team');
    }

    public function test_a_salespersons_month_adds_up(): void
    {
        $rina = $this->user(Role::Sales, ['name' => 'Rina']);
        $tamim = $this->user(Role::Sales, ['name' => 'Tamim']);
        $manager = $this->user(Role::Manager);

        $paid = $this->sell($rina, 'Paid Shop', '01711000001', ['advance' => 2000, 'advance_method' => 'cash']);
        $cancelled = $this->sell($rina, 'Gone Shop', '01711000002', ['software_price' => 5000]);
        $installed = $this->sell($rina, 'Done Shop', '01711000003', ['software_price' => 8000]);
        $this->sell($tamim, 'Other Shop', '01711000004');

        $this->actingAs($manager)->putJson(route('deals.status', $cancelled), ['status' => 'cancelled', 'cancel_reason' => 'Closed'])->assertOk();
        $this->actingAs($manager)->putJson(route('deals.status', $installed), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertOk();

        $stats = Performance::seller($rina, Period::fromRequest(null));
        $this->assertSame(3, $stats['sales']);
        $this->assertSame(1, $stats['cancelled']);
        $this->assertSame(1, $stats['installed']);
        $this->assertSame(1, $stats['open']);
        $this->assertEquals(2000, $stats['collected']);
        // The cancelled sale is counted as a sale but adds no money.
        $this->assertEquals(18000, $stats['value']);
        $this->assertSame(1, $stats['rank']);
        $this->assertSame(2, $stats['sellers']);
        $this->assertEquals(2.0, $stats['team_average']);
        // What is still owed leaves out the cancelled sale.
        $this->assertEquals(8000 + 8000, $stats['due']);

        $this->actingAs($manager)->get(route('sellers.show', $rina))->assertOk()
            ->assertSee('#1 of 2')->assertSee('Paid Shop')->assertSee('Gone Shop')->assertSee('Sales and installs of Rina per month', false);

        $team = Performance::salesTeam(Period::fromRequest(null));
        $this->assertSame(['Rina', 'Tamim'], $team->pluck('user.name')->take(2)->all());
        $this->assertSame(3, $team->first()->sales);
        $this->assertEquals(2000, $team->first()->collected);

        // An install on the last day of a month counts in that month.
        $installed->forceFill(['installed_at' => today()->startOfMonth()->subDay()])->save();
        $this->assertSame(1, Performance::seller($rina, Period::fromRequest(today()->subMonthNoOverflow()->format('Y-m')))['installed']);
    }

    public function test_an_engineers_month_shows_on_time_installs_waiting_and_cost(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer, ['name' => 'Arman']);
        $september = Period::fromRequest('2026-09');

        foreach ([['01711000011', '2026-09-10', '2026-09-10'], ['01711000012', '2026-09-12', '2026-09-15'], ['01711000013', null, '2026-09-20']] as $i => [$phone, $planned, $done]) {
            $deal = $this->sell($manager, 'Shop '.$i, $phone);
            $deal->forceFill(['sale_date' => '2026-09-01', 'install_date' => $planned ?? $done, 'planned_on' => $planned, 'installed_at' => $done, 'status' => DealStatus::Installed, 'engineer_id' => $engineer->id])->save();
        }
        (new ExpenseClaim)->forceFill(['user_id' => $engineer->id, 'spent_on' => '2026-09-15', 'total' => 700, 'approved_amount' => 600, 'status' => 'approved'])->save();
        (new ExpenseClaim)->forceFill(['user_id' => $engineer->id, 'spent_on' => '2026-09-16', 'total' => 900, 'status' => 'submitted'])->save();

        $perf = Performance::engineer($engineer, $september);
        $this->assertSame(3, $perf['installs']);
        $this->assertSame(2, $perf['planned']);
        $this->assertSame(1, $perf['on_time']);
        $this->assertEquals(50, $perf['on_time_rate']);
        $this->assertEquals(14.0, $perf['wait_days']);
        $this->assertEquals(600, $perf['cost']);
        $this->assertEquals(200, $perf['cost_per_install']);

        $trend = collect(Performance::engineerTrend($engineer, $september))->keyBy('key');
        $this->assertSame(3, $trend['2026-09']['installs']);
        $this->assertSame(1, $trend['2026-09']['late']);
        $this->assertEquals(600, $trend['2026-09']['cost']);

        $this->actingAs($manager)->get(route('engineers.show', ['user' => $engineer, 'month' => '2026-09']))->assertOk()
            ->assertSee('Performance, September 2026')->assertSee('50%')->assertSee('14 days');
    }

    public function test_the_team_numbers_hold_up_on_awkward_data(): void
    {
        $manager = $this->user(Role::Manager);
        $rina = $this->user(Role::Sales, ['name' => 'Rina']);
        $tamim = $this->user(Role::Sales, ['name' => 'Tamim']);
        $old = $this->user(Role::Sales, ['name' => 'Old Hand']);
        $month = Period::fromRequest(null);

        // A deleted sale's advance is not money collected.
        $gone = $this->sell($rina, 'Deleted Shop', '01711000061', ['advance' => 3000, 'advance_method' => 'cash']);
        $this->sell($tamim, 'Tamim Shop', '01711000062');
        $this->actingAs($this->user(Role::Admin))->deleteJson(route('deals.destroy', $gone));
        $this->assertSoftDeleted($gone);
        $this->sell($rina, 'Kept Shop', '01711000063');
        $this->assertEquals(0, Performance::seller($rina, $month)['collected']);

        // Rina and Tamim both have one sale: they share first place.
        $this->assertSame(1, Performance::seller($rina, $month)['rank']);
        $this->assertSame(1, Performance::seller($tamim, $month)['rank']);

        // An inactive salesperson whose old sale was paid this month still shows up.
        $earlier = $this->sell($old, 'Old Shop', '01711000064', ['sale_date' => today()->subMonthNoOverflow()->startOfMonth()->toDateString()]);
        $old->forceFill(['is_active' => false])->save();
        $this->actingAs($manager)->postJson(route('deals.payments', $earlier), ['amount' => 5000, 'method' => 'cash', 'paid_on' => today()->toDateString(), 'type' => 'collection'])->assertOk();
        $row = Performance::salesTeam($month)->first(fn ($r) => $r->user->is($old));
        $this->assertNotNull($row);
        $this->assertEquals(5000, $row->collected);

        // A typo that puts the install before the sale never makes a negative wait.
        $engineer = $this->user(Role::Engineer);
        $typo = $this->sell($manager, 'Typo Shop', '01711000065');
        $typo->forceFill(['sale_date' => today()->toDateString(), 'installed_at' => today()->subDays(6), 'install_date' => today()->subDays(6), 'status' => DealStatus::Installed, 'engineer_id' => $engineer->id])->save();
        $wait = Performance::engineer($engineer, Period::fromRequest(today()->subDays(6)->format('Y-m')))['wait_days'];
        $this->assertSame(0.0, (float) $wait);
        // Without a planned day the install does not count for or against the engineer.
        $this->assertNull(Performance::engineer($engineer, Period::fromRequest(today()->subDays(6)->format('Y-m')))['on_time_rate']);

        // Only people who can sell may be recorded as the seller.
        $this->actingAs($manager)->postJson('/deals', [
            'owner_name' => 'X', 'phone' => '01711000066', 'sale_date' => today()->toDateString(), 'software_price' => 1000,
            'billing_cycle' => 'monthly', 'branches' => 1, 'sold_by' => $engineer->id,
        ])->assertStatus(422)->assertJsonValidationErrors('sold_by');
    }
}
