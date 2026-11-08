<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\InstallReview;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class InstallReviewTest extends TestCase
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

    private function installed(User $manager, User $engineer): Deal
    {
        $this->actingAs($manager)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712-345678',
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'maintenance_fee' => 500,
            'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $deal->forceFill(['engineer_id' => $engineer->id, 'status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();

        return $deal;
    }

    public function test_an_installed_sale_gets_a_link_the_client_answers_once(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->installed($manager, $engineer);

        $this->actingAs($engineer)->get(route('deals.show', $deal))->assertOk()->assertSee('Client review')->assertSee('Send on WhatsApp');
        $review = InstallReview::sole();
        $this->assertSame(40, strlen($review->token));
        // Opening the sale again keeps the same link.
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee($review->url());
        $this->assertSame(1, InstallReview::count());

        auth()->logout();
        $this->get($review->url())->assertOk()->assertSee('আপনার ইন্সটলেশন কেমন হলো?')->assertSee('Rahim Store')->assertDontSee('01712-345678')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->post(route('reviews.store', $review->token), ['understanding' => 6, 'training' => 4])->assertSessionHasErrors(['understanding', 'overall']);
        $this->post(route('reviews.store', $review->token), ['understanding' => 5, 'training' => 4, 'setup' => 5, 'punctuality' => 5, 'behaviour' => 4, 'support' => 5, 'overall' => 5, 'comment' => 'খুব ভালো ট্রেনিং দিয়েছেন।'])
            ->assertRedirect($review->url());

        $review->refresh();
        $this->assertNotNull($review->submitted_at);
        $this->assertSame($engineer->id, $review->engineer_id);
        $this->assertEquals(4.7, $review->average());
        $this->get($review->url())->assertSee('ধন্যবাদ, আপনার রিভিউ আমরা পেয়েছি।')->assertDontSee('রিভিউ জমা দিন');
        $this->assertSame('reviewed', $engineer->notifications()->sole()->data['kind']);

        // Once only.
        $this->post(route('reviews.store', $review->token), ['understanding' => 1, 'training' => 1, 'overall' => 1])->assertNotFound();
        $this->assertSame(5, $review->fresh()->understanding);

        // Shown on the sale and on the engineer's page.
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('খুব ভালো ট্রেনিং দিয়েছেন।')->assertDontSee('Send on WhatsApp');
        $this->actingAs($engineer)->get(route('engineers.show', $engineer))->assertOk()
            ->assertSee('Client reviews')->assertSee('4.7')->assertSee('Rahim Store')->assertSee('1 review in');
    }

    public function test_a_month_rated_45_or_more_earns_the_incentive(): void
    {
        $manager = $this->user(Role::Admin);
        $good = $this->user(Role::Engineer);
        $deal = $this->installed($manager, $good);
        $this->actingAs($good)->get(route('deals.show', $deal));
        $review = InstallReview::sole();
        $review->forceFill(['understanding' => 5, 'training' => 4, 'overall' => 5, 'engineer_id' => $good->id, 'submitted_at' => now()])->save();

        $this->actingAs($manager)->get(route('engineers.show', $good))->assertSee('4.7')->assertSee('/ 5')->assertSee('Incentive earned for '.now()->format('F'));
        $this->actingAs($manager)->get(route('engineers.index'))->assertSee('Incentive');

        // 4.3 is under the bar; a higher bar set in Settings counts too.
        $review->forceFill(['understanding' => 4, 'training' => 4, 'overall' => 5])->save();
        $this->actingAs($manager)->get(route('engineers.show', $good))->assertDontSee('Incentive earned')->assertSee('Incentive at 4.5 and above.');
        Setting::updateOrCreate(['key' => 'incentive_rating'], ['value' => '4']);
        Setting::updateOrCreate(['key' => 'incentive_amount'], ['value' => '500']);
        Cache::forget('site_settings');
        $this->actingAs($good)->get(route('engineers.show', $good))->assertSee('Incentive earned for '.now()->format('F').': Tk 500');
    }

    public function test_links_are_only_for_installed_sales_and_bad_tokens_find_nothing(): void
    {
        $manager = $this->user(Role::Manager);
        $engineer = $this->user(Role::Engineer);
        $deal = $this->installed($manager, $engineer);
        $deal->forceFill(['status' => DealStatus::Scheduled, 'installed_at' => null])->saveQuietly();

        $this->actingAs($manager)->get(route('deals.show', $deal))->assertOk()->assertDontSee('Client review');
        $this->assertSame(0, InstallReview::count());

        auth()->logout();
        $this->get('/review/'.str_repeat('a', 40))->assertNotFound();
        $this->post('/review/'.str_repeat('a', 40), ['understanding' => 5, 'training' => 5, 'overall' => 5])->assertNotFound();
        $this->get('/review/short')->assertNotFound();
    }
}
