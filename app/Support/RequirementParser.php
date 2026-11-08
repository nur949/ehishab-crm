<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Reads the "Installation Requirement need from Customers" message the sales
 * team sends on WhatsApp and turns it into sale form values. Line based: a
 * label, then ":" or "-", then the value. Priced lines that are not a known
 * label are devices (DeviceResolver); whatever is still left becomes an
 * install note, so nothing in the message is lost.
 *
 * Runs entirely on our server, so NID and phone numbers never leave it.
 */
class RequirementParser
{
    /** First matching rule wins, so specific labels come before general ones. */
    private const LABELS = [
        'nid' => '/\bnid\b|national ?id/',
        'emergency' => '/emergency/',
        'confirmed_on' => '/date ?of ?confirm|confirm(ation)? ?date|sale ?date/',
        'install_on' => '/date ?of ?install|install(ation)? ?date/',
        'seller' => '/sales? ?by|sale s by|sold ?by|sales ?(person|man)|seller|ref(erence)? ?by/',
        'business_type' => '/business ?type|type ?of ?business|business ?category/',
        'owner' => '/owner|client ?name|customer ?name|^name$/',
        'business' => '/business(es)? ?name|shop ?name|company ?name|^business$/',
        'address' => '/address|location/',
        'email' => '/e-?mail/',
        'phone' => '/phone|mobile|contact ?number|whats ?app|^number$/',
        'logo' => '/logo/',
        'card' => '/visiting|card/',
        'website' => '/web ?site|facebook|page ?link|^site$/',
        'software' => '/software|soft ?price/',
        'device_total' => '/total ?(device|hardware)|(device|hardware) ?total/',
        'due' => '/\bdue\b|balance/',
        'total' => '/^total|grand ?total/',
        'advance' => '/advance|paid/',
        'discount' => '/discount/',
        'branches' => '/branch|outlet/',
        'yearly' => '/yearly|per ?year|annual/',
        'monthly' => '/monthly|m ?charge|service ?charge|maintenance/',
    ];

    private const YES = ['yes', 'ok', 'done', 'ase', 'ache', 'received', 'dise', 'given', 'y'];

    private const BLANK = ['if', 'no', 'none', 'n/a', 'na', '-', 'nai', 'nei'];

    public function __construct(private ?DeviceResolver $devices = null)
    {
        $this->devices ??= new DeviceResolver;
    }

    public function parse(string $text, ?User $by = null): array
    {
        $fields = [];
        $numbers = [];
        $notes = [];
        $warnings = [];
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', $text) as $raw) {
            $line = trim(preg_replace('/\s+/u', ' ', str_replace(['*', '_'], '', $raw)));
            if ($line === '' || preg_match('/requirement|^installation ?requirement/i', $line)) {
                continue;
            }

            [$label, $value] = $this->split($line);
            if ($label === null) {
                $notes[] = $line;

                continue;
            }

            $key = $this->labelKey($label);
            if ($key !== null) {
                $this->applyOrNote($key, $value, $line, $fields, $numbers, $notes);

                continue;
            }

            // "Device:" with nothing after it only starts a list.
            if (trim($value, " \t:.-") === '') {
                continue;
            }

            $lines[] = ['label' => $label, 'value' => $value, 'line' => $line, 'amount' => $this->amount($value)];
        }

        $items = $this->devices($lines, $notes);

        $newSeller = null;
        if (isset($fields['seller'])) {
            $newSeller = $this->seller($fields, $warnings, $by);
        }
        if ($notes) {
            $fields['install_note'] = Str::limit(implode('. ', $notes), 490, '');
        }

        return [
            'fields' => $fields,
            'items' => $items,
            'notes' => $notes,
            'warnings' => [...$warnings, ...$this->warnings($fields, $items, $numbers)],
            // A name the team list does not have: the form offers to add them and leaves Sold by empty.
            'new_seller' => $newSeller,
        ];
    }

    /** Priced lines no label rule knew are devices; anything else is kept as a note. */
    private function devices(array $lines, array &$notes): array
    {
        $items = [];
        foreach ($lines as $line) {
            if ($line['amount'] === null || ! preg_match('/\p{L}/u', $line['label'])) {
                $notes[] = $line['line'];

                continue;
            }

            $product = $this->devices->match($line['label']);
            $items[] = $this->item($product?->name ?? $this->devices->newName($line['label']), $line['value'], $line['amount'], $product?->id);
        }

        return $items;
    }

    /** "Label : value", or "Label - value" when there is no colon. */
    private function split(string $line): array
    {
        if (preg_match("/^((?:sale['’]?s|sales?|sold)\\s*by)\\s+([^:\\-=]+)$/iu", $line, $m)) {
            return [trim($m[1]), trim($m[2])];
        }
        if (preg_match('/^([^:]{1,60}):\s*(.*)$/u', $line, $m)) {
            return [trim($m[1]), trim($m[2])];
        }
        if (preg_match('/^(\D{2,60}?)\s*[-=–—]+\s*(.*)$/u', $line, $m)) {
            return [trim($m[1]), trim($m[2])];
        }

        return [null, $line];
    }

    private function labelKey(string $label): ?string
    {
        $label = Str::lower(trim(preg_replace('/[^\p{L}\p{N} \-]/u', ' ', $label)));
        $label = preg_replace('/\s+/', ' ', $label);
        foreach (self::LABELS as $key => $pattern) {
            if (preg_match($pattern, $label)) {
                return $key;
            }
        }

        return null;
    }

    /** A known label whose value could not be read ("Phone: will give later") is kept as a note. */
    private function applyOrNote(string $key, string $value, string $line, array &$fields, array &$numbers, array &$notes): void
    {
        $before = [$fields, $numbers];
        $this->apply($key, $value, $fields, $numbers);
        if ([$fields, $numbers] === $before && ! $this->isBlank($value)) {
            $notes[] = $line;
        }
    }

    private function isBlank(string $value): bool
    {
        $clean = trim($value, " \t,.;");

        return $clean === '' || in_array(Str::lower($clean), self::BLANK, true);
    }

    private function apply(string $key, string $value, array &$fields, array &$numbers): void
    {
        $clean = trim($value, " \t,.;");
        $blank = $this->isBlank($value);

        switch ($key) {
            case 'owner':
            case 'business':
            case 'address':
            case 'business_type':
                if (! $blank) {
                    $fields[['owner' => 'owner_name', 'business' => 'business_name', 'address' => 'address', 'business_type' => 'business_type'][$key]] = Str::limit(rtrim($clean, '।. '), 190, '');
                }
                if ($key === 'address' && ! $blank && ($district = $this->district($clean))) {
                    $fields['district'] = $district;
                }
                break;

            case 'seller':
                if (! $blank) {
                    $fields['seller'] = $clean;
                }
                break;

            case 'email':
                if (filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                    $fields['email'] = Str::lower($clean);
                }
                break;

            case 'phone':
                $phones = $this->phones($clean);
                if ($phones) {
                    $fields['phone'] = array_shift($phones);
                    if ($phones) {
                        $fields['alt_phone'] = implode(', ', $phones);
                    }
                }
                break;

            case 'emergency':
                if ($phones = $this->phones($clean)) {
                    $fields['emergency_contact'] = $phones[0];
                }
                break;

            case 'nid':
                $digits = preg_replace('/\D/', '', $this->latinDigits($clean));
                if (strlen($digits) >= 10) {
                    $fields['nid_number'] = $digits;
                }
                break;

            case 'logo':
            case 'card':
                $fields[$key === 'logo' ? 'logo_received' : 'card_received'] = in_array(Str::lower($clean), self::YES, true);
                break;

            case 'website':
                if (preg_match('#https?://\S+#i', $clean, $m)) {
                    $fields['website'] = $m[0];
                } elseif (preg_match('#^(www\.)?[a-z0-9\-]+\.[a-z]{2,}(/\S*)?$#i', $clean)) {
                    $fields['website'] = 'https://'.$clean;
                }
                break;

            case 'software':
            case 'advance':
            case 'discount':
                if (($amount = $this->amount($clean)) !== null) {
                    $fields[$key === 'software' ? 'software_price' : $key] = $amount;
                }
                break;

            case 'branches':
                if (($amount = $this->amount($clean)) !== null && $amount >= 1) {
                    $fields['branches'] = (int) $amount;
                }
                break;

            case 'monthly':
                if (($amount = $this->amount($clean)) !== null) {
                    $fields['maintenance_fee'] = $amount;
                    $fields['billing_cycle'] = 'monthly';
                }
                break;

            case 'yearly':
            case 'total':
            case 'due':
            case 'device_total':
                if (($amount = $this->amount($clean)) !== null) {
                    $numbers[$key] = $amount;
                }
                break;

            case 'confirmed_on':
            case 'install_on':
                if ($date = $this->date($clean)) {
                    $fields[$key === 'confirmed_on' ? 'sale_date' : 'install_date'] = $date;
                }
                break;
        }

        // A yearly charge with no monthly one becomes the plan itself.
        if ($key === 'yearly' && isset($numbers['yearly']) && ! isset($fields['maintenance_fee'])) {
            $fields['maintenance_fee'] = $numbers['yearly'];
            $fields['billing_cycle'] = 'yearly';
        }
    }

    /**
     * "Sale by Anu" becomes the Sold by choice when Anu is on the team. Returns the written
     * name when nobody on the team matches, so a manager can add them from the form.
     */
    private function seller(array &$fields, array &$warnings, ?User $by): ?string
    {
        $written = Str::limit(trim($fields['seller'], " \t.,;:-"), 120, '');
        unset($fields['seller']);
        if ($written === '') {
            return null;
        }

        // Same people as the Sold by list, which keeps staff without a login; on a shared name the one who can log in wins.
        $sellers = collect(User::sellers()->orderByDesc('is_active')->orderBy('name')->pluck('name', 'id')->all())
            ->map(fn ($name) => Str::lower(trim($name)));
        $wanted = Str::lower($written);
        $firstWord = fn (string $name) => Str::before($name, ' ');
        // Full name, then the first name either way round ("Anu" for Anu Akter, "Anu Akter" for Anu).
        $id = $sellers->search($wanted)
            ?: $sellers->search(fn ($name) => $firstWord($name) === $wanted)
            ?: $sellers->search(fn ($name) => $name === $firstWord($wanted))
            ?: $sellers->search(fn ($name) => $firstWord($name) === $firstWord($wanted));

        if (! $id) {
            $warnings[] = "The message says sold by \"{$written}\", who is not on the team yet. Add them as a salesperson or pick the seller.";

            return $written;
        }
        $name = User::whereKey($id)->value('name');
        if ($by && ! $by->isManager() && $by->id !== $id) {
            $warnings[] = "The message says sold by {$name}. The sale will be saved under your name.";

            return null;
        }
        $fields['sold_by'] = $id;

        return null;
    }

    private function item(string $name, string $value, float $amount, ?int $productId): array
    {
        // "(5 piece)" is part of the price, so it stays in the name and quantity stays 1.
        if (preg_match('/(\d+)\s*(piece|pcs|pc|ta|pis)/iu', $this->latinDigits($value), $m)) {
            $name .= ', '.$m[1].' pcs';
        }

        return [
            'product_id' => $productId,
            'name' => Str::limit($name, 120, ''),
            'quantity' => 1,
            'unit_price' => $amount,
            'matched' => (bool) $productId,
            'new' => ! $productId,
        ];
    }

    private function warnings(array $fields, array $items, array $numbers): array
    {
        $warnings = [];
        $hardware = array_sum(array_column($items, 'unit_price'));
        $total = max(0, (float) ($fields['software_price'] ?? 0) + $hardware - (float) ($fields['discount'] ?? 0));
        $advance = (float) ($fields['advance'] ?? 0);

        foreach (['owner_name' => 'owner name', 'phone' => 'phone number', 'software_price' => 'software price'] as $field => $label) {
            if (! isset($fields[$field])) {
                $warnings[] = "No {$label} found. Type it in.";
            }
        }
        if (isset($numbers['device_total']) && abs($numbers['device_total'] - $hardware) > 0.5) {
            $warnings[] = 'The message says devices total '.money($numbers['device_total']).', but the device prices add up to '.money($hardware).'.';
        }
        if (isset($numbers['total']) && abs($numbers['total'] - $total) > 0.5) {
            $warnings[] = 'The message says total '.money($numbers['total']).', but software and devices add up to '.money($total).'.';
        }
        if (isset($numbers['due']) && abs($numbers['due'] - max(0, $total - $advance)) > 0.5) {
            $warnings[] = 'The message says due '.money($numbers['due']).', but total minus advance is '.money(max(0, $total - $advance)).'.';
        }
        if (isset($numbers['yearly'], $fields['billing_cycle']) && $fields['billing_cycle'] === 'monthly') {
            $warnings[] = 'The client may pay yearly instead: '.money($numbers['yearly']).' a year. Monthly is filled in; switch if they chose yearly.';
        }
        if (! isset($fields['install_date'])) {
            $warnings[] = 'No installation date found.';
        }
        foreach ($items as $item) {
            if ($item['new']) {
                $warnings[] = '"'.$item['name'].'" is a new device. It will be added to the Devices list when you save.';
            }
        }

        return $warnings;
    }

    private function amount(string $value): ?float
    {
        $value = str_replace(',', '', $this->latinDigits($value));

        return preg_match('/\d+(\.\d+)?/', $value, $m) ? (float) $m[0] : null;
    }

    private function phones(string $value): array
    {
        preg_match_all('/(?:\+?88)?0?1[3-9][\d\s\-]{8,11}/', $this->latinDigits($value), $m);

        return collect($m[0])
            ->map(fn ($p) => Customer::normalizePhone($p))
            ->filter(fn ($p) => $p && strlen($p) === 11)
            ->unique()->values()->all();
    }

    /** d-m-yy, d/m/yyyy, d.m.yy, read day first as the team writes them. */
    private function date(string $value): ?string
    {
        if (! preg_match('/(\d{1,2})\s*[\-\/.]\s*(\d{1,2})\s*[\-\/.]\s*(\d{2,4})/', $this->latinDigits($value), $m)) {
            return null;
        }
        $year = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];

        return checkdate((int) $m[2], (int) $m[1], $year) ? Carbon::create($year, (int) $m[2], (int) $m[1])->toDateString() : null;
    }

    private function district(string $address): ?string
    {
        return Districts::guess($address);
    }

    private function latinDigits(string $value): string
    {
        return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
