<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Http\Middleware\EnsurePushEnabled;
use App\Models\Deal;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\InstallNotice;
use App\Support\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushGateTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/device-1';

    // A throwaway key for tests only: OpenSSL cannot make one on every developer machine.
    private const TEST_KEY = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgsk/nmesZ+G3d472i
yJbmYGDJU+8DUOOXsfkLftb4GNWhRANCAATvbUiwxMDOMsLJm7eVHOHDZ89ZMk4P
NxF91+o2DNVov9Qjn89NTYS3nX1uGDno/kID9fHwGfCXsUlTszi3r7dp
-----END PRIVATE KEY-----
PEM;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->forgetInstance(EnsurePushEnabled::class);
        $this->withoutDefer();
        Setting::create(['key' => 'push_vapid', 'value' => Crypt::encryptString(self::TEST_KEY)]);
    }

    private function user(Role $role = Role::Admin): User
    {
        static $n = 0;
        $n++;

        $user = new User(['name' => ucfirst($role->value).' '.$n, 'email' => "{$role->value}{$n}@test.local", 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    public function test_nothing_opens_until_notifications_are_on(): void
    {
        Http::fake();
        $user = $this->user();

        $this->post('/login', ['email' => $user->email, 'password' => 'Secret123456']);
        $this->assertAuthenticatedAs($user);

        foreach (['/', '/deals', '/installations'] as $page) {
            $this->get($page)->assertRedirect(route('push.gate'));
        }
        $this->postJson('/deals', [])->assertStatus(409)->assertJsonPath('redirect', route('push.gate'));
        $this->get(route('push.gate'))->assertOk()->assertSee('Turn on notifications')->assertSee(WebPush::publicKey());

        // Only a real push service counts; the server never calls anywhere else.
        foreach (['https://evil.example/hook', 'http://fcm.googleapis.com/x', 'http://127.0.0.1/x', 'https://fcm.googleapis.com.evil.example/x'] as $bad) {
            $this->postJson(route('push.subscribe'), ['endpoint' => $bad])->assertStatus(422);
        }
        $this->get('/deals')->assertRedirect(route('push.gate'));

        $this->postJson(route('push.subscribe'), ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame($user->id, PushSubscription::sole()->user_id);
        $this->get('/deals')->assertOk();
        $this->get('/')->assertOk()->assertSee('data-push-forget', false);

        // Blocked in the browser later: the page reports it and the gate is back.
        $this->postJson(route('push.forget'))->assertOk()->assertJsonPath('redirect', route('push.gate'));
        $this->assertSame(0, PushSubscription::count());
        $this->get('/deals')->assertRedirect(route('push.gate'));
    }

    public function test_a_browser_belongs_to_who_signed_in_last_and_signing_out_stops_its_news(): void
    {
        Http::fake();
        $first = $this->user();
        $second = $this->user();

        $this->actingAs($first)->postJson(route('push.subscribe'), ['endpoint' => self::ENDPOINT])->assertOk();
        $this->actingAs($second)->postJson(route('push.subscribe'), ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame($second->id, PushSubscription::sole()->user_id);

        $this->post(route('logout'));
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_every_notice_wakes_the_persons_browsers_with_no_content_in_the_push(): void
    {
        Http::fake(['*' => Http::response('', 201)]);
        $user = $this->user();
        $other = $this->user();
        foreach ([[$user, self::ENDPOINT], [$other, 'https://updates.push.services.mozilla.com/wpush/v2/other']] as [$who, $endpoint]) {
            PushSubscription::create(['user_id' => $who->id, 'endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hashOf($endpoint)]);
        }

        $user->notify(new InstallNotice('status', null, 'Rahim Store is now Installed.', 'By Office.'));

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $request) {
            $auth = $request->header('Authorization')[0];
            preg_match('/^vapid t=([^,]+), k=(.+)$/', $auth, $parts);
            [, $claims, $signature] = explode('.', $parts[1]);
            $decode = fn ($v) => base64_decode(strtr($v, '-_', '+/'));
            $this->assertSame('https://fcm.googleapis.com', json_decode($decode($claims), true)['aud']);
            $this->assertSame(64, strlen($decode($signature)));
            $this->assertSame(65, strlen($decode($parts[2])));

            return $request->url() === self::ENDPOINT && $request->body() === '';
        });

        // What the woken browser reads, over the session.
        $this->actingAs($user)->withSession(['push_ok' => true])->getJson(route('push.latest'))->assertOk()
            ->assertJsonPath('notices.0.title', 'Rahim Store is now Installed.')
            ->assertJsonPath('notices.0.body', 'By Office.');
        $this->actingAs($other)->withSession(['push_ok' => true])->getJson(route('push.latest'))->assertOk()->assertJsonCount(0, 'notices');
        $this->post(route('logout'));
        $this->getJson(route('push.latest'))->assertUnauthorized();
    }

    public function test_a_dead_browser_is_forgotten(): void
    {
        Http::fake(['*' => Http::response('', 410)]);
        $user = $this->user();
        PushSubscription::create(['user_id' => $user->id, 'endpoint' => self::ENDPOINT, 'endpoint_hash' => PushSubscription::hashOf(self::ENDPOINT)]);

        WebPush::toUser($user);

        $this->assertSame(0, PushSubscription::count());
    }

    public function test_people_hear_about_sales_status_changes_and_payments(): void
    {
        Http::fake();
        $manager = $this->user(Role::Manager);
        $seller = $this->user(Role::Sales);
        $engineer = $this->user(Role::Engineer);
        $this->withoutMiddleware(EnsurePushEnabled::class);

        $this->actingAs($seller)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712345678', 'sale_date' => today()->toDateString(),
            'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();
        $deal = Deal::sole();
        $this->assertStringContainsString('New sale: Rahim Store', $manager->notifications()->sole()->data['title']);
        $this->assertSame(0, $seller->notifications()->count());

        $deal->forceFill(['engineer_id' => $engineer->id, 'install_date' => today()])->saveQuietly();
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'on_hold'])->assertOk();
        $this->assertSame('status', $seller->notifications()->first()->data['kind']);
        $this->assertSame('withdrawn', $engineer->notifications()->sole()->data['kind']);
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'in_progress'])->assertOk();
        $this->assertTrue($engineer->notifications()->get()->contains(fn ($n) => $n->data['kind'] === 'status'));

        $this->actingAs($manager)->postJson(route('deals.payments', $deal), ['type' => 'collection', 'amount' => 500, 'method' => 'cash', 'paid_on' => today()->toDateString()])->assertOk();
        $this->assertTrue($seller->notifications()->get()->contains(fn ($n) => $n->data['kind'] === 'payment'));
    }

    public function test_the_gate_lets_go_when_switched_off_or_the_browser_cannot_do_it(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get('/deals')->assertRedirect(route('push.gate'));

        // A browser with no push at all is not locked out for good.
        $this->postJson(route('push.unsupported'))->assertOk();
        $this->get('/deals')->assertOk();
        $this->get('/')->assertDontSee('data-push-forget', false);

        $this->flushSession();
        $this->actingAs($user)->get('/deals')->assertRedirect(route('push.gate'));
        Setting::updateOrCreate(['key' => 'push_required'], ['value' => '0']);
        Cache::forget('site_settings');
        $this->actingAs($user)->get('/deals')->assertOk();
    }
}
