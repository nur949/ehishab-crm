<?php

namespace App\Support;

use App\Enums\DealStatus;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\ExpenseClaim;
use App\Models\InstallAssignment;
use App\Models\InstallReview;
use App\Models\Payment;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Month numbers and twelve-month trends for the sales team and the engineers.
 * Dates are compared with whereDate: installed_at and paid_on may carry a time.
 */
class Performance
{
    /** What is still owed on a sale; a cancelled one owes nothing. */
    /** A sale's value; a cancelled one is worth nothing. */
    public const LIVE_TOTAL_SQL = "SUM(CASE WHEN status != 'cancelled' THEN total ELSE 0 END)";

    public const DUE_SQL = "CASE WHEN status != 'cancelled' AND total > paid_total THEN total - paid_total ELSE 0 END";

    /**
     * The picked month in numbers, for what this person may see: the cards on
     * the dashboard and on Reports.
     *
     * @return array{kpis: array<string, int|float>, statusMix: Collection<string, int>}
     */
    public static function month(User $user, Period $period): array
    {
        $deals = fn () => Deal::query()->visibleTo($user);

        $month = $deals()->soldBetween($period->start, $period->end)
            ->selectRaw('COUNT(*) as sales, COALESCE('.self::LIVE_TOTAL_SQL.', 0) as revenue, COALESCE(SUM(software_price), 0) as software')
            ->selectRaw('COALESCE(SUM('.self::DUE_SQL.'), 0) as owed')
            ->first();

        $collected = Payment::whereBetween('paid_on', [$period->start->toDateString(), $period->end->toDateString()])
            ->whereHas('deal', fn ($q) => $q->visibleTo($user)->whereNull('deals.deleted_at')->where('status', '!=', DealStatus::Cancelled))
            ->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');

        return [
            'kpis' => [
                'sales' => (int) $month->sales,
                'revenue' => (float) $month->revenue,
                'collected' => (float) $collected->only([PaymentType::Advance->value, PaymentType::Collection->value])->sum(),
                'maintenance' => (float) ($collected[PaymentType::Maintenance->value] ?? 0),
                'installed' => $deals()->where('status', DealStatus::Installed)
                    ->whereBetween('installed_at', [$period->start->toDateString(), $period->end->toDateString()])->count(),
                'due' => (float) $month->owed,
            ],
            'statusMix' => $deals()->soldBetween($period->start, $period->end)
                ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ];
    }

    /**
     * Sales and installs per month for the twelve months ending with the
     * picked one; $deals returns a fresh query (already narrowed to a person).
     *
     * @param  Closure(): Builder  $deals
     * @return list<array{key: string, label: string, year: string, sales: int, value: float, installs: int, pending: int, scheduled: int, on_hold: int, cancelled: int, due: float}>
     */
    public static function trend(Closure $deals, Period $period): array
    {
        $from = $period->start->copy()->subMonthsNoOverflow(11);
        $to = $period->end;

        $sales = self::between($deals(), 'sale_date', $from, $to)
            ->selectRaw(Period::monthExpression('sale_date').' as m, COUNT(*) as n, COALESCE('.self::LIVE_TOTAL_SQL.', 0) as v')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled")
            ->selectRaw("SUM(CASE WHEN status = 'on_hold' THEN 1 ELSE 0 END) as on_hold")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw('COALESCE(SUM('.self::DUE_SQL.'), 0) as owed')
            ->groupBy('m')->get()->keyBy('m');
        $installs = self::between($deals()->where('status', DealStatus::Installed), 'installed_at', $from, $to)
            ->selectRaw(Period::monthExpression('installed_at').' as m, COUNT(*) as n')->groupBy('m')->pluck('n', 'm');

        $rows = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonthNoOverflow()) {
            $key = $m->format('Y-m');
            $rows[] = [
                'key' => $key,
                'label' => $m->format('M'),
                'year' => $m->format('Y'),
                'sales' => (int) ($sales[$key]->n ?? 0),
                'value' => (float) ($sales[$key]->v ?? 0),
                'installs' => (int) ($installs[$key] ?? 0),
                'pending' => (int) ($sales[$key]->pending ?? 0),
                'scheduled' => (int) ($sales[$key]->scheduled ?? 0),
                'on_hold' => (int) ($sales[$key]->on_hold ?? 0),
                'cancelled' => (int) ($sales[$key]->cancelled ?? 0),
                'due' => (float) ($sales[$key]->owed ?? 0),
            ];
        }

        return $rows;
    }

    /** One salesperson's month: what they sold, what got installed and paid, what is still open. */
    public static function seller(User $seller, Period $period): array
    {
        $own = fn () => Deal::query()->where('sold_by', $seller->id);

        $sold = self::between($own(), 'sale_date', $period->start, $period->end)
            ->selectRaw('COUNT(*) as sales, COALESCE('.self::LIVE_TOTAL_SQL.', 0) as value')
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled")
            ->selectRaw("SUM(CASE WHEN status = 'on_hold' THEN 1 ELSE 0 END) as on_hold")
            ->selectRaw('COALESCE(SUM('.self::DUE_SQL.'), 0) as owed')
            ->first();

        $collected = self::between(Payment::query(), 'paid_on', $period->start, $period->end)
            ->whereIn('type', [PaymentType::Advance, PaymentType::Collection])
            ->whereHas('deal', fn ($q) => $q->whereNull('deals.deleted_at')->where('sold_by', $seller->id)->where('status', '!=', DealStatus::Cancelled))
            ->sum('amount');

        // Rank by sales this month among everyone who sold something.
        $board = self::between(Deal::query(), 'sale_date', $period->start, $period->end)->whereNotNull('sold_by')
            ->selectRaw('sold_by, COUNT(*) as n')->groupBy('sold_by')->orderByDesc('n')->pluck('n', 'sold_by');
        // Equal sales share a place.
        $mine = $board[$seller->id] ?? null;
        $rank = $mine === null ? null : $board->filter(fn ($n) => $n > $mine)->count() + 1;

        $sales = (int) $sold->sales;

        return [
            'sales' => $sales,
            'value' => (float) $sold->value,
            'average' => $sales ? (float) $sold->value / $sales : 0.0,
            'cancelled' => (int) $sold->cancelled,
            'pending' => (int) $sold->pending,
            'scheduled' => (int) $sold->scheduled,
            'on_hold' => (int) $sold->on_hold,
            'due_month' => (float) $sold->owed,
            'collected' => (float) $collected,
            'installed' => self::between($own()->where('status', DealStatus::Installed), 'installed_at', $period->start, $period->end)->count(),
            'open' => $own()->open()->count(),
            'due' => (float) $own()->where('status', '!=', DealStatus::Cancelled)
                ->sum(DB::raw('CASE WHEN total > paid_total THEN total - paid_total ELSE 0 END')),
            'rank' => $rank,
            'sellers' => $board->count(),
            'team_average' => $board->count() ? $board->sum() / $board->count() : 0.0,
        ];
    }

    /** The month's sales nobody is recorded as selling, so the team adds up to every sale. Null when there are none. */
    public static function withoutSeller(Period $period): ?object
    {
        $sold = self::between(Deal::query()->whereNull('sold_by'), 'sale_date', $period->start, $period->end)
            ->selectRaw('COUNT(*) as sales, COALESCE('.self::LIVE_TOTAL_SQL.', 0) as value')
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled")
            ->selectRaw("SUM(CASE WHEN status = 'on_hold' THEN 1 ELSE 0 END) as on_hold")
            ->selectRaw('COALESCE(SUM('.self::DUE_SQL.'), 0) as owed')
            ->first();
        $installed = self::between(Deal::query()->whereNull('sold_by')->where('status', DealStatus::Installed), 'installed_at', $period->start, $period->end)->count();
        $collected = self::between(Payment::query(), 'paid_on', $period->start, $period->end)
            ->whereIn('type', [PaymentType::Advance, PaymentType::Collection])
            ->whereHas('deal', fn ($q) => $q->whereNull('deals.deleted_at')->whereNull('sold_by')->where('status', '!=', DealStatus::Cancelled))
            ->sum('amount');

        if (! $sold->sales && ! $installed && ! (float) $collected) {
            return null;
        }

        return (object) [
            'sales' => (int) $sold->sales,
            'value' => (float) $sold->value,
            'cancelled' => (int) $sold->cancelled,
            'pending' => (int) $sold->pending,
            'scheduled' => (int) $sold->scheduled,
            'on_hold' => (int) $sold->on_hold,
            'due' => (float) $sold->owed,
            'installed' => $installed,
            'collected' => (float) $collected,
        ];
    }

    /**
     * Everyone who can sell, with their month, busiest first. Staff with the
     * Sales role are listed even in a month without sales.
     *
     * @return Collection<int, object>
     */
    public static function salesTeam(Period $period): Collection
    {
        $sold = self::between(Deal::query(), 'sale_date', $period->start, $period->end)->whereNotNull('sold_by')
            ->selectRaw('sold_by, COUNT(*) as sales, COALESCE('.self::LIVE_TOTAL_SQL.', 0) as value')
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled")
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled")
            ->selectRaw("SUM(CASE WHEN status = 'on_hold' THEN 1 ELSE 0 END) as on_hold")
            ->selectRaw('COALESCE(SUM('.self::DUE_SQL.'), 0) as owed')
            ->groupBy('sold_by')->get()->keyBy('sold_by');
        $installed = self::between(Deal::query()->where('status', DealStatus::Installed), 'installed_at', $period->start, $period->end)
            ->whereNotNull('sold_by')->selectRaw('sold_by, COUNT(*) as n')->groupBy('sold_by')->pluck('n', 'sold_by');
        $collected = self::between(Payment::query(), 'paid_on', $period->start, $period->end)
            ->whereIn('payments.type', [PaymentType::Advance, PaymentType::Collection])
            ->join('deals', 'deals.id', '=', 'payments.deal_id')->whereNull('deals.deleted_at')
            ->where('deals.status', '!=', DealStatus::Cancelled->value)
            ->selectRaw('deals.sold_by, SUM(payments.amount) as total')->groupBy('deals.sold_by')->pluck('total', 'sold_by');
        $open = Deal::query()->open()->whereNotNull('sold_by')->selectRaw('sold_by, COUNT(*) as n')->groupBy('sold_by')->pluck('n', 'sold_by');

        // Anyone with a sale, an install, a payment or open work this month, and every active salesperson.
        $busy = $sold->keys()->merge($installed->keys())->merge($collected->keys())->merge($open->keys())->filter()->unique()->values();

        return User::query()
            ->where(fn ($q) => $q->whereIn('id', $busy)->orWhere(fn ($q) => $q->whereIn('role', [Role::Sales, Role::HeadOfSales])->where('is_active', true)->whereNull('left_on')))
            ->orderBy('name')->get(['id', 'name', 'designation', 'phone', 'avatar', 'role', 'is_active'])
            ->map(fn (User $u) => (object) [
                'user' => $u,
                'sales' => (int) ($sold[$u->id]->sales ?? 0),
                'value' => (float) ($sold[$u->id]->value ?? 0),
                'cancelled' => (int) ($sold[$u->id]->cancelled ?? 0),
                'pending' => (int) ($sold[$u->id]->pending ?? 0),
                'scheduled' => (int) ($sold[$u->id]->scheduled ?? 0),
                'on_hold' => (int) ($sold[$u->id]->on_hold ?? 0),
                'due' => (float) ($sold[$u->id]->owed ?? 0),
                'installed' => (int) ($installed[$u->id] ?? 0),
                'collected' => (float) ($collected[$u->id] ?? 0),
                'open' => (int) ($open[$u->id] ?? 0),
            ])
            ->sortByDesc(fn ($row) => [$row->sales, $row->value])->values();
    }

    /** One engineer's month: installs, how many on the planned day, how long clients waited, what it cost. */
    public static function engineer(User $engineer, Period $period): array
    {
        $done = self::between(Deal::query()->where('engineer_id', $engineer->id)->where('status', DealStatus::Installed), 'installed_at', $period->start, $period->end)
            ->get(['id', 'sale_date', 'planned_on', 'installed_at', 'total']);
        // Only installs that had a planned day count; imported ones and those started without a plan do not.
        $planned = $done->filter(fn (Deal $d) => $d->planned_on);
        $onTime = $planned->filter(fn (Deal $d) => $d->installed_at->copy()->startOfDay()->lte($d->planned_on))->count();

        $cost = (float) self::between(ExpenseClaim::query()->accepted()->where('user_id', $engineer->id), 'spent_on', $period->start, $period->end)
            ->sum(DB::raw('COALESCE(approved_amount, total)'));
        $answers = self::between(InstallAssignment::query()->where('engineer_id', $engineer->id)->whereColumn('assigned_by', '!=', 'engineer_id'), 'created_at', $period->start, $period->end)
            ->whereIn('status', ['accepted', 'declined'])->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        $installs = $done->count();
        $reviews = self::between(InstallReview::query()->submitted()->whereHas('deal')->where('engineer_id', $engineer->id), 'submitted_at', $period->start, $period->end)
            ->selectRaw('COUNT(*) as n, AVG(stars) as stars')->first();

        return [
            'reviews' => (int) $reviews->n,
            'rating' => $reviews->n ? round((float) $reviews->stars, 1) : null,
            'rating_exact' => $reviews->n ? (float) $reviews->stars : null,
            'installs' => $installs,
            'value' => (float) $done->sum('total'),
            'planned' => $planned->count(),
            'on_time' => $onTime,
            'on_time_rate' => $planned->count() ? round($onTime / $planned->count() * 100) : null,
            'wait_days' => $installs ? round($done->avg(fn (Deal $d) => max(0, $d->sale_date->diffInDays($d->installed_at->copy()->startOfDay()))), 1) : null,
            'cost' => $cost,
            'cost_per_install' => $installs ? $cost / $installs : null,
            'accepted' => (int) ($answers['accepted'] ?? 0),
            'declined' => (int) ($answers['declined'] ?? 0),
        ];
    }

    /**
     * Every client review of an engineer: averages per question and the
     * latest ones with their comments.
     */
    public static function ratings(User $engineer, int $latest = 6): array
    {
        $all = InstallReview::query()->submitted()->whereHas('deal')->where('engineer_id', $engineer->id)
            ->selectRaw('COUNT(*) as n')
            ->selectRaw(collect(InstallReview::QUESTIONS)->keys()->map(fn ($key) => "AVG({$key}) as {$key}")->implode(', '))
            ->selectRaw('AVG(stars) as stars')->first();

        return [
            'count' => (int) $all->n,
            'stars' => $all->n ? round((float) $all->stars, 1) : null,
            'by_question' => collect(array_keys(InstallReview::QUESTIONS))
                ->mapWithKeys(fn ($key) => [$key => $all->{$key} === null ? null : round((float) $all->{$key}, 1)])->all(),
            'latest' => InstallReview::query()->submitted()->whereHas('deal')->where('engineer_id', $engineer->id)
                ->with(['deal:id,reference,customer_id', 'deal.customer:id,owner_name,business_name'])
                ->latest('submitted_at')->limit($latest)->get(),
        ];
    }

    /**
     * Installs, late installs and install cost per month for one engineer.
     *
     * @return list<array{key: string, label: string, year: string, installs: int, late: int, cost: float}>
     */
    public static function engineerTrend(User $engineer, Period $period): array
    {
        $from = $period->start->copy()->subMonthsNoOverflow(11);
        $to = $period->end;

        $done = self::between(Deal::query()->where('engineer_id', $engineer->id)->where('status', DealStatus::Installed), 'installed_at', $from, $to)
            ->get(['id', 'planned_on', 'installed_at'])
            ->groupBy(fn (Deal $d) => $d->installed_at->format('Y-m'));
        $cost = self::between(ExpenseClaim::query()->accepted()->where('user_id', $engineer->id), 'spent_on', $from, $to)
            ->selectRaw(Period::monthExpression('spent_on').' as m, SUM(COALESCE(approved_amount, total)) as cost')->groupBy('m')->pluck('cost', 'm');

        $rows = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonthNoOverflow()) {
            $key = $m->format('Y-m');
            $month = $done->get($key, collect());
            $rows[] = [
                'key' => $key,
                'label' => $m->format('M'),
                'year' => $m->format('Y'),
                'installs' => $month->count(),
                'late' => $month->filter(fn (Deal $d) => $d->planned_on && $d->installed_at->copy()->startOfDay()->gt($d->planned_on))->count(),
                'cost' => (float) ($cost[$key] ?? 0),
            ];
        }

        return $rows;
    }

    private static function between(Builder $query, string $column, $from, $to): Builder
    {
        return $query->whereDate($column, '>=', $from->toDateString())->whereDate($column, '<=', $to->toDateString());
    }
}
