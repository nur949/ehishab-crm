<?php

namespace App\Http\Controllers;

use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\DeviceChallan;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\InstallNotice;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Device lists per install, sent to suppliers on WhatsApp as a challan. Routes need can:suppliers. */
class ChallanController extends Controller
{
    private const TABS = ['send', 'sent', 'received', 'all'];

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'send';
        $base = fn () => Deal::query()->whereHas('items')->where('status', '!=', DealStatus::Cancelled)->search($request->query('q'));
        $toSend = fn () => $base()->open()->whereDoesntHave('challans');
        // Sent and still waiting for the devices: only an install yet to happen is waiting for anything.
        $sent = fn () => $base()->open()->whereHas('challan', fn ($q) => $q->whereNull('received_at'));
        $received = fn () => $base()->whereHas('challan', fn ($q) => $q->whereNotNull('received_at'));

        $query = match ($tab) {
            'send' => $toSend()->orderByRaw('install_date IS NULL')->orderBy('install_date')->orderBy('sale_date'),
            'sent' => $sent()->orderByDesc(DeviceChallan::select('created_at')->whereColumn('deal_id', 'deals.id')->latest('id')->limit(1)),
            'received' => $received()->orderByDesc(DeviceChallan::select('received_at')->whereColumn('deal_id', 'deals.id')->latest('id')->limit(1)),
            default => $base()->orderByDesc('sale_date')->orderByDesc('id'),
        };

        return view('challans.index', [
            'tab' => $tab,
            'deals' => $query->with([
                'customer:id,owner_name,business_name,phone,address,district',
                'items:id,deal_id,name,quantity',
                'engineer:id,name,phone',
                'assignment.engineer:id,name',
                'purchases:id,reference,deal_id,supplier_id,total,paid_total',
                'purchases.supplier:id,name',
                'challan.supplier:id,name',
                'challan.sender:id,name',
                'challan.receiver:id,name',
            ])->paginate(30)->withQueryString(),
            'counts' => ['send' => $toSend()->count(), 'sent' => $sent()->count(), 'received' => $received()->count()],
            'suppliers' => Supplier::active()->get(['id', 'name', 'phone']),
            'lastSupplier' => DeviceChallan::latest('id')->value('supplier_id'),
        ]);
    }

    /** The device list on paper, for the supplier or the engineer: devices and the note only. */
    public function print(Deal $deal)
    {
        $deal->load(['items:id,deal_id,name,quantity', 'challan.supplier:id,name,phone']);
        abort_if($deal->items->isEmpty(), 404);

        return view('challans.print', ['deal' => $deal, 'challan' => $deal->challan]);
    }

    /** Called as the WhatsApp window opens: remembers who the list went to. */
    public function store(Request $request, Deal $deal)
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists(Supplier::class, 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $deal->load('items:id,deal_id,name,quantity');
        abort_if($deal->items->isEmpty(), 422, 'This sale has no devices.');
        // A finished install needs no more devices, and a cancelled one none at all.
        abort_unless($deal->status->isOpen(), 422, 'This install is closed, so no device list goes out for it.');

        $challan = new DeviceChallan([
            'lines' => $deal->items->map->only(['name', 'quantity'])->values()->all(),
            'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
        ]);
        $challan->forceFill(['deal_id' => $deal->id, 'supplier_id' => $data['supplier_id'], 'sent_by' => $request->user()->id])->save();

        $supplier = Supplier::whereKey($data['supplier_id'])->value('name');
        Activity::log('challan.sent', "Sent the device list of {$deal->reference} to {$supplier}", $deal, label: $deal->reference);

        return $this->done("Challan for {$deal->reference} recorded as sent to {$supplier}.");
    }

    /** Sent another way, the devices arrived, or it was marked by mistake. */
    public function status(Request $request, Deal $deal)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['not_sent', 'sent', 'received'])],
            'supplier_id' => ['nullable', Rule::exists(Supplier::class, 'id')->where('is_active', true)],
        ]);
        $deal->load('items:id,deal_id,name,quantity', 'challan');
        abort_if($deal->items->isEmpty(), 422, 'This sale has no devices.');
        abort_unless($deal->status->isOpen(), 422, 'This install is closed, so its challan cannot change.');

        if ($data['status'] === 'not_sent') {
            $deal->challans()->delete();
            Activity::log('challan.cleared', "Marked the device list of {$deal->reference} as not sent", $deal, label: $deal->reference);

            return $this->done('Marked as not sent.');
        }

        $challan = $deal->challan;
        if (! $challan) {
            if (empty($data['supplier_id'])) {
                throw ValidationException::withMessages(['supplier_id' => 'Pick the supplier first.']);
            }
            $challan = new DeviceChallan(['lines' => $deal->items->map->only(['name', 'quantity'])->values()->all()]);
            $challan->forceFill(['deal_id' => $deal->id, 'supplier_id' => $data['supplier_id'], 'sent_by' => $request->user()->id]);
        }

        $received = $data['status'] === 'received';
        $newlyReceived = $received && ! $challan->received_at;
        $challan->forceFill(['received_at' => $received ? ($challan->received_at ?? now()) : null, 'received_by' => $received ? ($challan->received_by ?? $request->user()->id) : null])->save();

        Activity::log($received ? 'challan.received' : 'challan.sent', ($received ? 'Devices received for ' : 'Marked the device list as sent for ').$deal->reference, $deal, label: $deal->reference);
        if ($newlyReceived && $deal->engineer_id && $deal->engineer_id !== $request->user()->id) {
            User::query()->whereKey($deal->engineer_id)->where('is_active', true)->whereNull('removed_at')->first()
                ?->notify(new InstallNotice('devices', $deal, "Devices for {$deal->reference} have arrived.", $deal->items->map(fn ($i) => $i->quantity.' x '.$i->name)->implode(', ')));
        }

        return $this->done($received ? 'Marked as received.' : 'Marked as sent.');
    }
}
