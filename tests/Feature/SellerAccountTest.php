<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerAccountTest extends TestCase
{
    use RefreshDatabase;

    private function seller(string $name): User
    {
        $user = new User(['name' => $name, 'email' => strtolower($name).'@test.local', 'password' => 'Secret123456']);
        $user->forceFill(['role' => Role::Sales, 'is_active' => true])->save();

        return $user;
    }

    private function sale(User $by, string $shop, string $phone, int $price, int $advance, DealStatus $status, ?string $soldOn = null): Deal
    {
        $this->actingAs($by)->post('/deals', [
            'owner_name' => 'Owner of '.$shop, 'business_name' => $shop, 'phone' => $phone,
            'sale_date' => $soldOn ?? today()->toDateString(), 'software_price' => $price, 'advance' => $advance,
            'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();
        $deal = Deal::latest('id')->first();
        $deal->forceFill(['status' => $status, 'installed_at' => $status === DealStatus::Installed ? today() : null])->saveQuietly();

        return $deal;
    }

    public function test_a_salesperson_gets_their_own_month_by_month_report(): void
    {
        $mim = $this->seller('Mim');
        $this->sale($mim, 'Done Shop', '01711111111', 10000, 10000, DealStatus::Installed);
        $this->sale($mim, 'Wait Shop', '01711111112', 8000, 1000, DealStatus::Pending);
        $this->sale($mim, 'Date Shop', '01711111113', 7000, 1000, DealStatus::Scheduled);
        $this->sale($mim, 'Hold Shop', '01711111114', 6000, 1000, DealStatus::OnHold);
        $this->sale($mim, 'Gone Shop', '01711111115', 5000, 0, DealStatus::Cancelled);
        $lastMonth = today()->startOfMonth()->subDays(5);
        $this->sale($mim, 'Old Shop', '01711111116', 4000, 1000, DealStatus::Pending, $lastMonth->toDateString());

        $this->actingAs($mim)->get('/')->assertSee('My sales');
        $this->actingAs($mim)->get(route('sellers.me'))->assertRedirect(route('sellers.show', $mim));

        $this->actingAs($mim)->get(route('sellers.show', $mim))->assertOk()
            ->assertSeeInOrder(['Sales', '5', 'Installed', '1', 'Pending', '1', 'Scheduled', '1', 'On hold', '1', 'Cancelled', '1', 'Due', 'Tk 18,000'])
            ->assertSee('All months: 4 waiting for install, Tk 21,000 still to collect.')
            ->assertSee('Monthly report')
            ->assertSee($lastMonth->format('M Y'))
            ->assertSee('My details')
            ->assertDontSee('Against the team')->assertDontSee('Team average');

        // Another month opens from the report.
        $this->actingAs($mim)->get(route('sellers.show', ['user' => $mim, 'month' => $lastMonth->format('Y-m')]))->assertOk()
            ->assertSee('Old Shop')->assertDontSee('Done Shop');
    }

    public function test_a_salesperson_sees_nobody_elses_work(): void
    {
        $mim = $this->seller('Mim');
        $riya = $this->seller('Riya');
        $mine = $this->sale($mim, 'Mim Shop', '01711111111', 10000, 1000, DealStatus::Pending);
        $hers = $this->sale($riya, 'Riya Shop', '01722222222', 9000, 1000, DealStatus::Pending);

        foreach (['/', '/deals', '/deals?status=pending', '/customers', '/installations', route('sellers.show', $mim), '/notifications'] as $page) {
            $this->actingAs($mim)->get($page)->assertOk()->assertDontSee('Riya Shop');
        }
        $this->actingAs($mim)->get('/deals?q=Riya')->assertOk()->assertDontSee('Riya Shop');
        $this->actingAs($mim)->get('/deals?seller='.$riya->id)->assertOk()->assertSee('Mim Shop')->assertDontSee('Riya Shop');
        $this->actingAs($mim)->get('/deals?export=csv')->assertOk()->assertStreamed();
        $this->assertStringNotContainsString('Riya Shop', $this->actingAs($mim)->get('/deals?export=csv')->streamedContent());
        $this->assertStringContainsString('Mim Shop', $this->actingAs($mim)->get('/deals?export=csv')->streamedContent());

        $this->actingAs($mim)->get(route('deals.show', $mine))->assertOk();
        $this->actingAs($mim)->get(route('deals.show', $hers))->assertForbidden();
        $this->actingAs($mim)->get(route('deals.edit', $hers))->assertForbidden();
        $this->actingAs($mim)->get(route('customers.show', $hers->customer_id))->assertForbidden();
        $this->actingAs($mim)->get(route('sellers.show', $riya))->assertForbidden();
        $this->actingAs($mim)->getJson(route('customers.lookup', ['phone' => '01722222222']))->assertOk()
            ->assertJson(['found' => true, 'visible' => false])->assertJsonMissing(['name' => 'Riya Shop']);

        foreach (['/sales-team', '/reports', '/payments', '/users', '/engineers', '/purchases', '/activity', '/settings'] as $page) {
            $this->actingAs($mim)->get($page)->assertForbidden();
        }

        // The office still gets the comparison.
        $head = new User(['name' => 'Jannat', 'email' => 'j@test.local', 'password' => 'Secret123456']);
        $head->forceFill(['role' => Role::HeadOfSales, 'is_active' => true])->save();
        $this->actingAs($head)->get(route('sellers.show', $mim))->assertOk()->assertSee('Against the team');
    }
}
