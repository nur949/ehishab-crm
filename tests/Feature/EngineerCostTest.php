<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EngineerCostTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role): User
    {
        static $n = 0;
        $n++;
        $user = new User(['name' => ucfirst($role->value).$n, 'email' => "{$role->value}{$n}@test.local", 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function dealFor(User $engineer): Deal
    {
        $customer = Customer::create(['owner_name' => 'Client', 'business_name' => 'Shop', 'phone' => '0171'.random_int(1000000, 9999999)]);
        $deal = new Deal(['customer_id' => $customer->id, 'sale_date' => today(), 'software_price' => 10000, 'install_date' => today()]);
        $deal->engineer_id = $engineer->id;
        $deal->status = DealStatus::Scheduled;
        $deal->save();

        return $deal;
    }

    private function claim(array $overrides = []): array
    {
        return array_merge([
            'spent_on' => today()->toDateString(),
            'items' => [
                ['category' => 'transport', 'amount' => 300, 'note' => 'CNG'],
                ['category' => 'food', 'amount' => 150],
                ['category' => 'other', 'amount' => ''],
            ],
        ], $overrides);
    }

    public function test_engineer_claims_costs_with_receipt_for_own_install(): void
    {
        Storage::fake('local');
        $engineer = $this->user(Role::Engineer);
        $deal = $this->dealFor($engineer);

        $this->actingAs($engineer)->post('/expenses', $this->claim([
            'deal_id' => $deal->id,
            'user_id' => 999,
            'receipts' => [UploadedFile::fake()->image('memo.jpg')],
        ]), ['Accept' => 'application/json'])->assertOk();

        $claim = ExpenseClaim::with('items')->sole();
        $this->assertSame($engineer->id, $claim->user_id, 'Engineers always claim for themselves.');
        $this->assertEquals(450, $claim->total);
        $this->assertCount(2, $claim->items, 'Blank lines are dropped.');
        $this->assertSame(ClaimStatus::Submitted, $claim->status);
        Storage::disk('local')->assertExists($claim->receipts[0]);

        $this->actingAs($engineer)->get(route('expenses.receipt', [$claim, 0]))->assertOk();
        $this->actingAs($this->user(Role::Engineer))->get(route('expenses.receipt', [$claim, 0]))->assertForbidden();
    }

    public function test_engineer_cannot_claim_on_someone_elses_install_and_sales_cannot_claim(): void
    {
        $engineer = $this->user(Role::Engineer);
        $other = $this->dealFor($this->user(Role::Engineer));

        $this->actingAs($engineer)->postJson('/expenses', $this->claim(['deal_id' => $other->id]))
            ->assertStatus(422)->assertJsonValidationErrors('deal_id');
        $this->actingAs($this->user(Role::Sales))->postJson('/expenses', $this->claim())->assertForbidden();
    }

    public function test_manager_approves_part_pays_once_and_never_reviews_own_claim(): void
    {
        $engineer = $this->user(Role::Engineer);
        $manager = $this->user(Role::Manager);
        $this->actingAs($engineer)->postJson('/expenses', $this->claim())->assertOk();
        $claim = ExpenseClaim::sole();

        $this->actingAs($engineer)->putJson(route('expenses.review', $claim), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($manager)->putJson(route('expenses.review', $claim), ['decision' => 'approve', 'approved_amount' => 900])
            ->assertStatus(422)->assertJsonValidationErrors('approved_amount');
        $this->actingAs($manager)->putJson(route('expenses.review', $claim), ['decision' => 'approve', 'approved_amount' => 400, 'review_note' => 'Lunch limit 100'])->assertOk();
        $this->assertEquals(400, $claim->fresh()->payable());

        $pay = ['decision' => 'pay', 'paid_method' => 'bkash', 'paid_on' => today()->toDateString(), 'paid_reference' => 'TRX1'];
        $this->actingAs($manager)->putJson(route('expenses.review', $claim), $pay)->assertOk();
        $this->assertSame(ClaimStatus::Paid, $claim->fresh()->status);
        $this->actingAs($manager)->putJson(route('expenses.review', $claim), $pay)->assertStatus(422);

        $this->actingAs($engineer)->deleteJson(route('expenses.destroy', $claim))->assertForbidden();

        $this->actingAs($manager)->postJson('/expenses', $this->claim(['user_id' => $manager->id]))->assertOk();
        $own = ExpenseClaim::where('user_id', $manager->id)->sole();
        $this->actingAs($manager)->putJson(route('expenses.review', $own), ['decision' => 'approve'])->assertForbidden();
    }

    public function test_reject_needs_a_reason(): void
    {
        $engineer = $this->user(Role::Engineer);
        $this->actingAs($engineer)->postJson('/expenses', $this->claim())->assertOk();
        $claim = ExpenseClaim::sole();

        $this->actingAs($this->user(Role::Manager))->putJson(route('expenses.review', $claim), ['decision' => 'reject'])
            ->assertStatus(422)->assertJsonValidationErrors('review_note');
    }

    public function test_profile_pages_and_reports(): void
    {
        $engineer = $this->user(Role::Engineer);
        $manager = $this->user(Role::Manager);
        $this->dealFor($engineer);
        $this->actingAs($engineer)->postJson('/expenses', $this->claim())->assertOk();

        $this->actingAs($engineer)->get('/my-work')->assertRedirect(route('engineers.show', $engineer));
        $this->actingAs($engineer)->get(route('engineers.show', $engineer))->assertOk()->assertSee('Assigned installs')->assertSee('Transport');
        $this->actingAs($engineer)->get(route('engineers.show', $manager))->assertForbidden();
        $this->actingAs($engineer)->get('/engineers')->assertForbidden();
        $this->actingAs($engineer)->get('/expenses')->assertOk()->assertSee('My cost claims');

        $this->actingAs($manager)->get('/engineers')->assertOk()->assertSee($engineer->name);
        $this->actingAs($manager)->putJson(route('expenses.review', ExpenseClaim::sole()), ['decision' => 'approve'])->assertOk();
        $this->actingAs($manager)->get(route('engineers.show', $engineer))->assertOk()->assertSee('Mark paid');
        $this->actingAs($manager)->get('/expenses?status=submitted')->assertOk()->assertSee('Approve');
        $this->actingAs($manager)->get('/reports')->assertOk()->assertSee('Install cost');
    }

    public function test_admin_saves_engineer_profile_with_encrypted_nid(): void
    {
        $admin = $this->user(Role::Admin);
        $engineer = $this->user(Role::Engineer);

        $this->actingAs($admin)->putJson(route('users.update', $engineer), [
            'name' => $engineer->name, 'email' => $engineer->email, 'role' => 'engineer', 'is_active' => 1,
            'phone' => '01711111111', 'area' => 'Gazipur', 'bkash_number' => '01722222222', 'nid_number' => '1234567890',
            'joined_on' => '2026-01-10', 'emergency_contact' => 'Brother 01733333333',
        ])->assertOk();

        $engineer->refresh();
        $this->assertSame('Gazipur', $engineer->area);
        $this->assertSame('1234567890', $engineer->nid_number);
        $this->assertStringNotContainsString('1234567890', (string) \DB::table('users')->where('id', $engineer->id)->value('nid_number'));
        $this->actingAs($admin)->get(route('engineers.show', $engineer))->assertSee('ending 7890')->assertDontSee('1234567890');
    }
}
