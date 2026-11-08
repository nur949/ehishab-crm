<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatus;
use App\Enums\DealStatus;
use App\Enums\Role;
use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\User;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Work lists: who to call today and what to install next. */
class QueueController extends Controller
{
    private const CUSTOMER_COLUMNS = 'customer:id,owner_name,business_name,phone,alt_phone,address,district';

    /**
     * The install schedule as tabs: Today (with anything being installed now),
     * Overdue, Tomorrow, This week, Later, Needs a date (pending sales) and
     * Done this month. Managers also see who is busy this week and installs an
     * engineer turned down.
     */
    public function installations(Request $request)
    {
        $user = $request->user();
        // Seeing every sale does not make it your schedule: the head of sales works from Sales.
        abort_if($user->isManager() && ! $user->runsInstalls(), 403);
        $engineerId = $user->runsInstalls() ? $request->integer('engineer') : 0;
        $base = fn () => Deal::query()->visibleTo($user)
            ->when($engineerId, fn ($q) => $q->forEngineer($engineerId))
            ->with(['customer', 'engineer:id,name,phone', 'seller:id,name', 'items:id,deal_id,name,quantity', 'assignment.engineer:id,name,phone', 'latestFollowUp.user:id,name']);

        // A pending sale that already has a day (the client's date, or an engineer on it) belongs in the
        // schedule too; one whose date has passed with nobody on it still needs a new date.
        // On hold sales wait with the pending ones.
        $pending = $base()->whereIn('status', [DealStatus::Pending, DealStatus::OnHold])->orderBy('sale_date')->get();
        [$dated, $undated] = $pending->partition(fn (Deal $d) => $d->status === DealStatus::Pending && $d->install_date
            && ($d->install_date->gte(today()) || $d->engineer_id || $d->awaitsEngineer()));

        $active = $base()->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress])->get()
            ->concat($dated)->sortBy(fn (Deal $d) => $d->install_date?->toDateString() ?? '9999')->values();

        // Tabs: what to do today, what is coming, what is late, then every pending, installed and cancelled sale.
        $buckets = $active->groupBy(fn (Deal $d) => match (true) {
            $d->status === DealStatus::InProgress => 'today',
            ! $d->install_date => 'upcoming',
            $d->install_date->lt(today()) => 'overdue',
            $d->install_date->isToday() => 'today',
            default => 'upcoming',
        });
        // Installing now first in Today.
        $buckets['today'] = ($buckets['today'] ?? collect())->sortBy(fn (Deal $d) => $d->status === DealStatus::InProgress ? 0 : 1)->values();

        $allPending = $pending->sortBy(fn (Deal $d) => $d->install_date ? '0'.$d->install_date->toDateString() : '1'.$d->sale_date->toDateString())->values();
        $installed = fn () => $base()->where('status', DealStatus::Installed);
        $cancelled = fn () => $base()->where('status', DealStatus::Cancelled);
        $tabs = [
            'today' => ['Today', $buckets['today']],
            'upcoming' => ['Upcoming', $buckets['upcoming'] ?? collect()],
            'overdue' => ['Overdue', $buckets['overdue'] ?? collect()],
            // Every open install with an engineer on it or offered to one, by date.
            'assigned' => ['Assigned', $active->concat($undated)->unique('id')
                ->filter(fn (Deal $d) => $d->engineer_id || $d->awaitsEngineer())
                ->sortBy(fn (Deal $d) => $d->install_date?->toDateString() ?? '9999')->values()],
            'pending' => ['Pending', $allPending->take(100)->values()],
            'installed' => ['Installed', $installed()->orderByDesc('installed_at')->orderByDesc('id')->limit(100)->get()],
            'cancelled' => ['Cancelled', $cancelled()->orderByDesc('updated_at')->limit(100)->get()],
        ];
        $counts = [
            'pending' => $allPending->count(),
            'installed' => $installed()->count(),
            'cancelled' => $cancelled()->count(),
        ];
        $open = collect(['today', 'overdue', 'upcoming', 'pending', 'installed'])
            ->first(fn ($key) => $tabs[$key][1]->isNotEmpty()) ?? 'today';

        // Only a real calendar date: 2026-02-31 or 2026-13-01 shows every day instead.
        $dayInput = (string) $request->query('day');
        $picked = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $dayInput), null, false);
        $picked = $picked?->format('Y-m-d') === $dayInput ? $picked : null;

        // Day strip: every day of one month (?strip=YYYY-MM, else the picked day's month, else this one),
        // with the installs planned, under way or done that day.
        $stripMonth = Period::fromRequest($request->filled('strip') ? (string) $request->query('strip') : $picked?->format('Y-m'));
        $from = $stripMonth->start->copy();
        $to = $stripMonth->end->copy()->startOfDay();
        // An install under way counts on today, whatever day it was planned for.
        $strip = $active->filter(fn (Deal $d) => $d->status === DealStatus::InProgress || ($d->install_date && $d->install_date->between($from, $to)))
            ->countBy(fn (Deal $d) => $d->status === DealStatus::InProgress ? today()->toDateString() : $d->install_date->toDateString());
        $doneByDay = $base()->setEagerLoads([])->where('status', DealStatus::Installed)->whereDate('installed_at', '>=', $from->toDateString())
            ->whereDate('installed_at', '<=', $to->toDateString())->get(['id', 'installed_at'])->countBy(fn (Deal $d) => $d->installed_at->toDateString());
        $days = collect(range(0, (int) $from->diffInDays($to)))->map(fn ($i) => $from->copy()->addDays($i))
            ->map(fn ($day) => ['date' => $day, 'count' => ($strip[$day->toDateString()] ?? 0) + ($doneByDay[$day->toDateString()] ?? 0)]);

        return view('queues.installations', [
            'days' => $days,
            'stripMonth' => $stripMonth,
            'picked' => $picked,
            'dayView' => $picked ? $this->dayView($picked, $base, $active, $user, $engineerId) : null,
            'tabs' => $tabs,
            'counts' => $counts,
            'open' => $open,
            'engineers' => $user->runsInstalls() ? User::pickList('engineers') : [],
            'assignOptions' => $user->runsInstalls() ? User::engineerOptions() : [],
            'load' => $user->runsInstalls() && ! $engineerId ? $this->engineerLoad() : collect(),
            'holds' => EngineerHold::query()->open()
                ->when(! $user->runsInstalls(), fn ($q) => $q->where('engineer_id', $user->id))
                ->when($engineerId, fn ($q) => $q->where('engineer_id', $engineerId))
                ->with('engineer:id,name')->orderBy('day')->limit(30)->get(),
            'declined' => $user->runsInstalls()
                ? Deal::query()->open()->whereNull('engineer_id')
                    ->whereHas('assignment', fn ($q) => $q->where('status', AssignmentStatus::Declined))
                    ->with(['customer', 'seller:id,name', 'assignment.engineer:id,name'])->orderBy('install_date')->get()
                : collect(),
        ]);
    }

    /**
     * One day at a glance: every install planned, under way or done that day,
     * the engineers kept for it and, for the office, who is still free.
     */
    private function dayView(Carbon $day, \Closure $base, $active, User $user, int $engineerId): array
    {
        $date = $day->toDateString();
        $planned = $active->filter(fn (Deal $d) => $d->install_date?->toDateString() === $date
            || ($day->isToday() && $d->status === DealStatus::InProgress));
        $done = $base()->where('status', DealStatus::Installed)->whereDate('installed_at', $date)->get();
        $jobs = $planned->concat($done)->unique('id')->values();

        $holds = EngineerHold::query()->whereDate('day', $date)->whereNull('deal_id')
            ->when(! $user->runsInstalls(), fn ($q) => $q->where('engineer_id', $user->id))
            ->when($engineerId, fn ($q) => $q->where('engineer_id', $engineerId))
            ->with('engineer:id,name')->get();

        $free = collect();
        if ($user->runsInstalls() && ! $engineerId) {
            $taken = $jobs->filter(fn (Deal $d) => $d->status !== DealStatus::Installed)
                ->map(fn (Deal $d) => $d->engineer_id ?? $d->offeredTo()?->id)->filter()
                ->merge($holds->pluck('engineer_id'))->unique();
            $free = User::query()->engineers()->where('role', Role::Engineer)->whereNotIn('id', $taken)
                ->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'area', 'engineer_type', 'service_districts']);
        }

        return [
            'jobs' => $jobs,
            'holds' => $holds,
            'free' => $free,
            'counts' => [
                'Scheduled' => $jobs->where('status', DealStatus::Scheduled)->count(),
                'Pending, client\'s date' => $jobs->where('status', DealStatus::Pending)->count(),
                'Installing' => $jobs->where('status', DealStatus::InProgress)->count(),
                'Installed' => $jobs->where('status', DealStatus::Installed)->count(),
                'No engineer yet' => $jobs->filter(fn (Deal $d) => $d->status !== DealStatus::Installed && ! $d->engineer_id && ! $d->awaitsEngineer())->count(),
            ],
        ];
    }

    /**
     * Who has installs today and in the next seven days, busiest first, so a
     * manager can see who is free. Offers not answered yet count too.
     */
    private function engineerLoad()
    {
        $soon = today()->addDays(7)->toDateString();

        return Deal::query()->whereIn('status', [DealStatus::Pending, DealStatus::Scheduled, DealStatus::InProgress])
            ->where(fn ($q) => $q->whereNotNull('engineer_id')->orWhereHas('assignments', fn ($a) => $a->pending()))
            ->where(fn ($q) => $q->where('status', DealStatus::InProgress)->orWhereDate('install_date', '<=', $soon))
            ->with(['engineer:id,name', 'assignment.engineer:id,name'])->get(['id', 'engineer_id', 'status', 'install_date'])
            ->groupBy(fn (Deal $d) => $d->crew()?->id)
            ->map(fn ($deals) => [
                'engineer' => $deals->first()->crew(),
                'today' => $deals->filter(fn (Deal $d) => $d->status === DealStatus::InProgress || ($d->install_date && $d->install_date->lte(today())))->count(),
                'week' => $deals->count(),
            ])
            ->filter(fn ($row) => $row['engineer'])
            ->sortByDesc('week')->values();
    }
}
