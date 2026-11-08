<?php

namespace App\Actions;

use App\Enums\DealStatus;
use App\Enums\FollowUpKind;
use App\Enums\PaymentType;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\InstallNotice;
use App\Support\EngineerPlanner;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a sale together with its client, devices and (on create)
 * the advance taken at the time of sale.
 */
class SaveDeal
{
    public function __construct(private AssignEngineer $engineers, private EngineerPlanner $planner) {}

    private const CUSTOMER_FIELDS = ['owner_name', 'business_name', 'phone', 'alt_phone', 'email', 'address', 'district', 'business_type', 'emergency_contact', 'website', 'logo_received', 'card_received'];

    private const DEAL_FIELDS = ['sold_by', 'sale_date', 'software_price', 'discount', 'maintenance_fee', 'billing_cycle', 'branches', 'install_date', 'install_note', 'notes', 'requirement_text'];

    public function handle(array $data, User $by, ?Deal $deal = null): Deal
    {
        return DB::transaction(function () use ($data, $by, $deal) {
            $isNew = ! $deal;
            // Locks first (the sale, then its engineer), before any plain read; see EngineerPlanner::hold().
            if ($deal) {
                $deal = Deal::lockForUpdate()->findOrFail($deal->id);
            }
            $this->planner->hold(array_key_exists('engineer_id', $data) ? (int) $data['engineer_id'] : ($deal ? $this->planner->holder($deal) : null));
            $deal ??= new Deal;
            $before = $this->planner->snapshot($deal);
            // Some imported sales were already paid past their total; editing other fields must still work.
            $overpaidBefore = $deal->exists && $deal->paid_total > $deal->total + 0.009;
            $paidBefore = (float) $deal->paid_total;
            $totalBefore = (float) $deal->total;

            $customer = $this->saveCustomer($data, $by, $deal);

            $deal->fill(Arr::only($data, self::DEAL_FIELDS));
            if (filled($deal->requirement_text)) {
                $deal->requirement_text = self::maskNid($deal->requirement_text);
            }
            $deal->customer()->associate($customer);
            if ($deal->isDirty('install_date') && in_array($deal->status, [DealStatus::Pending, DealStatus::Scheduled], true)) {
                $deal->planned_on = $deal->install_date;
            }
            if ($isNew) {
                $deal->created_by = $by->id;
                $deal->sold_by ??= $by->id;
                // A date and an engineer at the time of sale is a booked install (offered to the engineer); a date alone is only the client's plan.
                if ($deal->install_date && filled($data['engineer_id'] ?? null)) {
                    $deal->status = DealStatus::Scheduled;
                }
            }
            $deal->save();

            // Only managers send engineer_id (DealRequest drops it for sales staff).
            if (array_key_exists('engineer_id', $data)) {
                $this->engineers->assign($deal, $data['engineer_id'] ? (int) $data['engineer_id'] : null, $by);
            }
            // A pending sale with a day and someone going (or asked to go) is booked, as on a new sale.
            if ($deal->status === DealStatus::Pending && $deal->install_date && ($deal->engineer_id || $this->planner->holder($deal))) {
                $deal->status = DealStatus::Scheduled;
                $deal->planned_on ??= $deal->install_date;
                $deal->save();
                if (! $isNew) {
                    $deal->followUps()->make(['kind' => FollowUpKind::System, 'body' => 'Moved from Pending to Scheduled: it has an install date and an engineer.'])
                        ->forceFill(['user_id' => $by->id])->save();
                }
            }
            $this->planner->ensureFree($deal, $before, $by);

            $this->syncItems($deal, $data['items'] ?? [], addNewDevices: $isNew);
            if (! $isNew && array_key_exists('payments', $data)) {
                $this->syncPayments($deal, $data['payments'], $by);
            }

            if ($isNew && (float) ($data['advance'] ?? 0) > 0) {
                $payment = $deal->payments()->make([
                    'type' => PaymentType::Advance,
                    'method' => $data['advance_method'] ?? 'cash',
                    'amount' => $data['advance'],
                    'paid_on' => $deal->sale_date,
                ]);
                $payment->received_by = $by->id;
                $payment->save();
            }

            $deal->refreshTotals();
            $madeWorse = $deal->paid_total > $paidBefore + 0.009 || $deal->total < $totalBefore - 0.009;
            if (($isNew || ! $overpaidBefore || $madeWorse) && $deal->paid_total > $deal->total + 0.009) {
                throw ValidationException::withMessages(['payments' => 'Payments add up to '.money($deal->paid_total).', more than the sale total of '.money($deal->total).'.']);
            }

            if ($isNew) {
                // Who looks after all sales hears about a new one; the seller already knows.
                $client = $customer->display_name.' ('.$deal->reference.')';
                User::query()->where('is_active', true)->whereNull('removed_at')->whereKeyNot($by->id)->get()
                    ->filter(fn (User $person) => $person->isManager())
                    ->each(fn (User $person) => $person->notify(new InstallNotice('sale', $deal, "New sale: {$client}", 'By '.$by->name.'.')));

                $booked = $deal->install_date ? ' Install date '.Carbon::parse($deal->install_date)->format('d M Y').'.' : '';
                $deal->followUps()->make(['kind' => FollowUpKind::System, 'body' => 'Sale recorded.'.$booked])
                    ->forceFill(['user_id' => $by->id])->save();
            }

            return $deal;
        }, 3);
    }

    /**
     * A new sale reuses the client already on file with the same phone number,
     * so repeat buyers keep one history.
     */
    /** "NID: 1234567890123" becomes "NID: *********0123": the number lives encrypted on the client only. */
    public static function maskNid(string $text): string
    {
        return preg_replace_callback('/(n\s*i\s*d|ন\s*আ\s*ই\s*ডি|জাতীয় পরিচয়)([^0-9০-৯\n]{0,25})([0-9০-৯][0-9০-৯\s-]{8,22}[0-9০-৯])/iu', function ($m) {
            $digits = preg_replace('/[^0-9০-৯]/u', '', $m[3]);

            return $m[1].$m[2].str_repeat('*', max(0, mb_strlen($digits) - 4)).mb_substr($digits, -4);
        }, $text);
    }

    private function saveCustomer(array $data, User $by, Deal $deal): Customer
    {
        $fields = Arr::only($data, self::CUSTOMER_FIELDS);
        $fields['phone'] = Customer::normalizePhone($fields['phone'] ?? null);

        $customer = $deal->exists
            ? $deal->customer
            : (($fields['phone'] ? Customer::where('phone', $fields['phone'])->first() : null) ?? new Customer);

        // A repeat buyer of someone else is not this seller's to change: the office handles it.
        if (! $deal->exists && $customer->exists && $by->cannot('view', $customer)) {
            throw ValidationException::withMessages(['phone' => 'This phone belongs to a client of another seller. Ask the office to record this sale.']);
        }

        if (! $customer->exists) {
            $customer->created_by = $by->id;
        }
        // Editing a sale may clear client fields; a repeat sale only adds what was typed.
        $customer->fill($deal->exists ? $fields : array_filter($fields, fn ($v) => filled($v) && $v !== false));
        // The NID field is never echoed back, so blank means keep the stored number.
        if (filled($data['nid_number'] ?? null)) {
            $customer->nid_number = $data['nid_number'];
            $customer->nid_received = true;
        }
        $customer->save();

        return $customer;
    }

    /**
     * Payments changed on the sale form by an administrator: amounts, dates and
     * methods corrected, ones entered by mistake removed, missed ones added.
     * Every change gets a line in the sale's history.
     */
    private function syncPayments(Deal $deal, array $rows, User $by): void
    {
        $saved = $deal->payments()->get()->keyBy('id');
        $lines = [];
        $say = fn (Payment $p) => money($p->amount).' '.mb_strtolower($p->type->label()).' of '.$p->paid_on->format('d M Y');

        foreach ($rows as $row) {
            $payment = filled($row['id'] ?? null) ? $saved->get((int) $row['id']) : null;
            if (filled($row['id'] ?? null) && ! $payment) {
                continue;
            }
            if ($payment && ! empty($row['remove'])) {
                $lines[] = 'Removed '.$say($payment).'.';
                $payment->delete();

                continue;
            }

            $fields = Arr::only($row, ['type', 'amount', 'method', 'paid_on', 'reference']);
            if ($payment) {
                $was = $say($payment);
                $payment->fill($fields);
                if ($payment->isDirty()) {
                    $payment->save();
                    $lines[] = 'Changed '.$was.' to '.$say($payment).'.';
                }

                continue;
            }

            $added = $deal->payments()->make($fields);
            $added->received_by = $by->id;
            $added->save();
            $lines[] = 'Added '.$say($added).'.';
        }

        if ($lines) {
            $deal->followUps()->make(['kind' => FollowUpKind::System, 'body' => 'Payments edited. '.implode(' ', $lines)])
                ->forceFill(['user_id' => $by->id])->save();
        }
    }

    /**
     * A new sale may bring a device that is not on the Devices list yet ("UPS");
     * it is added there so the next sale can pick it.
     */
    private function syncItems(Deal $deal, array $rows, bool $addNewDevices = false): void
    {
        $prices = Product::whereIn('id', collect($rows)->pluck('product_id')->filter())->pluck('name', 'id');

        $deal->items()->delete();
        foreach ($rows as $row) {
            $name = trim((string) ($row['name'] ?? '')) ?: ($prices[$row['product_id'] ?? 0] ?? '');
            if ($name === '') {
                continue;
            }
            $qty = max(1, (int) ($row['quantity'] ?? 1));
            $unit = round((float) ($row['unit_price'] ?? 0), 2);
            $productId = isset($prices[$row['product_id'] ?? 0]) ? (int) $row['product_id'] : null;
            if (! $productId && $addNewDevices) {
                $productId = $this->deviceFor($name)->id;
            }
            $deal->items()->create([
                'product_id' => $productId,
                'name' => $name,
                'quantity' => $qty,
                'unit_price' => $unit,
                'line_total' => $qty * $unit,
            ]);
        }
    }

    /** "Thermal Paper, 5 pcs" on a sale is the device "Thermal Paper". */
    private function deviceFor(string $name): Product
    {
        $device = trim(preg_replace('/,\s*\d+\s*pcs$/i', '', $name));

        return Product::firstOrCreate(['name' => $device], [
            'price' => 0,
            'is_active' => true,
            'sort_order' => (int) Product::max('sort_order') + 1,
        ]);
    }
}
