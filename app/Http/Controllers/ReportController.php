<?php

namespace App\Http\Controllers;

use App\Enums\DealStatus;
use App\Enums\PaymentType;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\Payment;
use App\Support\Performance;
use App\Support\Period;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function __invoke(Request $request)
    {
        $period = Period::fromQuery($request);
        $range = [$period->start->toDateString(), $period->end->toDateString()];

        $bySeller = Deal::whereBetween('sale_date', $range)
            ->leftJoin('users', 'users.id', '=', 'deals.sold_by')
            ->selectRaw("deals.sold_by, COALESCE(users.name, 'Unassigned') as name, COUNT(*) as sales, SUM(CASE WHEN deals.status != 'cancelled' THEN deals.total ELSE 0 END) as revenue, SUM(CASE WHEN deals.status != 'cancelled' THEN deals.paid_total ELSE 0 END) as paid")
            ->selectRaw("SUM(CASE WHEN deals.status = 'installed' THEN 1 ELSE 0 END) as installed")
            ->selectRaw("SUM(CASE WHEN deals.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->groupBy('deals.sold_by', 'users.name')->orderByDesc('sales')->get();

        $byEngineer = Deal::where('status', DealStatus::Installed)->whereBetween('installed_at', $range)
            ->leftJoin('users', 'users.id', '=', 'deals.engineer_id')
            ->selectRaw("deals.engineer_id, COALESCE(users.name, 'Not recorded') as name, COUNT(*) as installs, SUM(deals.total) as value")
            ->groupBy('deals.engineer_id', 'users.name')->orderByDesc('installs')->get();

        $costByEngineer = ExpenseClaim::accepted()->whereBetween('spent_on', $range)
            ->selectRaw('user_id, SUM(COALESCE(approved_amount, total)) as cost')->groupBy('user_id')->pluck('cost', 'user_id');
        $byEngineer->each(fn ($row) => $row->cost = (float) ($costByEngineer[$row->engineer_id] ?? 0));

        // Twelve-month summary, the same numbers the old monthly sheets were built for.
        $from = $period->start->copy()->subMonthsNoOverflow(11)->toDateString();
        $sales = Deal::whereBetween('sale_date', [$from, $period->end->toDateString()])
            ->selectRaw(Period::monthExpression('sale_date')." as m, COUNT(*) as sales, SUM(CASE WHEN status != 'cancelled' THEN total ELSE 0 END) as revenue")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'on_hold' THEN 1 ELSE 0 END) as on_hold")
            ->selectRaw('COALESCE(SUM('.Performance::DUE_SQL.'), 0) as owed')
            ->groupBy('m')->get()->keyBy('m');
        $installs = Deal::where('status', DealStatus::Installed)->whereBetween('installed_at', [$from, $period->end->toDateString()])
            ->selectRaw(Period::monthExpression('installed_at').' as m, COUNT(*) as n')->groupBy('m')->pluck('n', 'm');
        $collected = Payment::onLiveSales()->whereHas('deal', fn ($q) => $q->where('status', '!=', DealStatus::Cancelled))->whereBetween('paid_on', [$from, $period->end->toDateString()])
            ->selectRaw(Period::monthExpression('paid_on').' as m, type, SUM(amount) as total')->groupBy('m', 'type')->get()
            ->groupBy('m');

        $costs = ExpenseClaim::accepted()->whereBetween('spent_on', [$from, $period->end->toDateString()])
            ->selectRaw(Period::monthExpression('spent_on').' as m, SUM(COALESCE(approved_amount, total)) as cost')->groupBy('m')->pluck('cost', 'm');

        $months = [];
        for ($m = $period->start->copy(), $i = 0; $i < 12; $i++, $m->subMonthNoOverflow()) {
            $key = $m->format('Y-m');
            $paid = $collected->get($key, collect());
            $months[] = [
                'key' => $key,
                'label' => $m->format('M Y'),
                'sales' => (int) ($sales[$key]->sales ?? 0),
                'revenue' => (float) ($sales[$key]->revenue ?? 0),
                'cancelled' => (int) ($sales[$key]->cancelled ?? 0),
                'pending' => (int) ($sales[$key]->pending ?? 0),
                'on_hold' => (int) ($sales[$key]->on_hold ?? 0),
                'due' => (float) ($sales[$key]->owed ?? 0),
                'installs' => (int) ($installs[$key] ?? 0),
                'collected' => (float) $paid->filter(fn ($p) => $p->type->countsTowardSale())->sum('total'),
                'maintenance' => (float) $paid->filter(fn ($p) => $p->type === PaymentType::Maintenance)->sum('total'),
                'install_cost' => (float) ($costs[$key] ?? 0),
            ];
        }

        return view('reports.index', compact('period', 'bySeller', 'byEngineer', 'months') + Performance::month($request->user(), $period));
    }
}
