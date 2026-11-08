<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Product;
use App\Models\User;
use App\Support\RequirementParser;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RequirementPasteTest extends TestCase
{
    use RefreshDatabase;

    private const SHORT = <<<'TXT'
*Installation Requirement need from Customers*
Owner Name : মোহাম্মদ আবু সাঈদ।
Businesses Name: আব্দুল্লাহ ট্রেডার্স।
Business Address: ফায়ার সার্ভিস রোড ,নীলফামারী, সদর।
E-mail:
Phone Number :01521424001,
Nid Number:
Emergency Contact:01760621912
Business LOGO: if
Visiting Card: yes
Web site: if
Software price-5000
Advance-2000
Due-3000
Monthly charge-500
Date of confirmation-21-10-26
Date of installation-22-10-26
Online install(morning time)
TXT;

    private const FULL = <<<'TXT'
*Installation Requirement need from Customers*
Owner Name : ABUL HASAN
Businesses Name:  Shila's Gallery
Business Addresse: Simanto Tower, Level 02, Shop No. 2020 – Jalkuri, Fatullah, Narayanganj
Email : mdabulhasan115843@gmail.com
Phone Number : 01898904286
Nid Number: 8715171669
Emergency Contact: 01898904293
Business LOGO:
Visiting Card: if
Web site: https://www.facebook.com/share/18JzEyzdT6/
Barcode scanner - 2500/-
Barcode stand -1200/-
Barcode printer -8500/-
Barcode sticker -1000/- (5 piece)
Receipt printer -7500/-
Receipt role - 800/- (8 piece)
Cash drawer -6500/-
Desktop - 26000/-
Software - 10000/-
Total - 64000/-
Advance - 5000/-
Due- 59000/-
Monthly charge- 500/-
If yearly- 5000/-
Date of confirmation- 21-10-2026
Date of installation- 27-10-2026
TXT;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_short_requirement_in_bangla(): void
    {
        $r = (new RequirementParser)->parse(self::SHORT);

        $this->assertSame('মোহাম্মদ আবু সাঈদ', $r['fields']['owner_name']);
        $this->assertSame('আব্দুল্লাহ ট্রেডার্স', $r['fields']['business_name']);
        $this->assertSame('Nilphamari', $r['fields']['district']);
        $this->assertSame('01521424001', $r['fields']['phone']);
        $this->assertSame('01760621912', $r['fields']['emergency_contact']);
        $this->assertFalse($r['fields']['logo_received']);
        $this->assertTrue($r['fields']['card_received']);
        $this->assertArrayNotHasKey('website', $r['fields']);
        $this->assertArrayNotHasKey('email', $r['fields']);
        $this->assertEquals(5000, $r['fields']['software_price']);
        $this->assertEquals(2000, $r['fields']['advance']);
        $this->assertEquals(500, $r['fields']['maintenance_fee']);
        $this->assertSame('2026-10-21', $r['fields']['sale_date']);
        $this->assertSame('2026-10-22', $r['fields']['install_date']);
        $this->assertSame('Online install(morning time)', $r['fields']['install_note']);
        $this->assertSame([], $r['items']);
        $this->assertSame([], $r['warnings'], 'Due 3000 matches 5000 minus 2000.');
    }

    public function test_full_requirement_with_devices_adds_up(): void
    {
        $r = (new RequirementParser)->parse(self::FULL);

        $this->assertSame('ABUL HASAN', $r['fields']['owner_name']);
        $this->assertSame("Shila's Gallery", $r['fields']['business_name']);
        $this->assertSame('Narayanganj', $r['fields']['district']);
        $this->assertSame('mdabulhasan115843@gmail.com', $r['fields']['email']);
        $this->assertSame('8715171669', $r['fields']['nid_number']);
        $this->assertSame('https://www.facebook.com/share/18JzEyzdT6/', $r['fields']['website']);
        $this->assertSame('2026-10-27', $r['fields']['install_date']);

        $names = array_column($r['items'], 'name');
        $this->assertSame(['Barcode Scanner', 'Barcode Stand', 'Barcode Printer', 'Barcode Sticker, 5 pcs', 'Receipt Printer', 'POS Roll, 8 pcs', 'Cash Drawer', 'Desktop'], $names);
        $this->assertTrue(collect($r['items'])->every('matched'));
        $this->assertEquals(54000, array_sum(array_column($r['items'], 'unit_price')));

        // Total and due agree; only the yearly option is pointed out.
        $this->assertCount(1, $r['warnings']);
        $this->assertStringContainsString('yearly', $r['warnings'][0]);
    }

    public function test_mismatched_total_is_flagged(): void
    {
        $r = (new RequirementParser)->parse("Owner Name: X\nPhone Number: 01711111111\nDesktop - 26000\nSoftware - 10000\nTotal - 40000\nDate of installation- 27-10-2026");

        $this->assertStringContainsString('total Tk 40,000', $r['warnings'][0]);
    }

    public function test_parse_endpoint_and_save_needs_the_check_box(): void
    {
        $sales = (new User(['name' => 'Seller', 'email' => 's@test.local', 'password' => 'Secret123456']))->forceFill(['role' => Role::Sales, 'is_active' => true]);
        $sales->save();

        $parsed = $this->actingAs($sales)->postJson('/deals/parse', ['text' => self::FULL])->assertOk()->json();

        $payload = $parsed['fields'] + [
            'requirement_text' => self::FULL,
            'items' => array_map(fn ($i) => array_intersect_key($i, array_flip(['product_id', 'name', 'quantity', 'unit_price'])), $parsed['items']),
            'branches' => 1,
            'sale_date' => '2026-10-21',
        ];

        $this->actingAs($sales)->postJson('/deals', $payload)->assertStatus(422)->assertJsonValidationErrors('checked_ok');

        $this->actingAs($sales)->postJson('/deals', $payload + ['checked_ok' => 1])->assertOk();

        $deal = Deal::with('customer', 'items')->sole();
        $this->assertEquals(64000, $deal->total);
        $this->assertEquals(5000, $deal->paid_total);
        $this->assertEquals(59000, $deal->due);
        $this->assertCount(8, $deal->items);
        // The NID stays only on the client, encrypted; the kept message shows its last 4 digits.
        $this->assertSame(str_replace('8715171669', '******1669', self::FULL), $deal->requirement_text);
        $this->assertSame('8715171669', $deal->customer->nid_number);
        $this->assertSame('01898904293', $deal->customer->emergency_contact);
        $this->assertTrue($deal->customer->requirements()['NID']);
        $this->assertSame(1, Customer::count());
    }

    public function test_engineers_cannot_use_the_parser(): void
    {
        $engineer = (new User(['name' => 'Eng', 'email' => 'e@test.local', 'password' => 'Secret123456']))->forceFill(['role' => Role::Engineer, 'is_active' => true]);
        $engineer->save();

        $this->actingAs($engineer)->postJson('/deals/parse', ['text' => self::SHORT])->assertForbidden();
    }

    private const WHATSAPP = <<<'TXT'
*Installation Requirement need from Customers*
Owner Name : Nur Muhammed noman
Businesses Name:Vai Vai stor
Business Address:Narayanpur,Chauddagram, cumilla...
E-mail:
Phone Number :01829752238
Nid Number:
Emergency Contact:
Business LOGO: if
Visiting Card: if
Web site: if
Device:
Computer full setup:22000
Barcode printer: 7700
Receipt printer: 7000
Scanner: 2300
Stand: 1000
Cash drawer: 8,500
Total device: 49,100
Software price-8000
Advance-1000
Total due:55,500
Monthly charge-500
Date of confirmation-24-10-26
Date of installation-25-10-26
Sale by Anu
TXT;

    public function test_whatsapp_requirement_reads_every_line(): void
    {
        $anu = $this->member('Anu', Role::Sales);
        $r = (new RequirementParser)->parse(self::WHATSAPP);

        $this->assertSame($anu->id, $r['fields']['sold_by']);
        $this->assertSame('Vai Vai stor', $r['fields']['business_name']);
        $this->assertSame('Cumilla', $r['fields']['district']);
        $this->assertSame('2026-10-25', $r['fields']['install_date']);
        $this->assertSame(['Desktop', 'Barcode Printer', 'Receipt Printer', 'Barcode Scanner', 'Barcode Stand', 'Cash Drawer'], array_column($r['items'], 'name'));
        $this->assertArrayNotHasKey('install_note', $r['fields'], '"Device:" and "Sale by" are not notes.');

        // "Total due" is the due, which adds up; the devices total in the message is 600 off.
        $this->assertSame(['The message says devices total Tk 49,100, but the device prices add up to Tk 48,500.'], $r['warnings']);
    }

    public function test_sales_staff_keep_their_own_name_on_the_sale(): void
    {
        $this->member('Anu', Role::Sales);
        $other = $this->member('Rifat', Role::Sales);

        $r = (new RequirementParser)->parse("Owner Name: X\nSale by Anu", $other);

        $this->assertArrayNotHasKey('sold_by', $r['fields']);
        $this->assertContains('The message says sold by Anu. The sale will be saved under your name.', $r['warnings']);
    }

    public function test_typos_bangla_and_new_devices(): void
    {
        $r = (new RequirementParser)->parse("Owner Name: Rahim\nPhone Number: 01711111111\nBarcod scaner - 2500\nরিসিট প্রিন্টার - 7000\nCash drowar: 6500\nups - 3500\nBranch: 2\nPhone 2: will give later\nSoftware - 10000\nDate of installation- 27-10-2026");

        $this->assertSame(['Barcode Scanner', 'Receipt Printer', 'Cash Drawer', 'UPS'], array_column($r['items'], 'name'));
        $this->assertSame([false, false, false, true], array_column($r['items'], 'new'));
        $this->assertSame(2, $r['fields']['branches']);
        $this->assertSame(['Phone 2: will give later'], $r['notes'], 'A known label with an unreadable value is kept, not dropped.');
        $this->assertContains('"UPS" is a new device. It will be added to the Devices list when you save.', $r['warnings']);
    }

    public function test_new_sale_adds_new_devices_to_the_list(): void
    {
        $manager = $this->member('Boss', Role::Manager);
        $sale = ['owner_name' => 'Rahim', 'phone' => '01711111111', 'sale_date' => '2026-10-21', 'software_price' => 8000, 'maintenance_fee' => 500, 'billing_cycle' => 'monthly', 'branches' => 1, 'sold_by' => $manager->id,
            'items' => [
                ['product_id' => '', 'name' => 'UPS', 'quantity' => 1, 'unit_price' => 3500],
                ['product_id' => '', 'name' => 'Thermal Paper, 5 pcs', 'quantity' => 1, 'unit_price' => 900],
            ]];

        $this->actingAs($manager)->postJson('/deals', $sale)->assertOk();

        $ups = Product::where('name', 'UPS')->sole();
        $this->assertEquals(0, $ups->price);
        $this->assertTrue($ups->is_active);
        $paper = Product::where('name', 'Thermal Paper')->sole();
        $this->assertSame([$ups->id, $paper->id], Deal::sole()->items->pluck('product_id')->all());

        // Editing an old sale never adds devices on its own.
        $deal = Deal::sole();
        $edit = ['items' => [['product_id' => '', 'name' => 'Old Monitor', 'quantity' => 1, 'unit_price' => 100]]] + $sale;
        unset($edit['advance']);
        $this->actingAs($manager)->putJson(route('deals.update', $deal), $edit)->assertOk();
        $this->assertFalse(Product::where('name', 'Old Monitor')->exists());
    }

    private function member(string $name, Role $role): User
    {
        $user = (new User(['name' => $name, 'email' => Str::slug($name).'@test.local', 'password' => 'Secret123456']))->forceFill(['role' => $role, 'is_active' => true]);
        $user->save();

        return $user;
    }
}
