<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrNew(['email' => 'admin@faraitltd.com']);
        if (! $admin->exists) {
            $admin->fill([
                'name' => 'Administrator',
                // Without SEED_ADMIN_PASSWORD a random password is used, so no known default ever ships.
                'password' => env('SEED_ADMIN_PASSWORD') ?: Str::password(20),
            ]);
            $admin->forceFill(['role' => Role::Admin, 'is_active' => true])->save();
        }

        // Prices from the sheet notes where known (scanner 2,500, barcode printer 9,000); set the rest under Devices.
        $devices = [
            'Barcode Scanner' => 2500, 'Barcode Printer' => 9000, 'Receipt Printer' => 0, 'Barcode Sticker' => 0,
            'Barcode Stand' => 0, 'POS Roll' => 0, 'Cash Drawer' => 0, 'Desktop' => 0, 'Laptop' => 0, 'A4 Printer' => 0,
        ];
        $order = 0;
        foreach ($devices as $name => $price) {
            Product::firstOrCreate(['name' => $name], ['price' => $price, 'sort_order' => $order += 10]);
        }

        foreach ([
            'site_name' => 'E Hishab',
            'default_maintenance_fee' => '500',
            'follow_up_days' => '3',
        ] as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
