<?php

namespace App\Console\Commands;

use App\Enums\BillingCycle;
use App\Enums\DealStatus;
use App\Enums\FollowUpKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Product;
use App\Models\User;
use App\Support\Activity;
use App\Support\XlsxReader;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads the old "POS Schedule" workbook: one sheet of sales and one of
 * installs per month, plus the running "Pending Install" call list. The same
 * client appears on several sheets, so rows are merged by phone number with
 * newer sheets winning. Running it again updates instead of duplicating.
 */
class ImportSheet extends Command
{
    protected $signature = 'crm:import {path : Path to the .xlsx file} {--year=2026 : Year used when a date has none} {--dry-run : Parse and report without saving}';

    protected $description = 'Import sales and installs from the POS Schedule spreadsheet';

    private const HEADERS = [
        'dateofsale' => 'sale_date', 'saledate' => 'sale_date',
        'installdate' => 'install',
        'customername' => 'owner', 'clintename' => 'owner',
        'businessname' => 'business', 'bsinessname' => 'business',
        'number' => 'phone',
        'device' => 'device',
        'location' => 'address', 'address' => 'address',
        'soldby' => 'seller', 'salename' => 'seller',
        'softprice' => 'price', 'softp' => 'price',
        'mcharge' => 'mcharge', 'monthlyc' => 'mcharge',
        'advance' => 'advance',
        'nameofeng' => 'engineer',
        'status' => 'status', 'stage' => 'status',
        'update' => 'update', 'updatenote' => 'update',
    ];

    private const PEOPLE_ALIASES = [
        'avishek' => 'Abishek', 'abishek' => 'Abishek', 'avisekh' => 'Abishek',
        'shohag' => 'Sohag', 'sohag' => 'Sohag', 'sohagh' => 'Sohag',
        'akhil' => 'Akhil', 'akhill' => 'Akhil', 'akil' => 'Akhil',
        'jothi' => 'Jothi', 'joty' => 'Jothi', 'jyoti' => 'Jothi',
        'shohog' => 'Sohag', 'sotabdi' => 'Satabdi', 'maruffa' => 'Marufa', 'masum vi' => 'Masum', 'rafii' => 'Rafi',
        'musfiq' => 'Musfiq', 'mushfiq' => 'Musfiq', 'musfiqur' => 'Musfiq', 'mosfiqur' => 'Musfiq',
        'mahadi' => 'Mahadi', 'mahodi' => 'Mahadi', 'mobasser' => 'Mobasser', 'mobasher hossain' => 'Mobasser',
    ];

    private const NOT_PEOPLE = ['done', 'office', 'not rcvd', 'not rcved', 'date dibe', 'fmly prb', 'jhemala', 'null', 'online', 'no', 'nne', 'customize', 'cabcel', 'cancel', 'reseller'];

    private const DEVICES = [
        'bs' => 'Barcode Scanner', 'bc' => 'Barcode Scanner', 'barcode scanner' => 'Barcode Scanner', 'bercode scanner' => 'Barcode Scanner', 'brcode scaner' => 'Barcode Scanner',
        'bp' => 'Barcode Printer', 'barcode printer' => 'Barcode Printer',
        'rp' => 'Receipt Printer', 'rpr' => 'Receipt Printer', 'receipt printer' => 'Receipt Printer',
        'bst' => 'Barcode Sticker', 'barcode sticker' => 'Barcode Sticker',
        'barcode stand' => 'Barcode Stand',
        'pos roll' => 'POS Roll', 'rroll' => 'POS Roll', 'therma roll' => 'POS Roll',
        'cash' => 'Cash Drawer', 'cash drawer' => 'Cash Drawer',
        'pc' => 'Desktop', 'desktop' => 'Desktop',
        'l' => 'Laptop', 'laptop' => 'Laptop',
        'a4 printer' => 'A4 Printer',
    ];

    private const MONTHS = ['january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'jun' => 6, 'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12];

    private int $year;

    /** @var array<string, array> merged records keyed by phone or name */
    private array $records = [];

    /** @var array<string, array{seller: bool, engineer: bool}> */
    private array $people = [];

    public function handle(): int
    {
        $path = $this->argument('path');
        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }
        $this->year = (int) $this->option('year');
        // Thousands of imported rows are not staff activity.
        Activity::$enabled = false;

        // Workbook order is newest first; read oldest first so newer sheets overwrite.
        $sheets = array_reverse(XlsxReader::read($path), true);
        foreach ($sheets as $name => $rows) {
            $count = $this->readSheet($name, $rows);
            $this->line(sprintf('  %-32s %d rows', $name, $count));
        }

        $this->info(count($this->records).' unique sales from '.count($sheets).' sheets, '.count($this->people).' team members.');
        if ($this->option('dry-run')) {
            $this->line('Team: '.collect($this->people)->map(fn ($seen, $name) => $name.($seen['engineer'] ? ($seen['seller'] ? ' (both)' : ' (eng)') : ''))->implode(', '));

            return self::SUCCESS;
        }

        $created = DB::transaction(fn () => $this->save());
        $this->info("Saved. {$created['new']} new sales, {$created['updated']} updated.");

        return self::SUCCESS;
    }

    private function readSheet(string $name, array $rows): int
    {
        $map = null;
        $count = 0;
        $isCallList = str_contains(strtolower($name), 'pending');
        $sheetMonth = $this->sheetMonth($name);

        foreach ($rows as $cells) {
            if ($map === null) {
                $map = $this->headerMap($cells);

                continue;
            }

            $row = [];
            $extra = [];
            foreach ($cells as $col => $value) {
                $value = trim(str_replace(["\r", "\n"], ' ', $value));
                if (isset($map[$col])) {
                    $row[$map[$col]] = $value;
                } elseif ($value !== '' && ! is_numeric($value)) {
                    $extra[] = $value;
                }
            }

            $phones = $this->phones($row['phone'] ?? '');
            $owner = $this->clean($row['owner'] ?? '');
            if (! $phones && $owner === '') {
                continue;
            }
            $key = $phones[0] ?? 'name:'.Str::lower($owner.'|'.($row['business'] ?? ''));
            $count++;

            $this->merge($key, $row, $extra, $phones, $owner, $sheetMonth, $isCallList);
        }

        return $count;
    }

    private function headerMap(array $cells): ?array
    {
        $map = [];
        foreach ($cells as $col => $label) {
            $norm = preg_replace('/[^a-z]/', '', strtolower($label));
            if (isset(self::HEADERS[$norm])) {
                $map[$col] = self::HEADERS[$norm];
            }
        }

        return in_array('owner', $map, true) ? $map : null;
    }

    private function merge(string $key, array $row, array $extra, array $phones, string $owner, ?int $sheetMonth, bool $isCallList): void
    {
        $rec = $this->records[$key] ?? ['notes' => [], 'devices' => [], 'phones' => [], 'call_list' => false];

        $set = function (string $field, $value) use (&$rec) {
            if ($value !== null && $value !== '' && $value !== []) {
                $rec[$field] = $value;
            }
        };

        $set('owner', $owner);
        $set('business', $this->clean($row['business'] ?? '', ['online', 'not rcved', '-']));
        $rec['phones'] = array_values(array_unique([...$phones, ...$rec['phones']]));
        $set('address', $this->clean($row['address'] ?? '', ['null', '-', 'online']));

        $saleDate = $this->date($row['sale_date'] ?? '')
            ?? ($sheetMonth ? Carbon::create($this->year, $sheetMonth, 1) : null);
        // A sale cannot be in the future; a mistyped date falls back to the sheet's own month.
        if ($saleDate?->gt(today()) && $sheetMonth) {
            $saleDate = Carbon::create($this->year, $sheetMonth, min($saleDate->day, Carbon::create($this->year, $sheetMonth)->daysInMonth));
        }
        $set('sale_date', $rec['sale_date'] ?? $saleDate);

        $install = $row['install'] ?? '';
        if ($date = $this->date($install)) {
            $rec['install_date'] = $date;
        } elseif ($this->clean($install, ['peinding', 'pending', '-']) !== '') {
            $rec['install_note'] = $this->clean($install);
        }

        [$price, , , $priceNote] = $this->money($row['price'] ?? '');
        $set('price', $price);
        if ($priceNote) {
            $rec['notes'][] = 'Price in sheet: '.$priceNote;
        }

        if (($row['mcharge'] ?? '') !== '') {
            [$fee, $cycle, $branches, $feeNote] = $this->money($row['mcharge']);
            $rec['fee'] = $fee ?? 0;
            $rec['cycle'] = $cycle;
            $rec['branches'] = $branches;
            if ($feeNote) {
                $rec['notes'][] = 'Maintenance charge in sheet: '.$feeNote;
            }
        }

        [$advance] = $this->money($row['advance'] ?? '');
        $set('advance', $advance);

        $set('devices', $this->devices($row['device'] ?? ''));

        if ($seller = $this->person($row['seller'] ?? '', 'seller')) {
            $rec['seller'] = $seller;
        }
        $engineerCell = $row['engineer'] ?? '';
        if ($engineer = $this->person($engineerCell, 'engineer')) {
            $rec['engineer'] = $engineer;
        } elseif ($this->clean($engineerCell, ['-', 'done']) !== '' && ! is_numeric($engineerCell)) {
            $rec['notes'][] = $this->clean($engineerCell);
        }

        if (($row['status'] ?? '') !== '') {
            $rec['status'] = $row['status'];
        }

        foreach ([$row['update'] ?? '', ...$extra] as $text) {
            $text = $this->clean($text);
            // Skip blanks and the "who updated" column ("sohag sir").
            if ($text === '' || preg_match('/^[a-z]+ sir$/i', $text)) {
                continue;
            }
            if (preg_match('/^nid\s+(ase|nai)/i', $text, $m)) {
                $rec['nid'] = strtolower($m[1]) === 'ase';

                continue;
            }
            $rec['notes'][] = $text;
        }

        $rec['call_list'] = $rec['call_list'] || $isCallList;
        $this->records[$key] = $rec;
    }

    private function save(): array
    {
        $users = $this->saveUsers();
        $products = Product::pluck('id', 'name');
        $result = ['new' => 0, 'updated' => 0];

        foreach ($this->records as $rec) {
            $phone = $rec['phones'][0] ?? null;
            $customer = ($phone ? Customer::where('phone', $phone)->first() : null)
                ?? Customer::where('owner_name', $rec['owner'] ?? null)->where('business_name', $rec['business'] ?? null)->first()
                ?? new Customer;
            $customer->fill(array_filter([
                'owner_name' => $rec['owner'] ?? null,
                'business_name' => $rec['business'] ?? null,
                'phone' => $phone,
                'alt_phone' => implode(', ', array_slice($rec['phones'], 1)) ?: null,
                'address' => $rec['address'] ?? null,
            ], fn ($v) => $v !== null));
            if (isset($rec['nid'])) {
                $customer->nid_received = $rec['nid'];
            }
            $customer->save();

            $saleDate = $rec['sale_date'] ?? today();
            $deal = Deal::firstOrNew(['customer_id' => $customer->id, 'sale_date' => $saleDate->toDateString()]);
            $result[$deal->exists ? 'updated' : 'new']++;

            $status = $this->status($rec);
            $deal->fill([
                'sold_by' => $users[$rec['seller'] ?? ''] ?? null,
                'engineer_id' => $users[$rec['engineer'] ?? ''] ?? null,
                'software_price' => $rec['price'] ?? 0,
                'maintenance_fee' => $rec['fee'] ?? 0,
                'billing_cycle' => $rec['cycle'] ?? BillingCycle::Monthly,
                'branches' => $rec['branches'] ?? 1,
                'install_date' => $rec['install_date'] ?? null,
                'install_note' => isset($rec['install_note']) ? Str::limit($rec['install_note'], 490) : null,
            ]);
            $deal->status = $status;
            $deal->installed_at = $status === DealStatus::Installed ? ($rec['install_date'] ?? $saleDate) : null;
            $deal->cancel_reason = $status === DealStatus::Cancelled ? Str::limit(last($rec['notes']) ?: 'Cancelled in the sheet', 250) : null;
            $deal->next_follow_up_on = $status->isOpen() ? $this->nextCall($rec) : null;
            $deal->save();

            $deal->items()->delete();
            foreach ($rec['devices'] as $device) {
                $deal->items()->create(['product_id' => $products[$device] ?? null, 'name' => $device, 'quantity' => 1, 'unit_price' => 0, 'line_total' => 0]);
            }

            if (($rec['advance'] ?? 0) > 0 && ! $deal->payments()->where('type', PaymentType::Advance)->exists()) {
                $deal->payments()->create([
                    'type' => PaymentType::Advance, 'method' => PaymentMethod::Cash, 'amount' => $rec['advance'],
                    'paid_on' => $saleDate, 'note' => 'Imported from sheet',
                ]);
            }

            // The sheet only tracks the advance. A finished install was collected on site, so the rest is booked then.
            $deal->refreshTotals();
            if ($status === DealStatus::Installed && $deal->due > 0 && ! $deal->payments()->where('type', PaymentType::Collection)->exists()) {
                $deal->payments()->create([
                    'type' => PaymentType::Collection, 'method' => PaymentMethod::Cash, 'amount' => $deal->due,
                    'paid_on' => $deal->installed_at, 'note' => 'Assumed paid at installation (not in the sheet)',
                ]);
            }

            $existing = $deal->followUps()->pluck('body')->all();
            foreach (array_unique($rec['notes']) as $note) {
                if (! in_array($note, $existing, true)) {
                    $deal->followUps()->create(['kind' => FollowUpKind::Note, 'body' => Str::limit($note, 1990)]);
                }
            }

            $deal->refreshTotals();
        }

        return $result;
    }

    /** One account per person in the sheet, switched off until an admin gives it an email and password. */
    private function saveUsers(): array
    {
        $ids = [];
        foreach ($this->people as $name => $seen) {
            $email = Str::slug($name).'@staff.local';
            $user = User::where('name', $name)->orWhere('email', $email)->first();
            if (! $user) {
                $user = new User(['name' => $name, 'email' => $email, 'password' => Str::password(24)]);
                $user->forceFill([
                    'role' => match (true) {
                        $seen['seller'] && $seen['engineer'] => Role::Manager,
                        $seen['engineer'] => Role::Engineer,
                        default => Role::Sales,
                    },
                    'is_active' => false,
                ])->save();
            }
            $ids[$name] = $user->id;
        }

        return $ids;
    }

    private function status(array $rec): DealStatus
    {
        $raw = Str::lower(trim($rec['status'] ?? ''));

        return match (true) {
            $raw === 'done' => DealStatus::Installed,
            str_starts_with($raw, 'canc') || str_starts_with($raw, 'cenc') => DealStatus::Cancelled,
            $raw === 'pp' => DealStatus::OnHold,
            str_contains($raw, 'ongoing') => DealStatus::InProgress,
            str_starts_with($raw, 'assin') || str_starts_with($raw, 'assign') => DealStatus::Scheduled,
            isset($rec['install_date'], $rec['engineer']) && $rec['install_date']->gte(today()) => DealStatus::Scheduled,
            default => DealStatus::Pending,
        };
    }

    /** Clients on the pending call list are due a call now; others wait for their install date. */
    private function nextCall(array $rec): ?Carbon
    {
        if (isset($rec['install_date']) && $rec['install_date']->gte(today())) {
            return $rec['install_date'];
        }

        return $rec['call_list'] ? today() : null;
    }

    private function person(string $raw, string $role): ?string
    {
        $name = Str::lower(trim(preg_replace('/\s+sir\.?$/i', '', trim($raw)), " .\t"));
        if ($name === '' || in_array($name, self::NOT_PEOPLE, true) || ! preg_match('/^[a-z][a-z .]{1,24}$/', $name) || str_word_count($name) > 2) {
            return null;
        }
        $name = self::PEOPLE_ALIASES[$name] ?? Str::title($name);
        $this->people[$name] ??= ['seller' => false, 'engineer' => false];
        $this->people[$name][$role] = true;

        return $name;
    }

    private function phones(string $raw): array
    {
        return collect(preg_split('/[,\/;]+/', $raw))
            ->map(fn ($p) => Customer::normalizePhone($p))
            ->filter(fn ($p) => $p && strlen($p) >= 10)
            ->unique()->values()->all();
    }

    /**
     * Sheet dates are typed day-month-year. Ones Google Sheets understood were
     * stored as serial numbers read month-first, so day and month are swapped back.
     * Every sheet covers one year, so typed years (26, 2026, the odd 21) are replaced by --year.
     */
    private function date(string $raw): ?Carbon
    {
        $raw = trim($raw);
        if (is_numeric($raw) && (float) $raw > 30000 && (float) $raw < 60000) {
            $d = Carbon::create(1899, 12, 30)->addDays((int) $raw);
            $day = $d->day <= 12 ? $d->month : $d->day;
            $month = $d->day <= 12 ? $d->day : $d->month;

            return checkdate($month, $day, $this->year) ? Carbon::create($this->year, $month, $day) : null;
        }
        if (preg_match('/^(\d{1,2})[\-\/.](\d{1,2})[\-\/.](\d{2,4})$/', $raw, $m)) {
            return checkdate((int) $m[2], (int) $m[1], $this->year) ? Carbon::create($this->year, (int) $m[2], (int) $m[1]) : null;
        }

        return null;
    }

    /** @return array{0: ?float, 1: BillingCycle, 2: int, 3: ?string} amount, cycle, branches, original text when it was not a plain number */
    private function money(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '' || $raw === '-') {
            return [null, BillingCycle::Monthly, 1, null];
        }
        if (is_numeric($raw)) {
            return [(float) $raw, BillingCycle::Monthly, 1, null];
        }
        $lower = Str::lower($raw);
        preg_match('/\d[\d,]*/', $raw, $m);
        $amount = isset($m[0]) ? (float) str_replace(',', '', $m[0]) : null;
        $cycle = preg_match('/-y\b|year/', $lower) ? BillingCycle::Yearly : BillingCycle::Monthly;
        $branches = preg_match('/(\d+)\s*b\b/', $lower, $b) ? max(1, (int) $b[1]) : 1;

        return [$amount, $cycle, $branches, $raw];
    }

    private function devices(string $raw): array
    {
        $found = [];
        foreach (preg_split('/[,\/]+/', Str::lower($raw)) as $token) {
            $token = trim(preg_replace('/[-\s]*\d+\s*(ta)?$/', '', trim($token)));
            if (isset(self::DEVICES[$token])) {
                $found[] = self::DEVICES[$token];
            }
        }

        return array_values(array_unique($found));
    }

    private function clean(string $value, array $empty = []): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value), " \t,.");

        return in_array(Str::lower($value), $empty, true) ? '' : $value;
    }

    private function sheetMonth(string $name): ?int
    {
        foreach (self::MONTHS as $month => $n) {
            if (str_contains(Str::lower($name), $month)) {
                return $n;
            }
        }

        return null;
    }
}
