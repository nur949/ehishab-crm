<?php

namespace App\Support;

use App\Enums\DealStatus;
use App\Enums\EngineerType;
use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\InstallAssignment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who should go to an install. One engineer, one install a day. Freelancers
 * work in their own districts; the full-time team covers the home districts
 * (Settings > Installs) and travels for big installs.
 */
class EngineerPlanner
{
    /**
     * Pending and Scheduled sales take the engineer's install date; an Installing
     * one takes it too, or today when it was started late. A finished install
     * frees the engineer, so the office can give them another one the same day.
     */
    private const PLANNED = [DealStatus::Pending, DealStatus::Scheduled, DealStatus::InProgress];

    /**
     * Locks the engineer's users row. Call it first in the saving transaction,
     * before any plain read: on MySQL the first plain read fixes the snapshot
     * that the clash check sees, so it has to come after the wait for this lock.
     */
    public function hold(?int $engineerId): void
    {
        if ($engineerId) {
            User::query()->whereKey($engineerId)->lockForUpdate()->value('id');
        }
    }

    /** @return array{engineer: ?int, day: ?string} the engineer and the day they are booked for, before a save */
    public function snapshot(Deal $deal): array
    {
        return ['engineer' => $this->holder($deal), 'day' => $this->day($deal)?->toDateString()];
    }

    /** Whose day the sale takes: its engineer, or the one it is offered to while they have not answered. */
    public function holder(Deal $deal): ?int
    {
        if ($deal->engineer_id || ! $deal->exists) {
            return $deal->engineer_id;
        }

        // A locking read: it runs before hold() in the save, where a plain read would fix the MySQL snapshot too early.
        return InstallAssignment::where('deal_id', $deal->id)->pending()->latest('id')->lockForUpdate()->value('engineer_id');
    }

    /** The day a sale takes from its engineer (or the one it is offered to), if it takes one. */
    public function day(Deal $deal): ?CarbonInterface
    {
        if (! $this->holder($deal)) {
            return null;
        }

        return match (true) {
            $deal->status === DealStatus::InProgress && $deal->install_date?->lt(today()) => today(),
            in_array($deal->status, self::PLANNED, true) => $deal->install_date,
            default => null,
        };
    }

    /**
     * Runs inside the saving transaction once the sale holds its new engineer,
     * date and status, and refuses a second install for that engineer that day.
     * Planning (Pending, Scheduled) is always checked; Installing only when the
     * office put a different engineer on it; finished work and past days never.
     */
    public function ensureFree(Deal $deal, array $before, User $by): void
    {
        $day = $this->day($deal);
        $engineerId = $this->holder($deal);
        $newEngineer = $engineerId !== $before['engineer'];
        $check = match ($deal->status) {
            DealStatus::Pending, DealStatus::Scheduled => $newEngineer || $day?->toDateString() !== $before['day'],
            DealStatus::InProgress => $newEngineer,
            default => false,
        };
        if (! $check || ! $day || $day->lt(today())) {
            return;
        }

        $this->hold($engineerId);
        $other = $this->clash($engineerId, $day, $deal->id);
        if (! $other) {
            // A day kept for this engineer goes to this install.
            EngineerHold::where('engineer_id', $engineerId)->whereDate('day', $day->toDateString())->whereNull('deal_id')->update(['deal_id' => $deal->id]);

            return;
        }

        $name = User::query()->whereKey($engineerId)->value('name');
        // Sales staff only learn the other client's name when they can open that sale.
        $client = $by->can('view', $other) ? ': '.$other->customer->display_name : '';
        $next = $by->runsInstalls() ? 'Pick another engineer or another date.' : 'Pick another date or ask the office to change the engineer.';

        throw ValidationException::withMessages([
            'engineer_id' => "{$name} already has an install on {$day->format('D, d M')}{$client}. {$next}",
        ]);
    }

    /** The other install the engineer has, or is offered, on that day, if any. */
    public function clash(int $engineerId, CarbonInterface $day, ?int $exceptDealId = null): ?Deal
    {
        return $this->onDate($day, $exceptDealId)
            ->where(fn ($q) => $q->where('engineer_id', $engineerId)
                ->orWhere(fn ($q) => $q->whereNull('engineer_id')->whereHas('assignments', fn ($a) => $a->pending()->where('engineer_id', $engineerId))))
            ->with('customer:id,owner_name,business_name')->first();
    }

    public function bigInstall(): int
    {
        return max(1, (int) setting('big_install_devices', config('crm.big_install_devices')));
    }

    /** Devices to set up: paper rolls, stickers and stands on the sale are not counted. */
    public static function devices(iterable $items): int
    {
        $skip = array_map('mb_strtolower', config('crm.not_devices'));

        return (int) collect($items)
            ->reject(fn ($item) => in_array(mb_strtolower(trim(preg_replace('/,\s*\d+\s*pcs$/i', '', (string) $item->name))), $skip, true))
            ->sum(fn ($item) => max(1, (int) $item->quantity));
    }

    /**
     * Engineers for an install, best first, each with why and whether they
     * are free that day. Without a date nobody is busy; without a district
     * only the engineer type counts. $planning is false where the date field
     * does not apply (marking an install done), so the hint does not ask for one.
     *
     * @return array{district: ?string, hint: string, engineers: list<array{id: int, name: string, why: string, busy: bool, best: bool, week: int, signin: bool}>}
     */
    public function suggest(?CarbonInterface $date, ?string $district, int $devices, ?int $exceptDealId = null, bool $planning = true): array
    {
        $home = Districts::home();
        $far = $district !== null && ! in_array($district, $home, true);
        $big = $devices >= $this->bigInstall();

        $engineers = User::query()->engineers()->orderBy('name')
            ->get(['id', 'name', 'role', 'is_active', 'area', 'engineer_type', 'service_districts']);
        // A past day is history: nobody is shown busy, as the save does not check it either.
        $busy = $date && ! $date->lt(today())
            ? $this->onDate($date, $exceptDealId)
                ->where(fn ($q) => $q->whereNotNull('engineer_id')->orWhereHas('assignments', fn ($a) => $a->pending()))
                ->with(['customer:id,owner_name,business_name', 'assignment'])->get()
                ->keyBy(fn (Deal $d) => $d->engineer_id ?? ($d->assignment?->isPending() ? $d->assignment->engineer_id : 0))
            : collect();
        $held = $date ? EngineerHold::query()->whereDate('day', $date->toDateString())->whereNull('deal_id')->pluck('note', 'engineer_id') : collect();
        // Already going that way the day before or after: one trip can cover both.
        $trips = $date && $far
            ? $this->between(Deal::query()->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress])
                ->where(fn ($q) => $q->whereNotNull('engineer_id')->orWhereHas('assignments', fn ($a) => $a->pending())), $date->copy()->subDay(), $date->copy()->addDay())
                ->when($exceptDealId, fn ($q) => $q->whereKeyNot($exceptDealId))
                ->with(['customer:id,address,district', 'assignment'])->get(['id', 'engineer_id', 'customer_id', 'install_date'])
                ->filter(fn (Deal $d) => Districts::of($d->customer) === $district)
                ->keyBy(fn (Deal $d) => $d->engineer_id ?? ($d->assignment?->isPending() ? $d->assignment->engineer_id : 0))
            : collect();
        $week = $this->between(Deal::query()->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress])->whereNotNull('engineer_id'), today(), today()->addDays(7))
            ->selectRaw('engineer_id, count(*) as n')->groupBy('engineer_id')->pluck('n', 'engineer_id');
        // Offers waiting for an answer count towards the week too.
        $offered = InstallAssignment::query()->pending()
            ->whereHas('deal', fn ($q) => $this->between($q->whereNull('engineer_id')->whereIn('status', [DealStatus::Pending, DealStatus::Scheduled]), today(), today()->addDays(7)))
            ->selectRaw('engineer_id, count(*) as n')->groupBy('engineer_id')->pluck('n', 'engineer_id');

        $list = $engineers->map(function (User $engineer) use ($district, $far, $big, $busy, $trips, $week, $offered, $held) {
            [$rank, $why] = $this->fit($engineer, $district, $far, $big);
            if ($trip = $trips->get($engineer->id)) {
                [$rank, $why] = [0, 'In '.$district.' on '.$trip->install_date->format('d M')];
            }
            $clash = $busy->get($engineer->id);

            return [
                'id' => $engineer->id,
                'name' => $engineer->name,
                'why' => $clash ? ($clash->engineer_id ? 'Busy: ' : 'Offered: ').$clash->customer->display_name
                    : ($held->has($engineer->id) ? 'Held for this day'.($held[$engineer->id] ? ': '.$held[$engineer->id] : '') : $why),
                'held' => ! $clash && $held->has($engineer->id),
                'busy' => (bool) $clash,
                'week' => (int) ($week[$engineer->id] ?? 0) + (int) ($offered[$engineer->id] ?? 0),
                'signin' => (bool) $engineer->is_active,
                'place' => $engineer->placeLabel(),
                'trip' => (bool) $trips->get($engineer->id),
                'rank' => $rank,
            ];
        })->sortBy([['busy', 'asc'], ['rank', 'asc'], ['week', 'asc'], ['name', 'asc']])->values();

        // Best fit is relative to who is free: when every freelancer there is busy, a free full-timer is next best.
        $cut = max(1, min(2, $list->where('busy', false)->min('rank') ?? 9));
        $list = $list->map(fn ($row) => $row + ['best' => ! $row['busy'] && $row['rank'] <= $cut]);

        return [
            'district' => $district,
            'hint' => $this->hint($list, $engineers, $date, $district, $far, $big, $devices, $planning),
            'engineers' => $list->map(fn ($row) => collect($row)->except('rank')->all())->all(),
        ];
    }

    /** @return array{0: int, 1: string} rank (lower is better) and the reason shown next to the name */
    private function fit(User $engineer, ?string $district, bool $far, bool $big): array
    {
        if (! $engineer->isEngineer()) {
            return [4, 'Office'];
        }
        $areas = $engineer->service_districts ?? [];

        return match ($engineer->engineer_type) {
            EngineerType::Freelance => $district && in_array($district, $areas, true)
                ? [$far && ! $big ? 1 : 2, 'Freelancer in '.$district]
                : [3, $areas ? 'Freelancer, '.implode(', ', array_slice($areas, 0, 2)).(count($areas) > 2 ? ' +'.(count($areas) - 2) : '') : 'Freelancer, no districts set'],
            EngineerType::FullTime => match (true) {
                $district === null => [2, 'Full-time'],
                ! $far => [1, 'Full-time, '.$district],
                $big => [1, 'Full-time, big install'],
                default => [2, 'Full-time, travel to '.$district],
            },
            default => [3, 'Type not set'],
        };
    }

    private function hint(Collection $list, Collection $engineers, ?CarbonInterface $date, ?string $district, bool $far, bool $big, int $devices, bool $planning): string
    {
        $local = $district && $engineers->contains(fn (User $e) => $e->engineer_type === EngineerType::Freelance && in_array($district, $e->service_districts ?? [], true));
        $parts = [match (true) {
            $district === null => 'Add the district to see who works near the client.',
            ! $far => $district.' is covered by the full-time team.',
            $big => $district.', '.$devices.' devices: a big install, full-time engineers first.',
            $local => $district.': freelancers who work there first.',
            default => 'No freelancer works in '.$district.': a full-time engineer travels.',
        }];

        if ($date && ! $date->lt(today()) && $district !== null) {
            $free = $list->where('busy', false);
            if (! $free->contains(fn ($row) => $row['rank'] <= 2)) {
                $parts[] = 'Nobody who fits is free that day: pick another date or someone from Others.';
            } elseif ($list->contains(fn ($row) => $row['rank'] <= 1) && ! $free->contains(fn ($row) => $row['rank'] <= 1)) {
                $parts[] = 'The best fit is busy that day; the next best is shown first.';
            }
        }
        if (! $engineers->contains(fn (User $e) => $e->isEngineer() && $e->engineer_type)) {
            $parts[] = 'Set each engineer\'s type under Team for better picks.';
        }
        if (! $date && $planning) {
            $parts[] = 'Pick the install date to see who is free.';
        }

        return implode(' ', $parts);
    }

    /** Sales that take an engineer's day on this date. */
    private function onDate(CarbonInterface $date, ?int $exceptDealId): Builder
    {
        $day = $date->toDateString();

        return Deal::query()
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereIn('status', self::PLANNED)->whereDate('install_date', $day))
                ->when($date->isToday(), fn ($q) => $q->orWhere(fn ($q) => $q->where('status', DealStatus::InProgress)->whereDate('install_date', '<', $day))))
            ->when($exceptDealId, fn ($q) => $q->whereKeyNot($exceptDealId));
    }

    private function between(Builder $query, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $query->whereDate('install_date', '>=', $from->toDateString())->whereDate('install_date', '<=', $to->toDateString());
    }
}
