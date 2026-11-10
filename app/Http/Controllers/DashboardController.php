<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\InstallAssignment;
use App\Models\SupplierPurchase;
use App\Support\Performance;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $period = Period::fromQuery($request);
        $deals = fn () => Deal::query()->visibleTo($user);

        ['kpis' => $kpis, 'statusMix' => $statusMix] = Performance::month($user, $period);

        // The period's sales list, split in PHP: one query, and the tab counts come free.
        $periodSales = $deals()->soldBetween($period->start, $period->end)
            ->with(['customer:id,owner_name,business_name,phone', 'seller:id,name', 'engineer:id,name', 'assignment.engineer:id,name', 'latestFollowUp.user:id,name'])
            ->orderByDesc('sale_date')->orderByDesc('id')->get();
        $saleTabs = [
            'all' => $periodSales,
            'pending' => $periodSales->filter(fn (Deal $deal) => $deal->status === DealStatus::Pending),
            'installed' => $periodSales->filter(fn (Deal $deal) => $deal->status === DealStatus::Installed),
            'due' => $periodSales->filter(fn (Deal $deal) => $deal->owes()),
        ];
        if ($user->isEngineer()) {
            unset($saleTabs['due']);
        }
        $saleTab = array_key_exists((string) $request->query('sales'), $saleTabs) ? (string) $request->query('sales') : 'all';

        // Every month together. Cancelled sales count as sales but carry no money, as in the Sales list these cards open.
        $allTime = $deals()->toBase()->selectRaw('COUNT(*) as sales')
            ->selectRaw("COALESCE(SUM(CASE WHEN status != 'cancelled' THEN total ELSE 0 END), 0) as value")
            ->selectRaw("COALESCE(SUM(CASE WHEN status != 'cancelled' THEN paid_total ELSE 0 END), 0) as paid")
            ->selectRaw('COALESCE(SUM('.Performance::DUE_SQL.'), 0) as owed');
        foreach (DealStatus::cases() as $status) {
            $allTime->selectRaw("SUM(CASE WHEN status = '{$status->value}' THEN 1 ELSE 0 END) as {$status->value}");
        }

        // The month so far against the same days of the month before, so a half month is not compared with a whole one.
        $before = null;
        if (! $period->isRange) {
            $prevStart = $period->start->copy()->subMonthNoOverflow()->startOfMonth();
            $prevEnd = $period->end->isFuture()
                ? $prevStart->copy()->addDays(min(today()->day, $prevStart->daysInMonth) - 1)
                : $prevStart->copy()->endOfMonth();
            $before = [
                'kpis' => Performance::month($user, new Period($prevStart, $prevEnd))['kpis'],
                'label' => $period->end->isFuture() ? $prevStart->format('j').'-'.$prevEnd->format('j M') : $prevStart->format('F'),
            ];
        }

        $openDeals = fn () => $deals()->open()->whereNotNull('install_date')
            ->with(['customer:id,owner_name,business_name,phone,address,district', 'engineer:id,name', 'assignment.engineer:id,name']);

        return view('dashboard', [
            'before' => $before,
            'lateInstalls' => $openDeals()->where('install_date', '<', today()->toDateString())->orderBy('install_date')->limit(20)->get(),
            'weekInstalls' => $openDeals()->whereBetween('install_date', [today()->toDateString(), today()->addDays(6)->toDateString()])
                ->orderBy('install_date')->orderBy('id')->limit(30)->get(),
            'topDues' => $user->isEngineer() ? collect() : $deals()->where('status', '!=', DealStatus::Cancelled)
                ->whereColumn('total', '>', 'paid_total')->orderByRaw('total - paid_total DESC')->limit(8)
                ->with(['customer:id,owner_name,business_name,phone', 'seller:id,name'])->get(),
            'allTime' => $allTime->first(),
            'period' => $period,
            'kpis' => $kpis,
            'statusMix' => $statusMix,
            'trend' => Performance::trend($deals, $period),
            'sellers' => $user->isManager() ? Performance::salesTeam($period)->where('sales', '>', 0)->take(10) : collect(),
            'engineers' => $user->runsInstalls() ? $this->engineerBoard($period) : collect(),
            // Everything below is the picked month's sales; the line under the greeting stays all months.
            // Pending ones with a date come first, nearest date first; the rest by oldest sale.
            'pendingInstalls' => $deals()->soldBetween($period->start, $period->end)->where('status', DealStatus::Pending)
                ->with(['customer:id,owner_name,business_name,phone,address,district', 'seller:id,name', 'latestFollowUp.user:id,name'])
                ->orderByRaw('install_date IS NULL')->orderBy('install_date')->orderBy('sale_date')->get(),
            'pendingCount' => $deals()->where('status', DealStatus::Pending)->count(),
            'monthSales' => $saleTabs[$saleTab]->values(),
            'saleTab' => $saleTab,
            'saleCounts' => array_map('count', $saleTabs),
            'jobsToAccept' => $user->isEngineer()
                ? InstallAssignment::pending()->where('engineer_id', $user->id)->whereHas('deal', fn ($q) => $q->open())->count()
                : null,
            'awaitingEngineers' => $user->runsInstalls()
                ? Deal::query()->open()->whereHas('assignment', fn ($q) => $q->pending())->count()
                : 0,
            'declinedJobs' => $user->runsInstalls()
                ? Deal::query()->open()->whereNull('engineer_id')->whereHas('assignment', fn ($q) => $q->where('status', AssignmentStatus::Declined))->count()
                : 0,
            'supplierDue' => $user->can('suppliers')
                ? (float) SupplierPurchase::payNow()->sum(DB::raw('CASE WHEN total > paid_total THEN total - paid_total ELSE 0 END'))
                : 0,
            'claimsWaiting' => $user->runsInstalls()
                ? ExpenseClaim::where('status', ClaimStatus::Submitted)->where('user_id', '!=', $user->id)->count()
                : null,
        ]);
    }

    private function engineerBoard(Period $period)
    {
        return Deal::where('status', DealStatus::Installed)
            ->whereBetween('installed_at', [$period->start->toDateString(), $period->end->toDateString()])
            ->leftJoin('users', 'users.id', '=', 'deals.engineer_id')
            ->selectRaw("users.id, COALESCE(users.name, 'Not recorded') as name, COUNT(*) as installs")
            ->groupBy('users.id', 'users.name')->orderByDesc('installs')->limit(10)->get();
    }
}
