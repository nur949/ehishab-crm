<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\InstallReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QcRoundTwoTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, string $name): User
    {
        $user = new User(['name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'@test.local', 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function sale(array $extra = []): array
    {
        return $extra + ['owner_name' => 'Client', 'business_name' => 'Rahim Store', 'phone' => '01712345678', 'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1];
    }

    public function test_a_seller_cannot_take_over_another_sellers_client(): void
    {
        $bashir = $this->user(Role::Sales, 'Bashir');
        $salam = $this->user(Role::Sales, 'Salam');
        $this->actingAs($bashir)->postJson('/deals', $this->sale())->assertOk();

        $this->actingAs($salam)->postJson('/deals', $this->sale(['business_name' => 'Taken']))->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->assertSame('Rahim Store', Customer::sole()->business_name);
        $this->assertSame(1, Deal::count());
    }

    public function test_a_short_phone_never_matches_another_client(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $this->actingAs($admin)->postJson('/deals', $this->sale(['phone' => '1-2-3-4-5', 'business_name' => 'New Shop']))->assertStatus(422)->assertJsonValidationErrors('phone');
    }

    public function test_only_the_client_can_give_the_review(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $engineer = $this->user(Role::Engineer, 'Arman');
        $accountant = $this->user(Role::Accountant, 'Srijan');
        $this->actingAs($admin)->postJson('/deals', $this->sale())->assertOk();
        $deal = Deal::sole();
        $deal->forceFill(['engineer_id' => $engineer->id, 'status' => DealStatus::InProgress, 'install_date' => today()])->saveQuietly();

        // Opening the sale makes no link for someone who only reads.
        $this->actingAs($accountant)->get(route('deals.show', $deal))->assertOk();
        $this->assertSame(0, InstallReview::count());

        $this->actingAs($engineer)->get(route('deals.show', $deal))->assertSee('Finish this install');
        $token = InstallReview::sole()->token;
        $stars = ['understanding' => 5, 'training' => 5, 'setup' => 5, 'punctuality' => 5, 'behaviour' => 5, 'support' => 5, 'overall' => 5];

        $this->actingAs($engineer)->get(route('reviews.show', $token))->assertSee('ক্লায়েন্টের নিজের ফোন');
        $this->actingAs($engineer)->post(route('reviews.store', $token), $stars)->assertSessionHasErrors('review');
        $this->assertNull(InstallReview::sole()->submitted_at);
        $this->assertSame(DealStatus::InProgress, $deal->fresh()->status);

        auth()->logout();
        $this->post(route('reviews.store', $token), $stars)->assertRedirect();
        $this->assertSame(DealStatus::Installed, $deal->fresh()->status);

        // Reopened by the office after the review: the engineer can close it again.
        $this->actingAs($admin)->putJson(route('deals.status', $deal), ['status' => 'in_progress'])->assertOk();
        $this->actingAs($engineer)->putJson(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertOk();
    }

    public function test_switching_off_the_admin_ends_their_view_as_someone(): void
    {
        $super = $this->user(Role::Admin, 'Nur');
        $super->forceFill(['is_superadmin' => true])->save();
        $admin = $this->user(Role::Admin, 'Boss');
        $seller = $this->user(Role::Sales, 'Mim');

        $this->actingAs($admin)->post(route('users.impersonate', $seller));
        $this->get('/deals')->assertOk();
        $admin->forceFill(['is_active' => false])->save();
        $this->get('/deals')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_password_changed_elsewhere_ends_this_session(): void
    {
        $seller = $this->user(Role::Sales, 'Mim');
        $this->actingAs($seller)->get('/deals')->assertOk();
        $seller->forceFill(['password' => 'Another-Pass-2026x'])->save();
        $this->get('/deals')->assertRedirect(route('login'));
    }

    public function test_the_head_of_sales_has_no_install_schedule(): void
    {
        $head = $this->user(Role::HeadOfSales, 'Jannat');
        $this->actingAs($head)->get('/installations')->assertForbidden();
        $this->actingAs($head)->get('/')->assertDontSee(route('installations'), false);
    }

    public function test_odd_filters_in_the_address_do_not_break_pages(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        foreach (['/deals?q[]=x', '/customers?q[]=x', '/?month[]=1', '/reports?month[]=1', '/installations?day[]=1', '/payments?type[]=a', '/challans?q[]=a', '/purchases?q[]=a'] as $page) {
            $this->actingAs($admin)->get($page)->assertOk();
        }
    }

    public function test_cancelled_sales_carry_no_money_on_any_page(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $this->actingAs($admin)->postJson('/deals', $this->sale(['advance' => 4000]))->assertOk();
        $this->actingAs($admin)->postJson('/deals', $this->sale(['phone' => '01712345679', 'software_price' => 9000, 'advance' => 1000]))->assertOk();
        Deal::latest('id')->first()->forceFill(['status' => DealStatus::Cancelled])->saveQuietly();

        $this->actingAs($admin)->get('/')->assertSeeInOrder(['report</h2>', 'Sale value', 'Tk 10,000', 'Collected', 'Tk 4,000'], false);
        $this->actingAs($admin)->get('/reports')->assertSeeInOrder(['Sale value', 'Tk 10,000'], false);
    }

    public function test_installed_details_keep_their_date_and_a_reopened_sale_loses_its_cancel_reason(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $this->actingAs($admin)->postJson('/deals', $this->sale())->assertOk();
        $deal = Deal::sole();
        $deal->forceFill(['status' => DealStatus::Installed, 'installed_at' => '2026-09-05'])->saveQuietly();
        $this->actingAs($admin)->putJson(route('deals.status', $deal), ['status' => 'installed', 'note' => 'Checked'])->assertOk();
        $this->assertSame('2026-09-05', $deal->fresh()->installed_at->toDateString());

        $this->actingAs($admin)->putJson(route('deals.status', $deal), ['status' => 'cancelled', 'cancel_reason' => 'Gone'])->assertOk();
        $this->actingAs($admin)->putJson(route('deals.status', $deal), ['status' => 'pending'])->assertOk();
        $this->assertNull($deal->fresh()->cancel_reason);
    }

    public function test_a_discount_cannot_pass_the_sale_value(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $this->actingAs($admin)->postJson('/deals', $this->sale(['software_price' => 1000, 'discount' => 5000]))->assertStatus(422)->assertJsonValidationErrors('discount');
    }

    public function test_the_nid_in_a_pasted_requirement_is_masked(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $this->actingAs($admin)->postJson('/deals', $this->sale(['requirement_text' => "Shop: Rahim Store\nNid Number: 9988776655443", 'checked_ok' => 1]))->assertOk();
        $this->assertStringContainsString('*********5443', Deal::sole()->requirement_text);
        $this->assertStringNotContainsString('9988776655443', Deal::sole()->requirement_text);
    }

    public function test_changes_are_rate_limited_per_person_but_pages_are_not(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $other = $this->user(Role::Admin, 'Other');
        for ($i = 0; $i < 95; $i++) {
            $this->actingAs($admin)->get('/deals')->assertOk();
        }
        // A change with no route limit of its own; an empty form fails validation but still counts.
        for ($i = 0; $i < 90; $i++) {
            $this->actingAs($admin)->putJson(route('profile.update'), [])->assertStatus(422);
        }
        $this->actingAs($admin)->putJson(route('profile.update'), [])->assertStatus(429);
        $this->actingAs($admin)->get('/deals')->assertOk();
        $this->actingAs($other)->putJson(route('profile.update'), [])->assertStatus(422);
    }

    public function test_the_dashboard_shows_eight_sales_and_the_rest_on_tap(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        for ($i = 0; $i < 11; $i++) {
            $this->actingAs($admin)->postJson('/deals', $this->sale(['phone' => '0171234560'.$i, 'business_name' => 'Shop '.$i]))->assertOk();
        }
        $this->actingAs($admin)->get('/')->assertOk()->assertSee('Show all 11 sales')->assertSee('Shop 0')->assertSee('Shop 10');
    }
}
