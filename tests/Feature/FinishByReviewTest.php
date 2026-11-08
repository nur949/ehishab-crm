<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\InstallReview;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FinishByReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role): User
    {
        static $n = 0;
        $n++;

        $user = new User(['name' => ucfirst($role->value).' '.$n, 'email' => "{$role->value}{$n}@test.local", 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function job(User $office, User $engineer, DealStatus $status): Deal
    {
        $this->actingAs($office)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678',
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $deal->forceFill(['engineer_id' => $engineer->id, 'status' => $status, 'install_date' => today()])->saveQuietly();

        return $deal;
    }

    private function stars(): array
    {
        return ['understanding' => 5, 'training' => 5, 'setup' => 5, 'punctuality' => 5, 'behaviour' => 4, 'support' => 5, 'overall' => 4, 'comment' => 'ভালো'];
    }

    public function test_the_clients_review_submits_the_install(): void
    {
        $office = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->job($office, $engineer, DealStatus::Scheduled);

        // Not before the work has started.
        $this->actingAs($engineer)->get(route('deals.show', $deal))->assertOk()->assertDontSee('Finish this install');
        $this->assertSame(0, InstallReview::count());
        $this->actingAs($engineer)->get('/installations')->assertSee('Start install')->assertDontSee('Finish install');

        $this->actingAs($engineer)->putJson(route('deals.status', $deal), ['status' => 'in_progress'])->assertOk();
        $this->actingAs($engineer)->get('/installations')->assertSee('Finish install')->assertDontSee('Mark installed');

        // The engineer cannot submit it alone, whichever way they try.
        $this->actingAs($engineer)->putJson(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->toDateString()])->assertForbidden();
        $this->assertSame(DealStatus::InProgress, $deal->fresh()->status);

        $this->actingAs($engineer)->get(route('deals.show', $deal))->assertOk()->assertSee('Finish this install')->assertSee('data-qr', false)->assertSee('Ask the office');
        $review = InstallReview::sole();
        $this->actingAs($engineer)->getJson(route('deals.review-status', $deal))->assertOk()->assertJson(['submitted' => false]);

        auth()->logout();
        $this->get($review->url())->assertOk()->assertSee('রিভিউ জমা দিন');
        $this->post(route('reviews.store', $review->token), ['understanding' => 5])->assertSessionHasErrors('overall');
        $this->assertSame(DealStatus::InProgress, $deal->fresh()->status);

        $this->post(route('reviews.store', $review->token), $this->stars())->assertRedirect($review->url());

        $deal->refresh();
        $this->assertSame(DealStatus::Installed, $deal->status);
        $this->assertSame(today()->toDateString(), $deal->installed_at->toDateString());
        $this->assertSame($engineer->id, $review->fresh()->engineer_id);
        $this->assertTrue($deal->followUps()->where('body', 'like', '%Moved from Installing to Installed%')->where('body', 'like', '%Client review 4.7 of 5%')->exists());
        $this->assertSame('reviewed', $engineer->notifications()->sole()->data['kind']);

        $this->actingAs($engineer)->getJson(route('deals.review-status', $deal))->assertJson(['submitted' => true]);
        $this->actingAs($engineer)->get(route('deals.show', $deal))->assertDontSee('Finish this install')->assertSee('Client review');
    }

    public function test_the_office_can_still_mark_it_installed_and_the_link_then_only_takes_the_review(): void
    {
        $office = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->job($office, $engineer, DealStatus::InProgress);
        $this->actingAs($office)->get(route('deals.show', $deal))->assertSee('Finish this install')->assertSee('Set the status to Installed yourself');
        $review = InstallReview::sole();

        $this->actingAs($office)->putJson(route('deals.status', $deal), ['status' => 'installed', 'installed_at' => today()->subDay()->toDateString()])->assertOk();
        auth()->logout();
        $this->post(route('reviews.store', $review->token), $this->stars())->assertRedirect();

        $this->assertSame(today()->subDay()->toDateString(), $deal->fresh()->installed_at->toDateString());
        $this->assertSame(1, $deal->followUps()->where('body', 'like', '%to Installed%')->count());
        $this->assertNotNull($review->fresh()->submitted_at);
    }

    public function test_a_link_of_a_stopped_install_takes_nothing(): void
    {
        $office = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->job($office, $engineer, DealStatus::InProgress);
        $this->actingAs($office)->get(route('deals.show', $deal));
        $review = InstallReview::sole();

        foreach ([DealStatus::OnHold, DealStatus::Cancelled, DealStatus::Scheduled] as $status) {
            $deal->forceFill(['status' => $status])->saveQuietly();
            auth()->logout();
            $this->get($review->url())->assertOk()->assertSee('এই লিংকটি এখন চালু নেই')->assertDontSee('রিভিউ জমা দিন');
            $this->post(route('reviews.store', $review->token), $this->stars())->assertNotFound();
            $this->assertNull($review->fresh()->submitted_at);
            $this->assertSame($status, $deal->fresh()->status);
        }
    }

    public function test_only_people_on_the_install_see_the_card_and_its_status(): void
    {
        $office = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $seller = $this->user(Role::Sales);
        $other = $this->user(Role::Engineer);
        $deal = $this->job($seller, $engineer, DealStatus::InProgress);

        $this->actingAs($seller)->get(route('deals.show', $deal))->assertOk()->assertDontSee('Finish this install');
        $this->assertSame(0, InstallReview::count());
        $this->actingAs($other)->get(route('deals.show', $deal))->assertForbidden();
        $this->actingAs($other)->getJson(route('deals.review-status', $deal))->assertForbidden();
        $this->actingAs($office)->get(route('deals.show', $deal))->assertSee('Finish this install');
    }

    public function test_a_review_that_submits_the_install_also_raises_the_supplier_payment(): void
    {
        $office = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->job($office, $engineer, DealStatus::InProgress);
        $supplier = Supplier::create(['name' => 'Smart Tech BD']);
        $printer = Product::create(['name' => 'Printer', 'price' => 6000, 'is_active' => true]);
        $this->actingAs($office)->postJson(route('purchases.store'), [
            'supplier_id' => $supplier->id, 'deal_id' => $deal->id, 'purchased_on' => today()->toDateString(),
            'items' => [['product_id' => $printer->id, 'quantity' => 1, 'unit_cost' => 4500]],
        ])->assertOk();
        $this->actingAs($office)->get(route('deals.show', $deal));
        $token = InstallReview::sole()->token;
        auth()->logout();

        $this->post(route('reviews.store', $token), $this->stars())->assertRedirect();

        $this->assertTrue($office->notifications()->get()->contains(fn ($n) => $n->data['kind'] === 'pay_supplier'));
    }

    public function test_the_feedback_menu_shares_the_qr_and_lists_what_clients_said(): void
    {
        $office = $this->user(Role::Manager);
        $mine = $this->user(Role::Engineer);
        $other = $this->user(Role::Engineer);
        $seller = $this->user(Role::Sales);
        $deal = $this->job($office, $mine, DealStatus::InProgress);

        $this->actingAs($mine)->get('/')->assertSee('Feedback');
        $this->actingAs($seller)->get('/')->assertDontSee(route('feedback.index'));
        $this->actingAs($seller)->get('/feedback')->assertForbidden();
        $this->actingAs($seller)->get(route('feedback.show', $deal))->assertForbidden();

        // Each engineer sees only their own.
        $this->actingAs($mine)->get('/feedback')->assertOk()->assertSee('Rahim Store')->assertSee('Get feedback');
        $this->actingAs($other)->get('/feedback')->assertOk()->assertDontSee('Rahim Store');
        $this->actingAs($other)->get(route('feedback.show', $deal))->assertForbidden();
        $this->actingAs($office)->get('/feedback?engineer='.$other->id)->assertOk()->assertDontSee('Rahim Store');

        // The QR page, and the client form with a star row for each question.
        $this->actingAs($mine)->get(route('feedback.show', $deal))->assertOk()->assertSee('data-qr', false)->assertSee('Share link');
        $review = InstallReview::sole();
        auth()->logout();
        $form = $this->get($review->url())->assertOk();
        foreach (InstallReview::QUESTIONS as $key => [$label, $question]) {
            $form->assertSee($question)->assertSee('name="'.$key.'"', false);
        }
        $this->post(route('reviews.store', $review->token), ['understanding' => 5, 'overall' => 5])->assertSessionHasErrors(['training', 'setup', 'punctuality', 'behaviour', 'support']);

        $this->post(route('reviews.store', $review->token), $this->stars())->assertRedirect();
        $this->assertEqualsWithDelta(4.71, (float) $review->fresh()->stars, 0.01);
        $this->assertSame(DealStatus::Installed, $deal->fresh()->status);

        // Now it is under Given, and on the engineer's profile, question by question.
        $this->actingAs($mine)->get('/feedback')->assertDontSee('Get feedback');
        $this->actingAs($mine)->get('/feedback?tab=given')->assertOk()->assertSee('Rahim Store')->assertSee('4.7')->assertSee('Came on time')->assertSee('ভালো');
        $this->actingAs($office)->get('/feedback?tab=given&month='.today()->format('Y-m'))->assertOk()->assertSee('Rahim Store');
        $this->actingAs($office)->get('/feedback?tab=given&month='.today()->subYear()->format('Y-m'))->assertOk()->assertDontSee('Rahim Store');
        $this->actingAs($mine)->get(route('engineers.show', $mine))->assertOk()->assertSee('4.7')->assertSee('/ 5')->assertSee('Came on time')->assertSee('Behaviour');
        $this->actingAs($mine)->get(route('feedback.show', $deal))->assertOk()->assertSee('Client review')->assertDontSee('data-qr', false);
    }

    public function test_a_review_from_before_the_new_questions_keeps_working(): void
    {
        $office = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->job($office, $engineer, DealStatus::Installed);
        $this->actingAs($office)->get(route('deals.show', $deal));
        InstallReview::sole()->forceFill(['understanding' => 5, 'training' => 4, 'overall' => 5, 'engineer_id' => $engineer->id, 'submitted_at' => now()])->save();

        $this->actingAs($office)->get(route('deals.show', $deal))->assertOk()->assertSee('4.7')->assertDontSee('Came on time');
        $this->actingAs($office)->get(route('engineers.show', $engineer))->assertOk()->assertSee('4.7')->assertDontSee('Came on time');
        $this->actingAs($office)->get('/feedback?tab=given')->assertOk()->assertSee('4.7');
    }

    public function test_the_settings_decide_how_long_feedback_is_asked_for_and_what_a_challan_says(): void
    {
        $office = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->job($office, $engineer, DealStatus::Installed);
        $deal->forceFill(['installed_at' => today()->subDays(20)])->saveQuietly();

        $this->actingAs($office)->get('/feedback')->assertSee('Rahim Store');
        Setting::updateOrCreate(['key' => 'feedback_ask_days'], ['value' => '10']);
        Setting::updateOrCreate(['key' => 'challan_note'], ['value' => 'Send with the bill']);
        Cache::forget('site_settings');
        $this->actingAs($office)->get('/feedback')->assertDontSee('Rahim Store');

        $deal->items()->create(['name' => 'Printer', 'quantity' => 1, 'unit_price' => 0, 'line_total' => 0]);
        $deal->forceFill(['status' => DealStatus::Scheduled])->saveQuietly();
        $this->actingAs($office)->get('/challans')->assertSee('Send with the bill');
    }
}
