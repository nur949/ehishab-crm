<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A calendar month from ?month=YYYY-MM, or any days from ?from=&to=. Defaults to the current month. */
class Period
{
    /** Longest range, so a mistyped year cannot ask for decades of rows. */
    private const MAX_RANGE_YEARS = 5;

    public function __construct(public readonly Carbon $start, public readonly Carbon $end, public readonly bool $isRange = false) {}

    /** A range in the address wins over the month. */
    public static function fromQuery(Request $request): self
    {
        return self::range($request->query('from'), $request->query('to')) ?? self::fromRequest($request->query('month'));
    }

    /** Null when the address asks for neither a month nor a range: the page shows every month. */
    public static function optional(Request $request): ?self
    {
        return self::range($request->query('from'), $request->query('to'))
            ?? ($request->filled('month') ? self::fromRequest($request->query('month')) : null);
    }

    public static function range(mixed $from, mixed $to): ?self
    {
        $start = self::day($from);
        $end = self::day($to);
        if (! $start && ! $end) {
            return null;
        }
        // One side left empty: from that day to today, or that day's month up to it.
        $start ??= $end->copy()->startOfMonth();
        $end ??= $start->lte(today()) ? today() : $start->copy();
        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }
        $start = $start->max($end->copy()->subYears(self::MAX_RANGE_YEARS));

        return new self($start->startOfDay(), $end->endOfDay(), true);
    }

    /** Reads key() back: "2026-10" or "2026-10-05_2026-11-20". */
    public static function fromKey(?string $key): self
    {
        if ($key && str_contains($key, '_')) {
            [$from, $to] = explode('_', $key, 2);

            return self::range($from, $to) ?? self::fromRequest(null);
        }

        return self::fromRequest($key);
    }

    private static function day(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $day = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $value), null, false);

        return $day?->format('Y-m-d') === $value ? $day : null;
    }

    public static function fromRequest(?string $month): self
    {
        $start = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month)
            ? Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay()
            : today()->startOfMonth();

        return new self($start, $start->copy()->endOfMonth());
    }

    public function key(): string
    {
        return $this->isRange
            ? $this->start->format('Y-m-d').'_'.$this->end->format('Y-m-d')
            : $this->start->format('Y-m');
    }

    /** Query string that opens another page on the same days. */
    public function query(): array
    {
        return $this->isRange
            ? ['from' => $this->start->toDateString(), 'to' => $this->end->toDateString()]
            : ['month' => $this->key()];
    }

    public function label(): string
    {
        if (! $this->isRange) {
            return $this->start->format('F Y');
        }
        if ($this->start->isSameDay($this->end)) {
            return $this->start->format('d M Y');
        }

        return $this->start->format($this->start->isSameYear($this->end) ? 'd M' : 'd M Y').' to '.$this->end->format('d M Y');
    }

    /** Short name for headings: "October", or the range itself. */
    public function name(): string
    {
        return $this->isRange ? $this->label() : $this->start->format('F');
    }

    public function previous(): string
    {
        return $this->start->copy()->subMonthNoOverflow()->format('Y-m');
    }

    public function next(): ?string
    {
        $next = $this->start->copy()->addMonthNoOverflow();

        return $next->gt(today()) ? null : $next->format('Y-m');
    }

    /** SQL expression grouping a date column by YYYY-MM on MySQL and SQLite. */
    public static function monthExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }
}
