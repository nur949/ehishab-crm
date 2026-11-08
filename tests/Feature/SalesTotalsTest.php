<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SalesTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sales_list_adds_up_every_matching_sale(): void
    {
        $manager = new User(['name' => 'Office', 'email' => 'office@test.local', 'password' => 'Secret123456']);
        $manager->forceFill(['role' => Role::Manager, 'is_active' => true])->save();

        foreach ([[10000, 2000], [12000, 12000], [9000, 1000]] as $i => [$price, $advance]) {
            $this->actingAs($manager)->post('/deals', [
                'owner_name' => 'Client '.$i, 'business_name' => 'Shop '.$i, 'phone' => '0171234567'.$i,
                'sale_date' => today()->toDateString(), 'software_price' => $price, 'advance' => $advance,
                'billing_cycle' => 'monthly', 'branches' => 1,
            ])->assertSessionHasNoErrors();
        }
        Deal::where('software_price', 9000)->sole()->forceFill(['status' => DealStatus::Cancelled])->saveQuietly();

        // 30 sales on two pages would still add up the same; here the cancelled one stays out of the money.
        $this->actingAs($manager)->get('/deals')->assertOk()
            ->assertSee('1 cancelled, not in the money')
            ->assertSeeInOrder(['Total value', 'Tk 22,000', 'Paid', 'Tk 14,000', 'Due', 'Tk 8,000']);

        $this->actingAs($manager)->get('/deals?status=cancelled')->assertOk()
            ->assertSeeInOrder(['Total value', 'Tk 9,000', 'Paid', 'Tk 1,000', 'Due', 'Tk 8,000']);
    }

    public function test_engineers_do_not_see_money_on_the_dashboard(): void
    {
        $engineer = new User(['name' => 'Arman', 'email' => 'arman@test.local', 'password' => 'Secret123456']);
        $engineer->forceFill(['role' => Role::Engineer, 'is_active' => true])->save();
        $manager = new User(['name' => 'Office', 'email' => 'office@test.local', 'password' => 'Secret123456']);
        $manager->forceFill(['role' => Role::Manager, 'is_active' => true])->save();

        $this->actingAs($engineer)->get('/')->assertOk()->assertDontSee('money</h2>', false)->assertDontSee('Sale value')->assertDontSee('Collected');
        $this->actingAs($manager)->get('/')->assertOk()->assertSee('Sale value')->assertSee('Collected');
    }

    public function test_the_dashboard_totals_cover_every_month_and_open_their_lists(): void
    {
        $manager = new User(['name' => 'Office', 'email' => 'office@test.local', 'password' => 'Secret123456']);
        $manager->forceFill(['role' => Role::Manager, 'is_active' => true])->save();
        $mim = new User(['name' => 'Mim', 'email' => 'mim@test.local', 'password' => 'Secret123456']);
        $mim->forceFill(['role' => Role::Sales, 'is_active' => true])->save();
        $engineer = new User(['name' => 'Arman', 'email' => 'arman@test.local', 'password' => 'Secret123456']);
        $engineer->forceFill(['role' => Role::Engineer, 'is_active' => true])->save();

        $sale = function (User $by, int $i, int $price, int $advance, DealStatus $status, ?string $on = null) {
            $this->actingAs($by)->post('/deals', [
                'owner_name' => 'Client '.$i, 'business_name' => 'Shop '.$i, 'phone' => '0171234567'.$i,
                'sale_date' => $on ?? today()->toDateString(), 'software_price' => $price, 'advance' => $advance,
                'billing_cycle' => 'monthly', 'branches' => 1,
            ])->assertSessionHasNoErrors();
            Deal::latest('id')->first()->forceFill(['status' => $status])->saveQuietly();
        };
        $lastYear = today()->subYear()->toDateString();
        $sale($manager, 1, 10000, 10000, DealStatus::Installed, $lastYear);
        $sale($manager, 2, 8000, 3000, DealStatus::Pending, $lastYear);
        $sale($manager, 3, 7000, 1000, DealStatus::OnHold);
        $sale($manager, 4, 6000, 0, DealStatus::Cancelled);
        $sale($mim, 5, 5000, 1000, DealStatus::Scheduled);

        $this->actingAs($manager)->get('/')->assertOk()
            ->assertSee('All months: totals')
            ->assertSeeInOrder(['Total sales', '5', 'Total installed', '1', 'Waiting for install', '3', 'Total pending', '1', 'Total scheduled', '1', 'Installing now', '0', 'Total on hold', '1', 'Total cancelled', '1'])
            ->assertSeeInOrder(['Total sale value', 'Tk 30,000', 'Total collected', 'Tk 15,000', 'Total due', 'Tk 15,000'])
            ->assertSee('status=installed', false)->assertSee('status=on_hold', false)->assertSee('status=cancelled', false)->assertSee('due=1', false);

        // A card and the list it opens tell the same story.
        $this->actingAs($manager)->get('/deals')->assertSeeInOrder(['Total value', 'Tk 30,000', 'Paid', 'Tk 15,000', 'Due', 'Tk 15,000']);

        // Salespeople total only their own; engineers get counts but no money.
        $this->actingAs($mim)->get('/')->assertSeeInOrder(['Total sales', '1', 'Total scheduled', '1'])->assertSeeInOrder(['Total sale value', 'Tk 5,000', 'Total due', 'Tk 4,000']);
        $this->actingAs($engineer)->get('/')->assertOk()->assertSee('Total sales')->assertDontSee('Total sale value')->assertDontSee('Total due');
    }

    public function test_the_month_report_cards_come_first_on_the_dashboard_and_reports(): void
    {
        $admin = new User(['name' => 'Boss', 'email' => 'boss@test.local', 'password' => 'Secret123456']);
        $admin->forceFill(['role' => Role::Admin, 'is_active' => true])->save();
        foreach ([[10000, 2000, DealStatus::Pending], [8000, 8000, DealStatus::OnHold], [6000, 0, DealStatus::Cancelled]] as $i => [$price, $advance, $status]) {
            $this->actingAs($admin)->post('/deals', [
                'owner_name' => 'Client '.$i, 'business_name' => 'Shop '.$i, 'phone' => '0171234567'.$i,
                'sale_date' => today()->toDateString(), 'software_price' => $price, 'advance' => $advance,
                'billing_cycle' => 'monthly', 'branches' => 1,
            ])->assertSessionHasNoErrors();
            Deal::latest('id')->first()->forceFill(['status' => $status])->saveQuietly();
        }

        $order = ['report</h2>', 'Sales', '3', 'Installed', '0', 'Cancelled', '1', 'Due', 'Tk 8,000', 'Pending install', '1', 'On hold', '1'];
        foreach (['/', '/reports'] as $page) {
            $html = $this->actingAs($admin)->get($page)->assertOk()->assertSeeInOrder($order, false)->getContent();
            $this->assertStringContainsString('status=on_hold', $html);
            $this->assertStringContainsString('due=1', $html);
        }
        // On the dashboard the cards come before the lists and the all months totals.
        $this->actingAs($admin)->get('/')->assertSeeInOrder(['report</h2>', 'Pending install, ', 'All months: totals'], false);
    }

    public function test_the_maintenance_charge_is_added_by_itself_on_a_new_sale(): void
    {
        $manager = new User(['name' => 'Office', 'email' => 'office@test.local', 'password' => 'Secret123456']);
        $manager->forceFill(['role' => Role::Manager, 'is_active' => true])->save();
        Setting::updateOrCreate(['key' => 'default_maintenance_fee'], ['value' => '700']);
        Cache::forget('site_settings');
        $sale = fn (array $extra) => $extra + ['owner_name' => 'Client', 'business_name' => 'Shop', 'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1];

        $this->actingAs($manager)->get('/deals/create')->assertSee('name="maintenance_fee" value="700"', false);

        $this->actingAs($manager)->post('/deals', $sale(['phone' => '01712345671']))->assertSessionHasNoErrors();
        $this->assertEquals(700, Deal::latest('id')->first()->maintenance_fee);

        $this->actingAs($manager)->post('/deals', $sale(['phone' => '01712345672', 'maintenance_fee' => 300]))->assertSessionHasNoErrors();
        $this->assertEquals(300, Deal::latest('id')->first()->maintenance_fee);

        $this->actingAs($manager)->post('/deals', $sale(['phone' => '01712345673', 'maintenance_fee' => 0]))->assertSessionHasNoErrors();
        $this->assertEquals(0, Deal::latest('id')->first()->maintenance_fee);
    }
}
