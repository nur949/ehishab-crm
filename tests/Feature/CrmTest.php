<?php

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CrmTest extends TestCase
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

    private function saleData(array $overrides = []): array
    {
        return array_merge([
            'owner_name' => 'Md Rahim',
            'business_name' => 'Rahim Store',
            'phone' => '01712-345678',
            'sale_date' => today()->toDateString(),
            'software_price' => 10000,
            'maintenance_fee' => 500,
            'billing_cycle' => 'monthly',
            'branches' => 1,
            'advance' => 2000,
            'advance_method' => 'bkash',
        ], $overrides);
    }

    public function test_guests_are_sent_to_login_and_inactive_users_cannot_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');

        $this->user(Role::Sales, ['email' => 'off@test.local', 'is_active' => false]);
        $this->post('/login', ['email' => 'off@test.local', 'password' => 'Secret123456'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sales_person_records_a_sale_with_devices_and_advance(): void
    {
        $sales = $this->user(Role::Sales);
        $scanner = Product::create(['name' => 'Barcode Scanner', 'price' => 2500]);

        $response = $this->actingAs($sales)->post('/deals', $this->saleData([
            'sold_by' => 999,
            'items' => [['product_id' => $scanner->id, 'name' => '', 'quantity' => 2, 'unit_price' => 2500]],
        ]));

        $deal = Deal::with('customer', 'items')->sole();
        $response->assertRedirect(route('deals.show', $deal));
        $this->assertSame($sales->id, $deal->sold_by, 'Sales staff always record their own sale.');
        $this->assertSame('01712345678', $deal->customer->phone);
        $this->assertSame('Barcode Scanner', $deal->items->first()->name);
        $this->assertEquals(15000, $deal->total);
        $this->assertEquals(2000, $deal->paid_total);
        $this->assertEquals(13000, $deal->due);
        $this->assertSame('S-'.str_pad($deal->id, 5, '0', STR_PAD_LEFT), $deal->reference);
    }

    public function test_repeat_sale_to_same_phone_reuses_the_client(): void
    {
        $sales = $this->user(Role::Sales);
        $this->actingAs($sales)->post('/deals', $this->saleData());
        $this->actingAs($sales)->post('/deals', $this->saleData(['phone' => '+8801712345678', 'business_name' => '']));

        $this->assertSame(1, Customer::count());
        $this->assertSame('Rahim Store', Customer::first()->business_name, 'A blank field on a repeat sale keeps the stored value.');
        $this->assertSame(2, Deal::count());
    }

    public function test_sales_staff_only_see_their_own_sales(): void
    {
        $alice = $this->user(Role::Sales);
        $bob = $this->user(Role::Sales);
        $this->actingAs($alice)->post('/deals', $this->saleData());
        $deal = Deal::sole();

        $this->actingAs($bob)->get(route('deals.show', $deal))->assertForbidden();
        $this->actingAs($bob)->get(route('customers.show', $deal->customer_id))->assertForbidden();
        $this->actingAs($bob)->get('/deals')->assertDontSee('Rahim Store');
        $this->actingAs($bob)->get('/payments')->assertForbidden();
        $this->actingAs($bob)->get('/users')->assertForbidden();
    }

    public function test_install_pipeline_and_engineer_rights(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $other = $this->user(Role::Engineer);
        $this->actingAs($manager)->post('/deals', $this->saleData());
        $deal = Deal::sole();

        $this->actingAs($manager)->put(route('deals.status', $deal), ['status' => 'scheduled'])->assertSessionHasErrors('install_date');
        $this->actingAs($manager)->put(route('deals.status', $deal), [
            'status' => 'scheduled', 'install_date' => today()->addDay()->toDateString(), 'engineer_id' => $engineer->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame(DealStatus::Scheduled, $deal->fresh()->status);

        // Offered, not theirs yet: the engineer accepts before they can move it.
        $this->actingAs($engineer)->put(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertForbidden();
        $this->actingAs($engineer)->put(route('deals.assignment', $deal), ['decision' => 'accept'])->assertSessionHasNoErrors();

        $this->actingAs($other)->put(route('deals.status', $deal), ['status' => 'installed'])->assertForbidden();
        $this->actingAs($engineer)->put(route('deals.status', $deal), ['status' => 'cancelled', 'cancel_reason' => 'x'])->assertForbidden();
        // The engineer does not submit it alone; here the office does (see FinishByReviewTest for the client's review).
        $this->actingAs($engineer)->put(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertForbidden();
        $this->actingAs($manager)->put(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertSessionHasNoErrors();

        $deal->refresh();
        $this->assertSame(DealStatus::Installed, $deal->status);
        $this->assertNull($deal->next_follow_up_on);
        // Sale recorded, offered, scheduled, accepted, installed.
        $this->assertSame(5, $deal->followUps()->count());
        $this->assertSame(AssignmentStatus::Accepted, $deal->assignment->status);
    }

    public function test_payments_cannot_exceed_due_and_maintenance_is_not_collected(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleData(['advance' => 0]));
        $deal = Deal::sole();

        $this->actingAs($manager)->post(route('deals.payments', $deal), ['type' => 'collection', 'method' => 'cash', 'amount' => 10001, 'paid_on' => today()->toDateString()])
            ->assertSessionHasErrors('amount');
        $this->actingAs($manager)->post(route('deals.payments', $deal), ['type' => 'collection', 'method' => 'cash', 'amount' => 10000, 'paid_on' => today()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertEquals(0, $deal->fresh()->due);

        $this->actingAs($manager)->put(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString()]);
        // Maintenance is agreed on the sale only, never collected here.
        $this->actingAs($manager)->post(route('deals.payments', $deal), ['type' => 'maintenance', 'method' => 'bkash', 'amount' => 1500, 'paid_on' => today()->toDateString()])
            ->assertSessionHasErrors('type');
        $this->actingAs($manager)->get('/maintenance')->assertNotFound();
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertDontSee('value="maintenance"', false);
        $this->actingAs($manager)->get('/')->assertDontSee('Maintenance collected')->assertDontSee('Total maintenance');
        $this->assertEquals(10000, $deal->fresh()->paid_total);
    }

    public function test_notes_are_kept_and_there_is_no_call_list(): void
    {
        $sales = $this->user(Role::Sales);
        $this->actingAs($sales)->post('/deals', $this->saleData(['install_date' => today()->addDays(3)->toDateString()]));
        $deal = Deal::sole();

        $this->actingAs($sales)->post(route('deals.follow-ups', $deal), ['body' => 'Shop decoration not finished'])->assertSessionHasNoErrors();
        $this->assertSame('Shop decoration not finished', $deal->latestFollowUp->body);

        // Calls are not tracked any more: no list, no call date, sale and install dates instead.
        $this->get('/follow-ups')->assertNotFound();
        $this->assertNull($deal->fresh()->next_follow_up_on);
        $this->actingAs($sales)->get('/')->assertDontSee('Calls due')->assertSee('All sales, ')->assertSee('Install '.today()->addDays(3)->format('d M'))
            ->assertSee('Pending install')->assertSee('1</strong> pending install', false)->assertDontSee('Installs due');
        $this->actingAs($sales)->get('/deals')->assertDontSee('Log a call')->assertDontSee('Call again on');
    }

    public function test_nid_number_is_encrypted_at_rest_and_never_echoed(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleData());
        $customer = Customer::sole();

        $this->actingAs($manager)->put(route('customers.update', $customer), [
            'owner_name' => 'Md Rahim', 'phone' => '01712345678', 'nid_number' => '8704375164',
        ])->assertSessionHasNoErrors();

        $this->assertSame('8704375164', $customer->fresh()->nid_number);
        $this->assertStringNotContainsString('8704375164', (string) \DB::table('customers')->value('nid_number'));
        $this->actingAs($manager)->get(route('customers.edit', $customer))->assertDontSee('8704375164');
    }

    public function test_ajax_forms_get_json_back(): void
    {
        $sales = $this->user(Role::Sales);

        $this->actingAs($sales)->postJson('/deals', $this->saleData(['owner_name' => '']))
            ->assertStatus(422)->assertJsonValidationErrors('owner_name');

        $this->actingAs($sales)->postJson('/deals', $this->saleData())
            ->assertOk()->assertJsonPath('redirect', route('deals.show', Deal::sole()));

        $this->actingAs($sales)->postJson(route('deals.follow-ups', Deal::sole()), ['body' => 'Called', 'outcome' => 'reached'])
            ->assertOk()->assertJson(['message' => 'Note saved.', 'redirect' => null]);
    }

    public function test_region_reload_returns_the_page_with_its_region(): void
    {
        $this->actingAs($this->user(Role::Manager))
            ->get('/deals?status=installed', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('data-region="main"', false);
    }

    public function test_phone_lookup_does_not_leak_other_sellers_clients(): void
    {
        $alice = $this->user(Role::Sales);
        $bob = $this->user(Role::Sales);
        $this->actingAs($alice)->post('/deals', $this->saleData());

        $this->actingAs($alice)->getJson('/customers/lookup?phone=01712345678')
            ->assertJson(['found' => true, 'visible' => true, 'name' => 'Rahim Store']);
        $this->actingAs($bob)->getJson('/customers/lookup?phone=01712345678')
            ->assertExactJson(['found' => true, 'visible' => false]);
        $this->actingAs($bob)->getJson('/customers/lookup?phone=01811111111')
            ->assertExactJson(['found' => false]);
    }

    public function test_sales_list_has_inline_status_and_note(): void
    {
        $sales = $this->user(Role::Sales);
        $this->actingAs($sales)->post('/deals', $this->saleData());
        $deal = Deal::sole();
        $this->actingAs($sales)->post(route('deals.follow-ups', $deal), ['body' => 'Will call after Friday prayers'])->assertSessionHasNoErrors();

        $html = $this->actingAs($sales)->get('/deals')->assertOk()
            ->assertSee('Save status')->assertSee('Save note')->assertSee('Will call after Friday prayers')
            // "Update" opens the note popup directly; statuses are only offered from the status chip.
            ->assertSee('data-label="Add a note" @click="openNote"', false)->assertDontSee('Set status')
            ->getContent();
        // Sales staff cannot mark an install done, so the list never offers it to them.
        $this->assertStringNotContainsString('data-status="installed"', $html);

        $this->actingAs($sales)->putJson(route('deals.status', $deal), ['status' => 'on_hold', 'note' => 'Shop closed for renovation'])->assertOk();
        $this->assertSame(DealStatus::OnHold, $deal->fresh()->status);

        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->get('/deals')->assertSee('data-status="installed"', false);
    }

    public function test_sale_page_shows_every_section(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleData());

        // Forms on the left in tabs (Status, Note, Payment, Cost), the sale on the right in tabs (Details, Payments, History, Papers).
        // The Cost tab needs a planned install, so the sale is scheduled first.
        Deal::sole()->forceFill(['status' => DealStatus::Scheduled])->save();
        $html = $this->actingAs($manager)->get(route('deals.show', Deal::sole()))->assertOk()
            ->assertSee('Update this sale')->assertSee('Maintenance charge')->assertDontSee('Next due')
            ->assertSee('Sale date')->assertDontSee('Next call')->assertSee('Update status')
            ->assertSee('Save note')->assertSee('Save payment')->assertSee('Transaction ID or note')
            ->assertSee('Install costs')->assertSee('Send for approval')->assertSee('Papers')
            ->assertSee('WhatsApp')->getContent();
        foreach (['work-status', 'work-note', 'work-payment', 'work-cost', 'info-details', 'info-payments', 'info-history', 'info-papers'] as $tab) {
            $this->assertStringContainsString('id="panel-'.$tab.'"', $html);
        }

        // Sales staff get no Cost tab: install costs are for managers and the engineer.
        $sales = $this->user(Role::Sales);
        $deal = Deal::sole();
        $deal->forceFill(['sold_by' => $sales->id])->save();
        $this->actingAs($sales)->get(route('deals.show', $deal))->assertOk()->assertSee('id="panel-work-note"', false)->assertDontSee('id="panel-work-cost"', false);
    }

    public function test_deleted_sale_leaves_the_money_totals(): void
    {
        $admin = $this->user(Role::Admin);
        $this->actingAs($admin)->post('/deals', $this->saleData(['advance' => 2000]));
        $this->actingAs($admin)->get('/payments')->assertSee('Tk 2,000');

        $this->actingAs($admin)->delete(route('deals.destroy', Deal::sole()));

        $this->actingAs($admin)->get('/payments')->assertDontSee('Tk 2,000')->assertSee('No payments');
        $this->actingAs($admin)->get('/')->assertViewHas('kpis', fn ($k) => $k['collected'] == 0);
    }

    public function test_dashboard_and_reports_render_for_each_role(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleData());

        foreach ([Role::Admin, Role::Manager, Role::Sales, Role::Engineer] as $role) {
            $this->actingAs($this->user($role))->get('/')->assertOk();
        }
        // The account block lives in the avatar menu in the top bar, not at the foot of the sidebar.
        $this->actingAs($manager)->get('/')->assertSee('Account menu, '.$manager->name)->assertSee('Sign out')
            ->assertSee(route('logout'), false)->assertDontSee('side-foot', false);
        $this->actingAs($manager)->get('/reports')->assertOk()->assertSee('Sales by person');
        $this->actingAs($manager)->get('/installations')->assertOk();
    }

    public function test_dashboard_tiles_open_matching_lists(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleData());
        $deal = Deal::sole();

        $this->actingAs($manager)->get('/')->assertOk()
            ->assertSee('Pending install')->assertSee('Ongoing')->assertSee('by status')->assertSee('All sales, ')
            ->assertSee('status=pending', false);

        // The Installed tile counts by install date, so its list must too.
        $deal->forceFill(['status' => DealStatus::Installed, 'installed_at' => now()->subMonthNoOverflow()->startOfMonth()])->save();
        $this->actingAs($manager)->get('/deals?installed='.now()->subMonthNoOverflow()->format('Y-m'))->assertSee($deal->reference)->assertSee('Installed in');
        $this->actingAs($manager)->get('/deals?installed='.now()->format('Y-m'))->assertDontSee($deal->reference);
    }

    public function test_installations_tabs_put_each_install_in_its_place(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $make = function (string $phone, array $fill) use ($manager) {
            $this->actingAs($manager)->post('/deals', $this->saleData(['phone' => $phone, 'business_name' => 'Shop '.$phone]));
            $deal = Deal::latest('id')->first();
            $deal->forceFill($fill)->save();

            return $deal;
        };
        $shops = [
            'today' => $make('01711111101', ['status' => DealStatus::Scheduled, 'install_date' => today(), 'engineer_id' => $engineer->id]),
            'overdue' => $make('01711111102', ['status' => DealStatus::Scheduled, 'install_date' => today()->subDays(2)]),
            'upcoming' => $make('01711111103', ['status' => DealStatus::Scheduled, 'install_date' => today()->addDay()]),
            'pending' => $make('01711111104', []),
            'installed' => $make('01711111105', ['status' => DealStatus::Installed, 'installed_at' => today()]),
        ];

        $html = $this->actingAs($manager)->get('/installations')->assertOk()->getContent();
        $panels = collect(explode('data-panel="', $html))->skip(1)->mapWithKeys(fn ($chunk) => [Str::before($chunk, '"') => $chunk]);
        foreach ($shops as $tab => $deal) {
            $this->assertStringContainsString('Shop '.$deal->customer->phone, $panels[$tab], "{$tab} tab");
        }
        $this->assertStringContainsString('2 days late', $panels['overdue']);
        $this->assertStringContainsString('class="tab-btn is-active" role="tab" id="tab-installs-today"', $html);
        // Who is busy this week, for assigning.
        $this->assertStringContainsString('<strong>1</strong> today', $html);
        $this->assertStringContainsString($engineer->name, $html);
    }

    public function test_status_tabs_show_counts_across_all_months(): void
    {
        $manager = $this->user(Role::Manager);
        $this->actingAs($manager)->post('/deals', $this->saleData());
        $this->actingAs($manager)->post('/deals', $this->saleData(['phone' => '01811111111']));
        Deal::latest('id')->first()->forceFill(['status' => DealStatus::Cancelled])->save();

        $this->actingAs($manager)->get('/deals?status=pending')->assertOk()
            ->assertSee('Pending <span class="count">1</span>', false)
            ->assertSee('Cancelled <span class="count">1</span>', false)
            ->assertSee('All <span class="count">2</span>', false);
    }

    public function test_admins_manage_payments_from_the_sale_form(): void
    {
        $admin = $this->user(Role::Admin);
        $manager = $this->user(Role::Manager);
        $this->actingAs($admin)->post('/deals', $this->saleData(['advance' => 6000, 'advance_method' => 'cash']));
        $deal = Deal::sole();
        $advance = $deal->payments()->sole();
        $this->assertEquals(6000, $deal->fresh()->paid_total);

        $this->actingAs($admin)->get(route('deals.edit', $deal))->assertOk()->assertSee('Payments received')->assertSee('Remove this payment');
        $this->actingAs($manager)->get(route('deals.edit', $deal))->assertOk()->assertDontSee('Payments received');
        $form = function (array $payments) {
            $data = $this->saleData(['payments' => $payments]);
            unset($data['advance'], $data['advance_method']);

            return $data;
        };

        // Lower the advance and add a bKash collection.
        $this->actingAs($admin)->putJson(route('deals.update', $deal), $form([
            $advance->id => ['id' => $advance->id, 'type' => 'advance', 'amount' => 4000, 'method' => 'cash', 'paid_on' => today()->toDateString()],
            'new1' => ['type' => 'collection', 'amount' => 1500, 'method' => 'bkash', 'paid_on' => today()->toDateString(), 'reference' => 'TRX9'],
            'new2' => ['type' => 'collection', 'amount' => '', 'method' => 'cash', 'paid_on' => today()->toDateString()],
        ]))->assertOk();
        $deal->refresh();
        $this->assertEquals(5500, $deal->paid_total);
        $this->assertSame(2, $deal->payments()->count());
        $this->assertTrue($deal->followUps()->where('body', 'like', 'Payments edited.%Changed Tk 6,000 advance%to Tk 4,000 advance%Added Tk 1,500 due collection%')->exists());

        // More than the sale total is refused, and nothing changes.
        $this->actingAs($admin)->putJson(route('deals.update', $deal), $form([
            $advance->id => ['id' => $advance->id, 'type' => 'advance', 'amount' => 9500, 'method' => 'cash', 'paid_on' => today()->toDateString()],
        ]))->assertStatus(422);
        $this->assertEquals(5500, $deal->fresh()->paid_total);

        // Removing the advance leaves the collection; a payment of another sale is not touched.
        $other = $this->user(Role::Sales);
        $this->actingAs($other)->post('/deals', $this->saleData(['phone' => '01712-000999', 'advance' => 1000]));
        $foreign = Deal::where('id', '!=', $deal->id)->sole()->payments()->sole();
        $this->actingAs($admin)->putJson(route('deals.update', $deal), $form([
            $advance->id => ['id' => $advance->id, 'type' => 'advance', 'amount' => 4000, 'method' => 'cash', 'paid_on' => today()->toDateString(), 'remove' => '1'],
            $foreign->id => ['id' => $foreign->id, 'type' => 'advance', 'amount' => 1, 'method' => 'cash', 'paid_on' => today()->toDateString(), 'remove' => '1'],
        ]))->assertOk();
        $this->assertEquals(1500, $deal->fresh()->paid_total);
        $this->assertNotNull($foreign->fresh());

        // A manager's form cannot change money.
        $this->actingAs($manager)->putJson(route('deals.update', $deal), $form([
            'new1' => ['type' => 'collection', 'amount' => 500, 'method' => 'cash', 'paid_on' => today()->toDateString()],
        ]))->assertOk();
        $this->assertEquals(1500, $deal->fresh()->paid_total);
    }

    public function test_sales_staff_cannot_pick_the_engineer_even_with_a_json_body(): void
    {
        $sales = $this->user(Role::Sales);
        $engineer = $this->user(Role::Engineer);
        $this->actingAs($sales)->postJson('/deals', $this->saleData(['install_date' => today()->addDay()->toDateString(), 'engineer_id' => $engineer->id]))->assertOk();
        $deal = Deal::sole();
        $this->assertNull($deal->engineer_id);
        $this->assertFalse($deal->isOffered());

        $this->actingAs($sales)->putJson(route('deals.update', $deal), array_diff_key($this->saleData(['engineer_id' => $engineer->id]), ['advance' => 1, 'advance_method' => 1]))->assertOk();
        $this->assertFalse($deal->fresh()->isOffered());
    }
}
