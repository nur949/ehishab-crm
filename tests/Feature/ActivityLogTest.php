<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, string $password = 'Secret123456'): User
    {
        static $n = 0;
        $n++;
        $user = new User(['name' => ucfirst($role->value).' '.$n, 'email' => "{$role->value}{$n}@test.local", 'password' => $password]);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function sale(User $by): Deal
    {
        $this->actingAs($by)->post('/deals', [
            'owner_name' => 'Md Rahim', 'business_name' => 'Rahim Store', 'phone' => '01712345678',
            'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1,
        ])->assertSessionHasNoErrors();

        return Deal::sole();
    }

    public function test_sale_work_is_recorded_with_who_and_what_changed(): void
    {
        $manager = $this->user(Role::Manager);
        $deal = $this->sale($manager);

        $created = ActivityLog::where('action', 'sale.created')->sole();
        $this->assertSame($manager->id, $created->user_id);
        $this->assertStringContainsString($deal->reference, $created->description);
        $this->assertSame(1, ActivityLog::where('action', 'client.created')->count());

        $this->actingAs($manager)->put(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => today()->addDay()->toDateString()]);
        $status = ActivityLog::where('action', 'sale.updated')->sole();
        $this->assertStringContainsString('to Scheduled', $status->description);
        $this->assertContains(['field' => 'Status', 'old' => 'Pending', 'new' => 'Scheduled'], $status->changes);

        $this->actingAs($manager)->post(route('deals.follow-ups', $deal), ['outcome' => 'phone_off', 'body' => 'Phone off at noon']);
        $this->assertStringContainsString('Phone off at noon', ActivityLog::where('action', 'note.created')->sole()->description);

        $this->actingAs($manager)->post(route('deals.payments', $deal), ['type' => 'collection', 'method' => 'bkash', 'amount' => 2000, 'paid_on' => today()->toDateString()]);
        $this->assertStringContainsString('Tk 2,000', ActivityLog::where('action', 'payment.created')->sole()->description);
        $this->assertSame(1, ActivityLog::where('action', 'sale.updated')->count(), 'Recalculated totals are not a separate line.');
    }

    public function test_sign_in_out_and_failed_attempts_are_recorded(): void
    {
        $sales = $this->user(Role::Sales);

        $this->post('/login', ['email' => $sales->email, 'password' => 'wrong-one']);
        $failed = ActivityLog::where('action', 'auth.failed')->sole();
        $this->assertNull($failed->user_id);
        $this->assertStringContainsString($sales->email, $failed->description);

        $this->post('/login', ['email' => $sales->email, 'password' => 'Secret123456']);
        $this->assertSame($sales->id, ActivityLog::where('action', 'auth.login')->sole()->user_id);

        $this->post('/logout');
        $this->assertSame(1, ActivityLog::where('action', 'auth.logout')->count());
    }

    public function test_secrets_never_reach_the_report(): void
    {
        $admin = $this->user(Role::Admin);
        $target = $this->user(Role::Sales);

        $this->actingAs($admin)->putJson(route('users.update', $target), [
            'name' => $target->name, 'email' => $target->email, 'role' => 'sales', 'is_active' => 1,
            'password' => 'NewSecret98765', 'password_confirmation' => 'NewSecret98765', 'nid_number' => '1234567890',
        ])->assertOk();

        $deal = $this->sale($admin);
        $this->actingAs($admin)->put(route('customers.update', $deal->customer_id), ['owner_name' => 'Md Rahim', 'phone' => '01712345678', 'nid_number' => '8704375164']);

        $all = json_encode(ActivityLog::all()->toArray());
        foreach (['NewSecret98765', '1234567890', '8704375164', $target->fresh()->password] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
        $this->assertContains(['field' => 'Password', 'old' => null, 'new' => 'changed'], ActivityLog::where('action', 'user.updated')->sole()->changes);
    }

    public function test_actions_while_viewing_as_someone_name_the_admin(): void
    {
        $admin = $this->user(Role::Admin);
        $sales = $this->user(Role::Sales);

        $this->actingAs($admin)->postJson(route('users.impersonate', $sales))->assertOk();
        $deal = $this->sale($sales);

        $line = ActivityLog::where('action', 'sale.created')->sole();
        $this->assertSame($sales->id, $line->user_id);
        $this->assertSame($admin->id, $line->impersonator_id);
        $this->assertSame(1, ActivityLog::where('action', 'impersonate.start')->where('user_id', $admin->id)->count());
        $this->assertSame(0, ActivityLog::where('action', 'auth.login')->count(), 'Switching accounts is not a sign in.');
        $this->assertNotNull($deal);
    }

    public function test_only_admins_open_the_report_and_filters_work(): void
    {
        $admin = $this->user(Role::Admin);
        $manager = $this->user(Role::Manager);
        $this->sale($manager);

        $this->actingAs($manager)->get('/activity')->assertForbidden();
        $this->actingAs($admin)->get('/activity')->assertOk()->assertSee('Created sale')->assertSee($manager->name);
        $this->actingAs($admin)->get('/activity?type=payments')->assertOk()->assertDontSee('Created sale');
        $this->actingAs($admin)->get('/activity?user='.$admin->id)->assertOk()->assertDontSee('Created sale');
        $this->actingAs($admin)->get('/activity?export=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertSame(1, Customer::count());
    }
}
