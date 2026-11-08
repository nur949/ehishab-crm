<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\DeviceChallan;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierPurchase;
use App\Models\SupplierPurchaseItem;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Everything about suppliers in one place: the dashboard and each supplier's own page. Routes need can:suppliers. */
class SupplierController extends Controller
{
    private const OWED_SQL = 'COALESCE(SUM(total - paid_total), 0)';

    private const TABS = ['due', 'purchases', 'payments', 'challans', 'devices'];

    public function index(Request $request)
    {
        $period = Period::fromQuery($request);
        $range = [$period->start->toDateString(), $period->end->toDateString()];

        $payNow = SupplierPurchase::query()->payNow()->selectRaw('supplier_id, '.self::OWED_SQL.' as owed')->groupBy('supplier_id')->pluck('owed', 'supplier_id');

        return view('suppliers.index', [
            'period' => $period,
            'kpis' => [
                'now' => (float) $payNow->sum(),
                'later' => (float) SupplierPurchase::query()->waitingForInstall()->selectRaw(self::OWED_SQL.' as owed')->value('owed'),
                'bought' => (float) SupplierPurchase::whereBetween('purchased_on', $range)->sum('total'),
                'paid' => (float) SupplierPayment::whereBetween('paid_on', $range)->sum('amount'),
                'to_send' => Deal::query()->whereHas('items')->open()->whereDoesntHave('challans')->count(),
                'waiting_devices' => Deal::query()->whereHas('items')->open()->whereHas('challan', fn ($q) => $q->whereNull('received_at'))->count(),
            ],
            'suppliers' => Supplier::query()
                ->withCount('purchases')
                ->withSum('purchases as bought', 'total')
                ->withSum('purchases as paid', 'paid_total')
                ->withMax('purchases as last_bought', 'purchased_on')
                ->orderByDesc('is_active')->orderBy('name')->get(),
            'payNow' => $payNow,
            'oldestOwed' => SupplierPurchase::query()->payNow()
                ->with(['supplier:id,name', 'deal:id,reference,customer_id,deleted_at', 'deal.customer:id,owner_name,business_name'])
                ->orderBy('purchased_on')->limit(8)->get(),
        ]);
    }

    public function show(Request $request, Supplier $supplier)
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'due';
        $purchases = fn () => SupplierPurchase::where('supplier_id', $supplier->id);
        $payments = fn () => SupplierPayment::whereHas('purchase', fn ($q) => $q->where('supplier_id', $supplier->id));
        $listed = ['deal:id,reference,customer_id,status,installed_at,deleted_at', 'deal.customer:id,owner_name,business_name', 'supplier:id,name', 'items:id,supplier_purchase_id,name,quantity'];

        return view('suppliers.show', [
            'supplier' => $supplier,
            'tab' => $tab,
            'kpis' => [
                'bought' => (float) $purchases()->sum('total'),
                'paid' => (float) $purchases()->sum('paid_total'),
                'owed' => (float) $purchases()->selectRaw(self::OWED_SQL.' as owed')->value('owed'),
                'now' => (float) $purchases()->payNow()->selectRaw(self::OWED_SQL.' as owed')->value('owed'),
            ],
            'counts' => [
                'due' => $purchases()->unpaid()->count(),
                'purchases' => $purchases()->count(),
                'payments' => $payments()->count(),
                'challans' => DeviceChallan::where('supplier_id', $supplier->id)->count(),
            ],
            'purchases' => match ($tab) {
                'due' => $purchases()->unpaid()->with($listed)->orderBy('purchased_on')->paginate(30)->withQueryString(),
                'purchases' => $purchases()->with($listed)->orderByDesc('purchased_on')->orderByDesc('id')->paginate(30)->withQueryString(),
                default => null,
            },
            'payments' => $tab === 'payments' ? $payments()
                ->with(['purchase:id,reference,deal_id', 'purchase.deal:id,reference,deleted_at', 'payer:id,name'])
                ->orderByDesc('paid_on')->orderByDesc('id')->paginate(30)->withQueryString() : null,
            'challans' => $tab === 'challans' ? DeviceChallan::where('supplier_id', $supplier->id)
                ->with(['deal:id,reference,customer_id', 'deal.customer:id,owner_name,business_name', 'sender:id,name'])
                ->latest('id')->paginate(30)->withQueryString() : null,
            'devices' => $tab === 'devices' ? SupplierPurchaseItem::query()
                ->whereHas('purchase', fn ($q) => $q->where('supplier_id', $supplier->id))
                ->select('name', DB::raw('SUM(quantity) as qty'), DB::raw('SUM(line_total) as cost'))
                ->groupBy('name')->orderByDesc('qty')->get() : null,
        ]);
    }
}
