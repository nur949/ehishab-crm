<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\EngineerType;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\User;
use App\Support\Districts;
use App\Support\EngineerPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EngineerPlanningTest extends TestCase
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

    private function saleData(string $shop, string $phone, array $overrides = []): array
    {
        return array_merge([
            'owner_name' => 'Owner of '.$shop, 'business_name' => $shop, 'phone' => $phone,
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'maintenance_fee' => 500,
            'billing_cycle' => 'monthly', 'branches' => 1,
        ], $overrides);
    }

    private function sale(User $manager, string $shop, string $phone, array $overrides = []): Deal
    {
        $this->actingAs($manager)->postJson('/deals', $this->saleData($shop, $phone, $overrides))->assertOk();

        return Deal::whereHas('customer', fn ($q) => $q->where('business_name', $shop))->sole();
    }

    private function schedule(User $manager, Deal $deal, ?User $engineer, string $date)
    {
        return $this->actingAs($manager)->putJson(route('deals.status', $deal), [
            'status' => 'scheduled', 'install_date' => $date, 'engineer_id' => $engineer?->id,
        ]);
    }

    public function test_an_engineer_gets_one_install_a_day(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer, ['name' => 'Arman']);
        $day = today()->addDays(2)->toDateString();
        $first = $this->sale($manager, 'First Shop', '01711000001');
        $second = $this->sale($manager, 'Second Shop', '01711000002');

        $this->schedule($manager, $first, $arman, $day)->assertOk();
        $this->schedule($manager, $second, $arman, $day)->assertStatus(422)
            ->assertJsonValidationErrors('engineer_id')
            ->assertJsonFragment(['engineer_id' => ['Arman already has an install on '.today()->addDays(2)->format('D, d M').': First Shop. Pick another engineer or another date.']]);
        $this->assertNull($second->fresh()->engineer_id);
        $this->assertSame(DealStatus::Pending, $second->fresh()->status);

        // Another day is fine; moving it onto Arman's busy day is not.
        $this->schedule($manager, $second, $arman, today()->addDays(3)->toDateString())->assertOk();
        $this->schedule($manager, $second, $arman, $day)->assertStatus(422)->assertJsonValidationErrors('engineer_id');
        $this->assertSame(today()->addDays(3)->toDateString(), $second->fresh()->install_date->toDateString());

        // Saving the same booking again (a note, say) is not a clash with itself.
        $this->actingAs($manager)->putJson(route('deals.status', $first), [
            'status' => 'scheduled', 'install_date' => $day, 'engineer_id' => $arman->id, 'note' => 'Client asked for the morning',
        ])->assertOk();

        // Cancelling the first install frees the day.
        $this->actingAs($manager)->putJson(route('deals.status', $first), ['status' => 'cancelled', 'cancel_reason' => 'Shop closed'])->assertOk();
        $this->schedule($manager, $second, $arman, $day)->assertOk();
    }

    public function test_a_new_sale_can_be_booked_with_an_engineer_at_entry(): void
    {
        $manager = $this->user(Role::Manager);
        $sales = $this->user(Role::Sales);
        $arman = $this->user(Role::Engineer, ['name' => 'Arman']);
        $day = today()->addDay()->toDateString();

        $booked = $this->sale($manager, 'Booked Shop', '01711000011', ['install_date' => $day, 'engineer_id' => $arman->id]);
        $this->assertSame(DealStatus::Scheduled, $booked->status);
        $this->assertNull($booked->engineer_id);
        $this->assertTrue($booked->isOfferedTo($arman));
        $this->assertStringContainsString('Sale recorded. Install date', $booked->followUps()->pluck('body')->implode(' '));

        // The same engineer on the same day is refused and nothing is saved.
        $this->actingAs($manager)->postJson('/deals', $this->saleData('Late Shop', '01711000012', ['install_date' => $day, 'engineer_id' => $arman->id]))
            ->assertStatus(422)->assertJsonValidationErrors('engineer_id');
        $this->assertSame(1, Deal::count());

        // A date without an engineer is only the client's plan: still pending.
        $planned = $this->sale($sales, 'Planned Shop', '01711000013', ['install_date' => $day]);
        $this->assertSame(DealStatus::Pending, $planned->status);

        // Editing the booked sale without touching the date or engineer still saves.
        $this->actingAs($manager)->putJson(route('deals.update', $booked), $this->saleData('Booked Shop', '01711000011', [
            'install_date' => $day, 'engineer_id' => $arman->id, 'notes' => 'Wants two receipts',
        ]))->assertOk();
    }

    public function test_the_picker_puts_the_right_engineer_first(): void
    {
        $manager = $this->user(Role::Manager);
        $full = $this->user(Role::Engineer, ['name' => 'Full Timer', 'engineer_type' => EngineerType::FullTime]);
        $cumilla = $this->user(Role::Engineer, ['name' => 'Cumilla Freelancer', 'engineer_type' => EngineerType::Freelance, 'service_districts' => ['Cumilla', 'Feni']]);
        $this->user(Role::Engineer, ['name' => 'Khulna Freelancer', 'engineer_type' => EngineerType::Freelance, 'service_districts' => ['Khulna']]);
        $day = today()->addDays(4);
        $ask = fn (array $query) => $this->actingAs($manager)->getJson(route('engineers.suggest', $query))->assertOk()->json();

        // A small install far from Dhaka: the freelancer who works there.
        $small = $ask(['district' => 'Cumilla', 'devices' => 2, 'date' => $day->toDateString()]);
        $this->assertSame('Cumilla Freelancer', $small['engineers'][0]['name']);
        $this->assertSame('Freelancer in Cumilla', $small['engineers'][0]['why']);
        $this->assertTrue($small['engineers'][0]['best']);
        $this->assertStringContainsString('freelancers who work there first', $small['hint']);

        // Many devices: the full-time team travels.
        $big = $ask(['district' => 'Cumilla', 'devices' => 8, 'date' => $day->toDateString()]);
        $this->assertSame('Full Timer', $big['engineers'][0]['name']);
        $this->assertSame('Full-time, big install', $big['engineers'][0]['why']);

        // Dhaka (read from the address): full-time first.
        $dhaka = $ask(['address' => 'House 4, Road 2, Mirpur 10, Dhaka', 'devices' => 1]);
        $this->assertSame('Dhaka', $dhaka['district']);
        $this->assertSame('Full Timer', $dhaka['engineers'][0]['name']);
        $this->assertStringContainsString('Pick the install date', $dhaka['hint']);

        // Busy that day: still listed, last, marked busy.
        $other = $this->sale($manager, 'Other Shop', '01711000021');
        $this->schedule($manager, $other, $cumilla, $day->toDateString())->assertOk();
        $busy = $ask(['district' => 'Cumilla', 'devices' => 2, 'date' => $day->toDateString()]);
        $last = end($busy['engineers']);
        $this->assertSame('Cumilla Freelancer', $last['name']);
        $this->assertTrue($last['busy']);
        // Offered and not answered yet still takes the day.
        $this->assertSame('Offered: Other Shop', $last['why']);
        // The Cumilla freelancer is busy, so the free full-timer becomes the best fit.
        $this->assertSame('Full Timer', $busy['engineers'][0]['name']);
        $this->assertTrue($busy['engineers'][0]['best']);
        $this->assertStringContainsString('The best fit is busy that day', $busy['hint']);

        // Already in Cumilla the day before: one trip covers both, so the full-timer goes first.
        $trip = $this->sale($manager, 'Trip Shop', '01711000022', ['address' => 'Kandirpar, Cumilla']);
        $this->schedule($manager, $trip, $full, $day->copy()->subDay()->toDateString())->assertOk();
        $next = $ask(['district' => 'Cumilla', 'devices' => 2, 'date' => $day->toDateString()]);
        $this->assertSame('Full Timer', $next['engineers'][0]['name']);
        $this->assertSame('In Cumilla on '.$day->copy()->subDay()->format('d M'), $next['engineers'][0]['why']);

        // A saved sale answers from its own client and devices, and never clashes with itself.
        $own = $ask(['deal' => $other->id, 'date' => $day->toDateString()]);
        $mine = collect($own['engineers'])->firstWhere('name', 'Cumilla Freelancer');
        $this->assertFalse($mine['busy']);

        $this->actingAs($this->user(Role::Sales))->getJson(route('engineers.suggest'))->assertForbidden();
    }

    public function test_districts_are_read_the_way_people_write_them(): void
    {
        $this->assertSame('Rajbari', Districts::guess('College Road,Rajbari Sodor,Rajbari'));
        $this->assertSame('Moulvibazar', Districts::guess('airport road, shamshernagar 3223, kamalgong, moulovibazar'));
        $this->assertSame('Cumilla', Districts::guess('নুরু কোম্পানি ভিলা , গুনবতী রোড ,নাঙ্গলকোট ,কুমিল্লা।'));
        $this->assertSame('Narayanganj', Districts::guess('Chashara, Narayangonj'));
        $this->assertSame('Bogura', Districts::guess('Sherpur, Bogura'));
        $this->assertSame('Dhaka', Districts::guess('Baipail, Ashulia, Savar'));
        $this->assertNull(Districts::guess('Fenix Tower, 3rd floor'));
        $this->assertSame("Cox's Bazar", Districts::canonical('coxs bazar'));

        // A division after the district names the division, not the place.
        $this->assertSame('Tangail', Districts::guess('Tangail Sadar, Tangail, Dhaka'));
        $this->assertSame('Moulvibazar', Districts::guess('Sreemangal, Moulvibazar, Sylhet'));
        $this->assertSame('Feni', Districts::guess('Feni Sadar, Feni, Chittagong'));
        $this->assertSame('Dhaka', Districts::guess('Mirpur 10, Dhaka'));
        $this->assertSame('Dhaka', Districts::guess('Comilla Road, Dhaka'));
        $this->assertSame('Dhaka', Districts::guess('Tangail bus stand, Mirpur, Dhaka'));
        // A road or market named after a district is not where the shop is.
        $this->assertSame('Rajshahi', Districts::guess('Talaimari, Natore Road, Rajshahi'));
        $this->assertSame('Dhaka', Districts::guess('Tongi Diversion Road, Moghbazar, Dhaka'));
        $this->assertSame('Chattogram', Districts::guess('Shop 4, Feni Market, Agrabad, Chattogram'));
        $this->assertSame('Rajshahi', Districts::guess('নাটোর রোড, রাজশাহী'));

        // Bangla as people write it.
        $this->assertSame('Chapainawabganj', Districts::guess('ভোলাহাট, চাঁপাই নবাবগঞ্জ'));
        $this->assertSame('Bogura', Districts::guess('শেরপুর, বগুরা'));
        $this->assertSame('Rangamati', Districts::guess('রাঙামাটি সদর'));
        $this->assertSame('Dhaka', Districts::guess('মিরপুর ১০, ঢাকার উত্তর'));
        $this->assertSame(['Dhaka', 'Gazipur', 'Narayanganj', 'Narsingdi', 'Munshiganj', 'Manikganj'], Districts::home());
    }

    public function test_admin_sets_engineer_type_and_districts(): void
    {
        $admin = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);
        $form = fn (array $extra) => array_merge(['name' => $engineer->name, 'email' => $engineer->email, 'role' => 'engineer', 'is_active' => '1'], $extra);

        $this->actingAs($admin)->putJson(route('users.update', $engineer), $form(['engineer_type' => 'freelance', 'service_districts' => ['Cumilla', 'Feni']]))->assertOk();
        $engineer->refresh();
        $this->assertSame(EngineerType::Freelance, $engineer->engineer_type);
        $this->assertSame(['Cumilla', 'Feni'], $engineer->service_districts);
        $this->assertSame('Freelancer · Cumilla, Feni', $engineer->workLabel());

        $this->actingAs($admin)->putJson(route('users.update', $engineer), $form(['engineer_type' => 'freelance', 'service_districts' => ['Atlantis']]))
            ->assertStatus(422)->assertJsonValidationErrors('service_districts.0');

        // Full-time engineers keep no district list; other roles have no engineer type.
        $this->actingAs($admin)->putJson(route('users.update', $engineer), $form(['engineer_type' => 'full_time', 'service_districts' => ['Cumilla']]))->assertOk();
        $this->assertNull($engineer->fresh()->service_districts);
        $this->actingAs($admin)->putJson(route('users.update', $engineer), $form(['role' => 'sales', 'engineer_type' => 'full_time']))->assertOk();
        $this->assertNull($engineer->fresh()->engineer_type);

        $this->actingAs($admin)->get(route('users.edit', $engineer))->assertOk()->assertSee('Districts this freelancer works in');
    }

    public function test_the_office_cannot_double_book_by_starting_an_install(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer, ['name' => 'Arman']);
        $babu = $this->user(Role::Engineer, ['name' => 'Babu']);
        $today = today()->toDateString();
        $first = $this->sale($manager, 'First Shop', '01711000031');
        $second = $this->sale($manager, 'Second Shop', '01711000032');
        $this->schedule($manager, $first, $arman, $today)->assertOk();
        $this->schedule($manager, $second, $babu, $today)->assertOk();

        // Starting the second install with Arman instead of Babu is a new booking.
        $this->actingAs($manager)->putJson(route('deals.status', $second), ['status' => 'in_progress', 'engineer_id' => $arman->id])
            ->assertStatus(422)->assertJsonValidationErrors('engineer_id');
        // Babu starting his own install is never blocked.
        $this->actingAs($manager)->putJson(route('deals.status', $second), ['status' => 'in_progress', 'engineer_id' => $babu->id])->assertOk();
    }

    public function test_work_done_early_frees_the_planned_day_and_past_days_are_not_checked(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer, ['name' => 'Arman']);
        $later = today()->addDays(3)->toDateString();
        $early = $this->sale($manager, 'Early Shop', '01711000041');
        $next = $this->sale($manager, 'Next Shop', '01711000042');
        $this->schedule($manager, $early, $arman, $later)->assertOk();

        // Finished today, so the planned day is free again.
        $this->actingAs($manager)->putJson(route('deals.status', $early), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertOk();
        $this->schedule($manager, $next, $arman, $later)->assertOk();

        // Started early: the day taken is today.
        $start = $this->sale($manager, 'Start Shop', '01711000043');
        $this->schedule($manager, $start, $arman, today()->addDays(5)->toDateString())->assertOk();
        $this->actingAs($manager)->putJson(route('deals.status', $start), ['status' => 'in_progress'])->assertOk();
        $this->assertTrue($start->fresh()->install_date->isToday());

        // A past day is history, not planning.
        $old = $this->sale($manager, 'Old Shop', '01711000044');
        $past = today()->subDays(2)->toDateString();
        $next->forceFill(['install_date' => $past])->save();
        $this->schedule($manager, $old, $arman, $past)->assertOk();
    }

    public function test_sales_staff_do_not_see_another_sellers_client_in_the_clash_message(): void
    {
        $manager = $this->user(Role::Manager);
        $sales = $this->user(Role::Sales);
        $arman = $this->user(Role::Engineer, ['name' => 'Arman']);
        $day = today()->addDays(2)->toDateString();

        $theirs = $this->sale($manager, 'Secret Shop', '01711000051');
        $this->schedule($manager, $theirs, $arman, $day)->assertOk();
        $mine = $this->sale($sales, 'My Shop', '01711000052');
        $this->schedule($manager, $mine, $arman, today()->addDays(4)->toDateString())->assertOk();

        $response = $this->actingAs($sales)->putJson(route('deals.update', $mine), $this->saleData('My Shop', '01711000052', ['install_date' => $day]))
            ->assertStatus(422)->assertJsonValidationErrors('engineer_id');
        $message = $response->json('errors.engineer_id.0');
        $this->assertStringNotContainsString('Secret Shop', $message);
        $this->assertStringContainsString('ask the office', $message);
    }

    public function test_consumables_do_not_make_a_big_install_and_best_fit_follows_who_is_free(): void
    {
        $items = collect([
            (object) ['name' => 'Barcode Scanner', 'quantity' => 1],
            (object) ['name' => 'POS Roll, 8 pcs', 'quantity' => 1],
            (object) ['name' => 'Barcode Sticker', 'quantity' => 3],
            (object) ['name' => 'Receipt Printer', 'quantity' => 1],
        ]);
        $this->assertSame(2, EngineerPlanner::devices($items));

        $manager = $this->user(Role::Manager);
        $this->user(Role::Engineer, ['name' => 'Full Timer', 'engineer_type' => EngineerType::FullTime]);
        $this->user(Role::Engineer, ['name' => 'Cumilla Freelancer', 'engineer_type' => EngineerType::Freelance, 'service_districts' => ['Cumilla']]);

        // Nobody works in Bandarban: the full-timer travels and is the best fit.
        $far = $this->actingAs($manager)->getJson(route('engineers.suggest', ['district' => 'Bandarban', 'devices' => 2, 'date' => today()->addDay()->toDateString()]))->json();
        $this->assertSame('Full Timer', $far['engineers'][0]['name']);
        $this->assertTrue($far['engineers'][0]['best']);
        $this->assertStringContainsString('No freelancer works in Bandarban', $far['hint']);

        // Marking an install done does not ask for a date.
        $done = $this->actingAs($manager)->getJson(route('engineers.suggest', ['district' => 'Cumilla', 'plan' => 0]))->json();
        $this->assertStringNotContainsString('Pick the install date', $done['hint']);
        $this->assertTrue($done['engineers'][0]['signin']);
    }

    public function test_an_install_started_late_holds_today_and_past_days_show_nobody_busy(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer, ['name' => 'Arman']);
        $babu = $this->user(Role::Engineer, ['name' => 'Babu']);
        $late = $this->sale($manager, 'Late Shop', '01711000071');
        $this->schedule($manager, $late, $arman, today()->toDateString())->assertOk();
        $late->forceFill(['install_date' => today()->subDay(), 'planned_on' => today()->subDay()])->save();
        $this->actingAs($manager)->putJson(route('deals.status', $late), ['status' => 'in_progress'])->assertOk();
        $this->assertTrue($late->fresh()->install_date->isYesterday());

        // Arman is on site today, so today is taken.
        $other = $this->sale($manager, 'Other Shop', '01711000072');
        $this->schedule($manager, $other, $arman, today()->toDateString())->assertStatus(422)->assertJsonValidationErrors('engineer_id');
        $today = $this->actingAs($manager)->getJson(route('engineers.suggest', ['date' => today()->toDateString()]))->json('engineers');
        $this->assertTrue(collect($today)->firstWhere('name', 'Arman')['busy']);

        // Babu has an install today too: moving the late one to him is refused.
        $this->schedule($manager, $other, $babu, today()->toDateString())->assertOk();
        $this->actingAs($manager)->putJson(route('deals.status', $late), ['status' => 'in_progress', 'engineer_id' => $babu->id])->assertStatus(422);

        // Yesterday is history: nobody shows busy.
        $past = $this->actingAs($manager)->getJson(route('engineers.suggest', ['date' => today()->subDay()->toDateString()]))->json('engineers');
        $this->assertFalse(collect($past)->contains('busy', true));
    }

    public function test_one_install_today_but_upcoming_days_stay_open(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer, ['name' => 'Arman']);
        $today = $this->sale($manager, 'Today Shop', '01711000081');
        $this->schedule($manager, $today, $arman, today()->toDateString())->assertOk();
        $this->actingAs($arman)->putJson(route('deals.assignment', $today), ['decision' => 'accept'])->assertOk();
        $this->actingAs($arman)->putJson(route('deals.status', $today), ['status' => 'in_progress'])->assertOk();

        // Working today: no second install today, any later day is fine.
        $second = $this->sale($manager, 'Second Shop', '01711000082');
        $this->schedule($manager, $second, $arman, today()->toDateString())->assertStatus(422);
        $this->schedule($manager, $second, $arman, today()->addDay()->toDateString())->assertOk();
        $third = $this->sale($manager, 'Third Shop', '01711000083');
        $this->schedule($manager, $third, $arman, today()->addDays(5)->toDateString())->assertOk();

        // Finished today: he is free again, so another install today is fine.
        $this->actingAs($manager)->putJson(route('deals.status', $today), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertOk();
        $fourth = $this->sale($manager, 'Fourth Shop', '01711000084');
        $this->schedule($manager, $fourth, $arman, today()->toDateString())->assertOk();
        // That one is now today's job: no third.
        $fifth = $this->sale($manager, 'Fifth Shop', '01711000085');
        $this->schedule($manager, $fifth, $arman, today()->toDateString())->assertStatus(422);
    }
}
