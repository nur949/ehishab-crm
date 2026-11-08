<?php

namespace Tests\Feature;

use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\DeviceChallan;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FourFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role, string $name): User
    {
        $user = new User(['name' => $name, 'email' => strtolower($name).'@test.local', 'password' => 'Secret123456']);
        $user->forceFill(['role' => $role, 'is_active' => true])->save();

        return $user;
    }

    private function sale(User $by, array $extra = []): Deal
    {
        $this->actingAs($by)->postJson('/deals', $extra + ['owner_name' => 'Client', 'business_name' => 'Rahim Store', 'phone' => '01712345678', 'sale_date' => today()->toDateString(), 'software_price' => 10000, 'billing_cycle' => 'monthly', 'branches' => 1])->assertOk();

        return Deal::latest('id')->first();
    }

    public function test_back_from_hold_the_same_engineer_is_offered_again(): void
    {
        $manager = $this->user(Role::Manager, 'Office');
        $arman = $this->user(Role::Engineer, 'Arman');
        $seller = $this->user(Role::Sales, 'Mim');
        $deal = $this->sale($manager, ['sold_by' => $seller->id]);
        $day = today()->addDays(2)->toDateString();
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => $day, 'engineer_id' => $arman->id])->assertOk();

        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'on_hold'])->assertOk();
        $this->assertFalse($deal->fresh()->isOffered());

        // The popup and the sale page suggest him.
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('<option value="'.$arman->id.'" selected', false);
        $this->actingAs($manager)->get('/deals')->assertSee('data-engineer="'.$arman->id.'"', false);

        // The seller brings it back without picking anyone: he is asked again.
        $this->actingAs($seller)->putJson(route('deals.status', $deal), ['status' => 'scheduled', 'install_date' => $day])->assertOk();
        $this->assertTrue($deal->fresh()->isOfferedTo($arman));
        $this->assertSame(2, $arman->notifications()->where('data->kind', 'offered')->count());
    }

    public function test_a_cancelled_sale_can_be_restored(): void
    {
        $manager = $this->user(Role::Manager, 'Office');
        $deal = $this->sale($manager);
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'cancelled', 'cancel_reason' => 'Client changed mind'])->assertOk();

        $this->actingAs($manager)->get(route('deals.show', $deal))->assertSee('Restore');
        $this->actingAs($manager)->get('/installations?tab=cancelled')->assertSee('Restore');
        $this->actingAs($manager)->putJson(route('deals.status', $deal), ['status' => 'pending', 'note' => 'Restored after cancelling.'])->assertOk();

        $deal->refresh();
        $this->assertSame(DealStatus::Pending, $deal->status);
        $this->assertNull($deal->cancel_reason);
        $this->actingAs($manager)->get(route('deals.show', $deal))->assertDontSee('Restore sale');
    }

    public function test_a_leavers_open_sales_and_dues_go_to_a_colleague_in_one_go(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $selim = $this->user(Role::Sales, 'Selim');
        $mim = $this->user(Role::Sales, 'Mim');
        $open = $this->sale($admin, ['sold_by' => $selim->id]);
        $due = $this->sale($admin, ['sold_by' => $selim->id, 'phone' => '01712345679']);
        $due->forceFill(['status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();
        $done = $this->sale($admin, ['sold_by' => $selim->id, 'phone' => '01712345670', 'advance' => 10000]);
        $done->forceFill(['status' => DealStatus::Installed, 'installed_at' => today()])->saveQuietly();
        $selim->forceFill(['left_on' => today(), 'is_active' => false])->save();

        $this->actingAs($admin)->get('/users')->assertSee('Hand over 2');
        $this->actingAs($admin)->postJson(route('users.handover', $selim), ['to' => $selim->id])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('users.handover', $selim), ['to' => $mim->id])->assertOk();

        $this->assertSame($mim->id, $open->fresh()->sold_by);
        $this->assertSame($mim->id, $due->fresh()->sold_by);
        $this->assertSame($selim->id, $done->fresh()->sold_by);
        $this->assertTrue($open->followUps()->where('body', 'like', '%Handed over from Selim to Mim%')->exists());
        $this->assertSame(1, $mim->notifications()->count());
        $this->actingAs($admin)->get('/users')->assertDontSee('Hand over 2');

        // Head of sales may hand over sales staff, nobody may hand over to someone who left.
        $head = $this->user(Role::HeadOfSales, 'Jannat');
        $this->actingAs($head)->postJson(route('users.handover', $selim), ['to' => $mim->id])->assertStatus(422);
        $this->actingAs($this->user(Role::Sales, 'Riya'))->postJson(route('users.handover', $selim), ['to' => $mim->id])->assertForbidden();
    }

    public function test_the_challan_prints_devices_and_note_only(): void
    {
        $admin = $this->user(Role::Admin, 'Boss');
        $supplier = Supplier::create(['name' => 'Smart Tech BD', 'phone' => '01811000000']);
        $deal = $this->sale($admin, ['items' => [['name' => 'Thermal printer', 'quantity' => 2, 'unit_price' => 6789]]]);
        $this->actingAs($admin)->postJson(route('challans.store', $deal), ['supplier_id' => $supplier->id, 'note' => 'Deliver by Sunday'])->assertOk();

        $this->actingAs($admin)->get('/challans?tab=sent')->assertSee(route('challans.print', $deal), false);
        $page = $this->actingAs($admin)->get(route('challans.print', $deal))->assertOk();
        $page->assertSee('Challan')->assertSee('C-'.str_pad((string) DeviceChallan::sole()->id, 5, '0', STR_PAD_LEFT))->assertSee('Smart Tech BD')
            ->assertSee('Thermal printer')->assertSee('Deliver by Sunday')->assertSee('Received by')
            ->assertDontSee('Rahim Store')->assertDontSee('01712345678')->assertDontSee('6,789');

        $this->actingAs($this->user(Role::Manager, 'Office'))->get(route('challans.print', $deal))->assertForbidden();
    }
}
