<?php

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\InstallAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EngineerAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, array $extra = []): User
    {
        static $n = 0;
        $n++;

        $user = new User(['name' => ucfirst($role->value).' '.$n, 'email' => "{$role->value}{$n}@test.local", 'password' => 'Secret123456', 'phone' => '0171100000'.($n % 10)]);
        $user->forceFill($extra + ['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function sale(User $manager): Deal
    {
        $this->actingAs($manager)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678',
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'maintenance_fee' => 500,
            'billing_cycle' => 'monthly', 'branches' => 1,
        ]);

        return Deal::sole();
    }

    private function schedule(User $manager, Deal $deal, User $engineer): void
    {
        $this->actingAs($manager)->putJson(route('deals.status', $deal), [
            'status' => 'scheduled', 'install_date' => today()->addDay()->toDateString(), 'engineer_id' => $engineer->id,
        ])->assertOk();
    }

    public function test_engineer_accepts_an_install_given_to_them(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $this->schedule($manager, $deal, $engineer);

        // Offered, not assigned: the sale has no engineer until they accept.
        $deal->refresh();
        $this->assertNull($deal->engineer_id);
        $this->assertTrue($deal->awaitsEngineer());
        $this->assertTrue($deal->isOfferedTo($engineer));

        // The engineer sees it waiting, with a badge, and nobody else can answer for them.
        $this->actingAs($engineer)->get(route('engineers.me'))->assertRedirect(route('engineers.show', $engineer));
        $this->actingAs($engineer)->get(route('engineers.show', $engineer))->assertOk()->assertSee('New installs for you')->assertSee('Rahim Store');
        $this->actingAs($engineer)->get('/')->assertSee('new install to accept');
        $this->actingAs($this->user(Role::Engineer))->putJson(route('deals.assignment', $deal), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->user(Role::Sales))->putJson(route('deals.assignment', $deal), ['decision' => 'accept'])->assertForbidden();

        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'accept'])->assertOk();
        $this->assertSame($engineer->id, $deal->fresh()->engineer_id);

        $assignment = InstallAssignment::sole();
        $this->assertSame(AssignmentStatus::Accepted, $assignment->status);
        $this->assertNotNull($assignment->responded_at);
        $this->assertFalse($deal->fresh()->awaitsEngineer());
        $this->assertTrue($deal->followUps()->where('body', 'like', '%accepted the install%')->exists());
        // Answering twice is refused.
        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'decline', 'reply' => 'x'])->assertForbidden();
    }

    public function test_declining_needs_a_reason_and_frees_the_install(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $this->schedule($manager, $deal, $engineer);

        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'decline'])->assertStatus(422)->assertJsonValidationErrors('reply');
        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'decline', 'reply' => 'Booked in Rajshahi that day'])->assertOk();

        $deal->refresh();
        $this->assertNull($deal->engineer_id);
        $this->assertSame(AssignmentStatus::Declined, $deal->assignment->status);
        $this->assertSame('Booked in Rajshahi that day', $deal->assignment->reply);
        $this->assertSame(DealStatus::Scheduled, $deal->status);

        $this->actingAs($manager)->get('/installations')->assertSee('Declined, needs an engineer')->assertSee('Booked in Rajshahi that day');
        $this->actingAs($manager)->get('/')->assertSee('declined, needs an engineer');
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('needs an engineer')->assertSee('Engineers on this install');
    }

    public function test_reassigning_takes_the_first_engineer_off(): void
    {
        $manager = $this->user(Role::Manager);
        $first = $this->user(Role::Engineer);
        $second = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $this->schedule($manager, $deal, $first);
        $this->schedule($manager, $deal, $second);

        $this->assertSame([AssignmentStatus::Withdrawn, AssignmentStatus::Pending], InstallAssignment::orderBy('id')->pluck('status')->all());
        $this->actingAs($first)->putJson(route('deals.assignment', $deal), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($second)->putJson(route('deals.assignment', $deal), ['decision' => 'accept'])->assertOk();
    }

    public function test_the_office_records_a_yes_given_on_the_phone(): void
    {
        $manager = $this->user(Role::Manager);
        $deal = $this->sale($manager);

        // An engineer without a sign in waits like anyone else; the office records their answer.
        $offline = $this->user(Role::Engineer, ['is_active' => false]);
        $this->schedule($manager, $deal, $offline);
        $this->assertSame(AssignmentStatus::Pending, $deal->fresh()->assignment->status);
        $this->assertNull($deal->fresh()->engineer_id);
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('Waiting for '.$offline->name.' to accept')->assertSee('Accepted on phone');
        // A page that still shows someone else cannot answer for the engineer offered now.
        $this->actingAs($manager)->putJson(route('deals.assignment', $deal), ['decision' => 'accept', 'engineer' => $manager->id])->assertStatus(422);
        $this->actingAs($manager)->putJson(route('deals.assignment', $deal), ['decision' => 'accept', 'engineer' => $offline->id])->assertOk()->assertJsonPath('message', "Saved. The install is {$offline->name}'s now.");
        $this->assertSame($offline->id, $deal->fresh()->engineer_id);
        $this->assertTrue($deal->followUps()->where('body', 'like', '%on the phone: they accepted%')->exists());
    }

    public function test_no_answer_is_needed_when_nobody_can_be_asked(): void
    {
        $manager = $this->user(Role::Manager);
        $deal = $this->sale($manager);

        // A manager doing the install.
        $this->schedule($manager, $deal, $this->user(Role::Manager));
        $this->assertSame(AssignmentStatus::Accepted, $deal->fresh()->assignment->status);

        // Recording an install that already happened.
        $engineer = $this->user(Role::Engineer);
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString(), 'engineer_id' => $engineer->id])->assertOk();
        $this->assertSame(AssignmentStatus::Accepted, $deal->fresh()->assignment->status);
    }

    public function test_an_offered_engineer_accepts_before_starting(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $this->schedule($manager, $deal, $engineer);

        $this->actingAs($engineer)->putJson(route('deals.status', $deal), ['status' => 'in_progress'])->assertForbidden();
        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'accept'])->assertOk();
        $this->actingAs($engineer)->putJson(route('deals.status', $deal), ['status' => 'in_progress'])->assertOk();

        $this->assertSame(AssignmentStatus::Accepted, $deal->fresh()->assignment->status);
        $this->assertSame(DealStatus::InProgress, $deal->fresh()->status);
    }

    public function test_notices_reach_the_engineer_and_the_office_and_stay(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer);
        $babu = $this->user(Role::Engineer);
        $deal = $this->sale($manager);

        $this->schedule($manager, $deal, $arman);
        $offer = $arman->notifications()->sole();
        $this->assertSame('offered', $offer->data['kind']);
        $this->assertStringContainsString('New install for you', $offer->data['title']);
        $this->assertSame(0, $manager->notifications()->count(), 'Nobody is told about what they did themselves.');

        // The bell shows the unread count; opening the notice goes to the sale and marks it read.
        $this->actingAs($arman)->get('/')->assertSee('Notifications, 1 unread');
        $this->actingAs($arman)->get(route('notifications.index'))->assertOk()->assertSee('New install for you')->assertSee('Mark all as read');
        $this->actingAs($arman)->get(route('notifications.open', $offer->id))->assertRedirect(route('deals.show', $deal));
        $this->assertNotNull($offer->fresh()->read_at);
        $this->actingAs($babu)->get(route('notifications.open', $offer->id))->assertNotFound();

        // Given to Babu instead: Arman is told it was taken back, Babu gets the offer.
        $this->schedule($manager, $deal, $babu);
        $this->assertContains('withdrawn', $arman->notifications()->get()->pluck('data.kind')->all());
        $this->actingAs($babu)->putJson(route('deals.assignment', $deal), ['decision' => 'decline', 'reply' => 'Out of town'])->assertOk();
        $answer = $manager->notifications()->sole();
        $this->assertSame('declined', $answer->data['kind']);
        $this->assertSame('Out of town', $answer->data['body']);

        // Read notices stay in the list.
        $this->actingAs($manager)->postJson(route('notifications.read'))->assertOk();
        $this->assertSame(0, $manager->unreadNotifications()->count());
        $this->actingAs($manager)->get(route('notifications.index'))->assertSee('declined')->assertDontSee('Mark all as read');
    }

    public function test_sale_form_assignment_and_engineer_list_columns(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);

        $this->actingAs($manager)->get(route('deals.edit', $deal))->assertSee('>'.$engineer->name.'</option>', false);
        $this->actingAs($manager)->put(route('deals.update', $deal), [
            'owner_name' => 'Md Rahim', 'phone' => '01712-345678', 'sale_date' => today()->toDateString(), 'software_price' => 10000,
            'maintenance_fee' => 500, 'billing_cycle' => 'monthly', 'branches' => 1, 'sold_by' => $manager->id, 'engineer_id' => $engineer->id,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($deal->fresh()->awaitsEngineer());
        $this->actingAs($manager)->get('/deals')->assertSee('waiting');
        $this->actingAs($manager)->get('/engineers')->assertOk()->assertSee('Waiting to accept');
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('Send to '.$engineer->name)->assertSee('Send install details');
    }

    public function test_install_details_message_for_whatsapp(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $deal->customer->forceFill(['address' => 'Kalampur bus stand, Dhamrai', 'district' => 'Dhaka', 'nid_number' => '8704375164'])->save();
        $deal->items()->create(['name' => 'Barcode Sticker', 'quantity' => 5, 'unit_price' => 200, 'line_total' => 1000]);
        $deal->refreshTotals();
        $this->schedule($manager, $deal, $engineer);

        $deal = Deal::with(['customer', 'items', 'engineer', 'assignment.engineer'])->find($deal->id);
        $text = $deal->jobMessage();

        $this->assertStringStartsWith('*Installation job '.$deal->reference.'*', $text);
        foreach (['*Client*', '*Devices*', '- Barcode Sticker x5', '*Papers*', 'NID: received', '*Collect on site: Tk 11,000*', 'Engineer: '.$engineer->name, 'Map: https://maps.google.com/?q=', route('deals.show', $deal)] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertStringNotContainsString('8704375164', $text, 'The NID number itself is never sent.');
        $this->assertStringContainsString('<strong>Client</strong>', $deal->jobMessageHtml());

        $this->actingAs($manager)->get('/installations')->assertSee('wa.me/88'.preg_replace('/\D/', '', $engineer->phone).'?text=', false);
    }

    public function test_costs_only_for_planned_running_or_recent_installs(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $deal->forceFill(['engineer_id' => $engineer->id])->save();
        $claim = ['user_id' => $engineer->id, 'deal_id' => $deal->id, 'spent_on' => today()->toDateString(), 'items' => [['category' => 'transport', 'amount' => 300]]];

        // Still pending: no Cost tab and the request is refused.
        $this->actingAs($engineer)->get(route('deals.show', $deal))->assertDontSee('id="panel-work-cost"', false);
        $this->actingAs($engineer)->postJson(route('expenses.store'), $claim)->assertStatus(422)->assertJsonValidationErrors('deal_id');

        $deal->forceFill(['status' => DealStatus::Scheduled])->save();
        $this->actingAs($engineer)->get(route('deals.show', $deal))->assertSee('id="panel-work-cost"', false);
        $this->actingAs($engineer)->postJson(route('expenses.store'), $claim)->assertOk();

        $deal->forceFill(['status' => DealStatus::Installed, 'installed_at' => today()->subDays(61)])->save();
        $this->actingAs($engineer)->postJson(route('expenses.store'), $claim)->assertStatus(422);
    }

    public function test_cancelling_takes_back_the_offer(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $this->schedule($manager, $deal, $engineer);

        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'cancelled', 'cancel_reason' => 'Shop closed'])->assertOk();
        $this->assertSame(AssignmentStatus::Withdrawn, $deal->fresh()->assignment->status);
        $this->assertContains('withdrawn', $engineer->notifications()->get()->pluck('data.kind')->all());
        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'accept'])->assertForbidden();
        $this->assertNull($deal->fresh()->engineer_id);
    }

    public function test_changing_the_date_keeps_the_offer_and_deleting_the_sale_takes_it_back(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $this->schedule($manager, $deal, $engineer);

        // The popup sends the offered engineer back with the new date: the offer stays, and they hear the new day.
        $this->actingAs($manager)->putJson(route('deals.status', $deal), [
            'status' => 'scheduled', 'install_date' => today()->addDays(3)->toDateString(), 'engineer_id' => $engineer->id,
        ])->assertOk();
        $this->assertTrue($deal->fresh()->isOfferedTo($engineer));
        $this->assertSame(2, $engineer->notifications()->count());
        $this->assertTrue($engineer->notifications()->get()->contains(fn ($n) => str_contains($n->data['title'], 'moved to '.today()->addDays(3)->format('D, d M'))));
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('<option value="'.$engineer->id.'" selected', false);

        // Declining sends the engineer back to their own list.
        $this->actingAs($engineer)->putJson(route('deals.assignment', $deal), ['decision' => 'decline', 'reply' => 'Busy'])
            ->assertOk()->assertJsonPath('redirect', route('engineers.me'));

        $this->schedule($manager, $deal, $engineer);
        $this->actingAs($this->user(Role::Admin))->deleteJson(route('deals.destroy', $deal))->assertOk();
        $this->assertSame(AssignmentStatus::Withdrawn, InstallAssignment::latest('id')->first()->status);
        $this->actingAs($engineer)->get('/')->assertDontSee('new install to accept');
    }

    public function test_an_engineer_given_on_the_edit_form_puts_the_install_on_the_schedule(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $tomorrow = today()->addDay()->toDateString();

        $this->actingAs($manager)->put(route('deals.update', $deal), [
            'owner_name' => 'Md Rahim', 'phone' => '01712-345678', 'sale_date' => today()->toDateString(), 'software_price' => 10000,
            'maintenance_fee' => 500, 'billing_cycle' => 'monthly', 'branches' => 1, 'sold_by' => $manager->id,
            'engineer_id' => $engineer->id, 'install_date' => $tomorrow,
        ])->assertSessionHasNoErrors();

        $this->assertSame(DealStatus::Scheduled, $deal->fresh()->status);
        $html = $this->actingAs($manager)->get('/installations')->getContent();
        $upcoming = collect(explode('data-panel="', $html))->first(fn ($p) => str_starts_with($p, 'upcoming'));
        $this->assertStringContainsString('Rahim Store', $upcoming);
        $assigned = collect(explode('data-panel="', $html))->first(fn ($p) => str_starts_with($p, 'assigned'));
        $this->assertStringContainsString('Rahim Store', $assigned);
    }

    public function test_a_pending_sale_with_the_clients_date_shows_on_that_day(): void
    {
        $manager = $this->user(Role::Manager);
        $deal = $this->sale($manager);
        $deal->forceFill(['install_date' => today()->addDay()])->save();

        $html = $this->actingAs($manager)->get('/installations')->getContent();
        // A pending sale lives on the Pending tab, with its date on the card; tomorrow's strip day counts it.
        $pending = collect(explode('data-panel="', $html))->first(fn ($p) => str_starts_with($p, 'pending'));
        $this->assertStringContainsString('Rahim Store', $pending);
        $this->assertStringContainsString('1 job', $html);
    }

    public function test_cancelled_installs_have_their_own_tab_with_the_reason(): void
    {
        $manager = $this->user(Role::Manager);
        $deal = $this->sale($manager);
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'cancelled', 'cancel_reason' => 'Too many owners'])->assertOk();

        $html = $this->actingAs($manager)->get('/installations')->getContent();
        $panel = collect(explode('data-panel="', $html))->first(fn ($p) => str_starts_with($p, 'cancelled'));
        $this->assertStringContainsString('Rahim Store', $panel);
        $this->assertStringContainsString('Cancelled: Too many owners', $panel);
    }

    public function test_the_office_keeps_an_engineers_day_before_the_client_is_known(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer);
        $sales = $this->user(Role::Sales);
        $day = today()->addDays(3);

        $this->actingAs($sales)->postJson(route('holds.store', $arman), ['day' => $day->toDateString()])->assertForbidden();
        $this->actingAs($manager)->postJson(route('holds.store', $arman), ['day' => $day->toDateString(), 'note' => 'Rajshahi client'])->assertOk();
        $this->actingAs($manager)->postJson(route('holds.store', $arman), ['day' => $day->toDateString()])->assertStatus(422)->assertJsonValidationErrors('day');
        $this->assertSame('held', $arman->notifications()->sole()->data['kind']);

        // It shows on his page, on Installations and in the picker.
        $this->actingAs($arman)->get(route('engineers.show', $arman))->assertSee('Days kept for you')->assertSee('Rajshahi client');
        $this->actingAs($manager)->get('/installations')->assertSee('Days kept')->assertSee($arman->name);
        $row = collect($this->actingAs($manager)->getJson(route('engineers.suggest', ['date' => $day->toDateString()]))->json('engineers'))->firstWhere('id', $arman->id);
        $this->assertTrue($row['held']);
        $this->assertSame('Held for this day: Rajshahi client', $row['why']);

        // The client is decided: the install on that day uses the hold.
        $deal = $this->sale($manager);
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => $day->toDateString(), 'engineer_id' => $arman->id])->assertOk();
        $this->assertSame($deal->id, EngineerHold::sole()->deal_id);
        $this->actingAs($manager)->get('/installations')->assertDontSee('Days kept');

        // A day he already works cannot be kept; a kept day can be freed.
        $this->actingAs($manager)->postJson(route('holds.store', $arman), ['day' => $day->toDateString()])->assertStatus(422);
        $this->actingAs($manager)->postJson(route('holds.store', $arman), ['day' => $day->copy()->addDay()->toDateString()])->assertOk();
        $hold = EngineerHold::whereNull('deal_id')->sole();
        $this->actingAs($manager)->deleteJson(route('holds.destroy', $hold))->assertOk();
        $this->assertSame(1, EngineerHold::count());
    }

    public function test_installations_can_show_one_day_with_free_engineers(): void
    {
        $manager = $this->user(Role::Manager);
        $arman = $this->user(Role::Engineer);
        $babu = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $day = today()->addDays(2);
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => $day->toDateString(), 'engineer_id' => $arman->id])->assertOk();

        $this->actingAs($manager)->get('/installations')->assertSee('1 job');
        $page = $this->actingAs($manager)->get('/installations?day='.$day->toDateString())->assertOk()
            ->assertSee($day->format('l, d M Y'))->assertSee('Rahim Store')->assertSee('Free engineers (1)');
        $free = explode('</div>', explode('Free engineers', $page->getContent())[1])[0];
        $this->assertStringContainsString('>'.$babu->name, $free);
        $this->assertStringNotContainsString('>'.$arman->name.'<', $free);
        $this->actingAs($manager)->get('/installations?day=not-a-date')->assertOk()->assertDontSee('Back to all days');
    }

    public function test_assigned_is_a_status_that_needs_the_engineer(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->sale($manager);
        $date = today()->addDays(2)->toDateString();

        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'assigned', 'install_date' => $date])
            ->assertStatus(422)->assertJsonValidationErrors('engineer_id');
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'assigned', 'install_date' => $date, 'engineer_id' => $engineer->id])
            ->assertOk()->assertJsonPath('message', 'Assigned.');

        $this->assertSame(DealStatus::Scheduled, $deal->fresh()->status);
        $this->assertTrue($deal->fresh()->isOfferedTo($engineer));
        $this->actingAs($manager)->get('/deals')->assertSee('chip-assigned', false)->assertSee('data-status="assigned"', false);
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('<option value="assigned" selected', false);
    }
}
