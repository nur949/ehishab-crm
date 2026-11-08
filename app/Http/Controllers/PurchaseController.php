<?php

namespace App\Http\Controllers;

use App\Actions\PaySupplier;
use App\Actions\SavePurchase;
use App\Enums\DealStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\PurchaseRequest;
use App\Models\Deal;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierPurchase;
use App\Models\SupplierPurchaseItem;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Devices bought from suppliers and what is still owed for them. Routes need can:suppliers. */
class PurchaseController extends Controller
{
    private const DUE_SQL = 'CASE WHEN total > paid_total THEN total - paid_total ELSE 0 END';

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['pay', 'waiting', 'paid', 'all'], true) ? $request->query('tab') : 'pay';
        $supplierId = $request->integer('supplier');
        $base = fn () => SupplierPurchase::query()->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId));

        $owedNow = (float) $base()->payNow()->sum(DB::raw(self::DUE_SQL));
        $owedLater = (float) $base()->waitingForInstall()->sum(DB::raw(self::DUE_SQL));
        $monthStart = today()->startOfMonth()->toDateString();

        $query = match ($tab) {
            'pay' => $base()->payNow(),
            'waiting' => $base()->waitingForInstall(),
            'paid' => $base()->whereColumn('paid_total', '>=', 'total'),
            default => $base(),
        };
        $search = trim((string) $request->query('q'));
        $query->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('reference', 'like', "%{$search}%")
            ->orWhere('invoice_no', 'like', "%{$search}%")
            ->orWhereHas('deal', fn ($d) => $d->where('reference', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($c) => $c->where('business_name', 'like', "%{$search}%")->orWhere('owner_name', 'like', "%{$search}%")))));
        if ($request->query('export') === 'csv') {
            $rows = (clone $query)->with(['supplier:id,name', 'deal:id,reference', 'items:id,supplier_purchase_id,name,quantity'])->orderBy('purchased_on')->orderBy('id');

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Purchase', 'Bought on', 'Supplier', 'Invoice', 'Sale', 'Devices', 'Total', 'Paid', 'Owed']);
                $rows->chunk(500, function ($purchases) use ($out) {
                    foreach ($purchases as $p) {
                        fputcsv($out, [$p->reference, $p->purchased_on?->format('d-m-Y'), $p->supplier?->name, $p->invoice_no, $p->deal?->reference ?? 'Manual', $p->items->map(fn ($i) => $i->quantity.' x '.$i->name)->implode(', '), $p->total, $p->paid_total, $p->due]);
                    }
                });
                fclose($out);
            }, 'purchases-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $purchases = $query->with(['supplier:id,name', 'deal:id,reference,customer_id,status,installed_at,deleted_at', 'deal.customer:id,owner_name,business_name', 'items:id,supplier_purchase_id,name,quantity'])
            // Owed ones oldest first, history newest first.
            ->orderBy('purchased_on', in_array($tab, ['paid', 'all'], true) ? 'desc' : 'asc')
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('purchases.index', [
            'tab' => $tab,
            'purchases' => $purchases,
            'kpis' => [
                'now' => $owedNow,
                'later' => $owedLater,
                'bought' => (float) $base()->whereDate('purchased_on', '>=', $monthStart)->sum('total'),
                'paid' => (float) SupplierPayment::whereDate('paid_on', '>=', $monthStart)
                    ->when($supplierId, fn ($q) => $q->whereHas('purchase', fn ($p) => $p->where('supplier_id', $supplierId)))->sum('amount'),
            ],
            'counts' => [
                'pay' => $base()->payNow()->count(),
                'waiting' => $base()->waitingForInstall()->count(),
            ],
            'suppliers' => Supplier::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request)
    {
        $purchase = new SupplierPurchase(['purchased_on' => today()]);
        $deal = $request->filled('deal') ? Deal::with('items')->find($request->integer('deal')) : null;
        $items = [];
        // From a challan: the supplier it went to.
        $purchase->supplier_id = $request->integer('supplier') ?: null;
        if ($deal) {
            $purchase->deal_id = $deal->id;
            // The devices sold on the sale, waiting for their buying price.
            $items = $deal->items->map(fn ($i) => ['product_id' => $i->product_id, 'name' => $i->name, 'quantity' => $i->quantity, 'unit_cost' => null])->all();
        }

        return view('purchases.form', $this->formData($purchase, $items));
    }

    public function store(PurchaseRequest $request, SavePurchase $save)
    {
        $purchase = $save->handle($request->validated(), $request->user());

        return $this->done("Purchase {$purchase->reference} saved.", route('purchases.show', $purchase));
    }

    public function show(SupplierPurchase $purchase)
    {
        $purchase->load(['supplier', 'deal.customer:id,owner_name,business_name,phone', 'deal.items', 'items', 'payments.payer:id,name', 'creator:id,name']);

        return view('purchases.show', ['purchase' => $purchase]);
    }

    public function edit(SupplierPurchase $purchase)
    {
        $purchase->load('items');

        return view('purchases.form', $this->formData($purchase, $purchase->items->map->only(['product_id', 'name', 'quantity', 'unit_cost'])->all()));
    }

    public function update(PurchaseRequest $request, SupplierPurchase $purchase, SavePurchase $save)
    {
        $save->handle($request->validated(), $request->user(), $purchase);

        return $this->done("Purchase {$purchase->reference} saved.", route('purchases.show', $purchase));
    }

    public function destroy(SupplierPurchase $purchase)
    {
        if ($purchase->payments()->exists()) {
            return $this->failed('This purchase has payments. Remove them first.');
        }
        Activity::log('purchase.deleted', "Deleted purchase {$purchase->reference} (".money($purchase->total).')', $purchase, label: $purchase->reference);
        $purchase->delete();

        return $this->done("Purchase {$purchase->reference} deleted.", route('purchases.index'));
    }

    public function pay(Request $request, SupplierPurchase $purchase, PaySupplier $pay)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $payment = $pay->pay($purchase, $data, $request->user());

        return $this->done('Paid '.money($payment->amount).'.', route('purchases.show', $purchase));
    }

    public function destroyPayment(SupplierPayment $payment, PaySupplier $pay)
    {
        $pay->remove($payment);

        return $this->done('Payment removed.', route('purchases.show', $payment->supplier_purchase_id));
    }

    private function formData(SupplierPurchase $purchase, array $items): array
    {
        // Sales a package can be for: still open, or installed in the last 90 days, plus the one already on it.
        $deals = Deal::query()->withTrashed()->where(fn ($q) => $q->whereNull('deleted_at')->when($purchase->deal_id, fn ($q) => $q->orWhere('id', $purchase->deal_id)))
            ->with('customer:id,owner_name,business_name')
            ->where(fn ($q) => $q->whereIn('status', DealStatus::open())
                ->orWhere(fn ($q) => $q->where('status', DealStatus::Installed)->where('installed_at', '>=', now()->subDays(90)))
                ->when($purchase->deal_id, fn ($q) => $q->orWhere('id', $purchase->deal_id)))
            ->orderByDesc('sale_date')->limit(400)->get(['id', 'reference', 'customer_id', 'status'])
            ->mapWithKeys(fn (Deal $d) => [$d->id => $d->reference.' · '.$d->customer?->display_name.' ('.$d->status->label().')']);

        // The last buying price of each device, to fill in new rows.
        $lastCost = SupplierPurchaseItem::query()->whereNotNull('product_id')
            ->whereIn('id', SupplierPurchaseItem::query()->whereNotNull('product_id')->selectRaw('MAX(id)')->groupBy('product_id'))
            ->pluck('unit_cost', 'product_id');

        return [
            'purchase' => $purchase,
            'items' => $items ?: [['product_id' => null, 'name' => '', 'quantity' => 1, 'unit_cost' => null]],
            'suppliers' => Supplier::active()->pluck('name', 'id')->when($purchase->supplier_id, fn ($list) => $list->has($purchase->supplier_id) ? $list : $list->put($purchase->supplier_id, Supplier::whereKey($purchase->supplier_id)->value('name'))),
            'deals' => $deals,
            'products' => Product::active()->get(['id', 'name'])->each(fn ($p) => $p->last_cost = $lastCost[$p->id] ?? null),
        ];
    }
}
