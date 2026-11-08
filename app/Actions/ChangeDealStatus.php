<?php

namespace App\Actions;

use App\Enums\DealStatus;
use App\Enums\FollowUpKind;
use App\Models\Deal;
use App\Models\User;
use App\Notifications\InstallNotice;
use App\Support\EngineerPlanner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only place a sale moves through the install pipeline. Stamps the dates
 * each step needs and leaves a line in the timeline.
 */
class ChangeDealStatus
{
    public function __construct(private AssignEngineer $engineers, private EngineerPlanner $planner) {}

    public function handle(Deal $deal, DealStatus $to, array $data, User $by): Deal
    {
        return DB::transaction(function () use ($deal, $to, $data, $by) {
            $deal = Deal::lockForUpdate()->findOrFail($deal->id);
            $assigns = array_key_exists('engineer_id', $data) && $by->runsInstalls();
            $this->planner->hold($assigns ? (int) $data['engineer_id'] : $this->planner->holder($deal));
            $from = $deal->status;
            $dayBefore = $deal->install_date?->toDateString();
            // Read while it is still on hold: the engineer whose offer the hold took back.
            $returning = ! $assigns && $from === DealStatus::OnHold && in_array($to, [DealStatus::Scheduled, DealStatus::Pending], true)
                && ! $deal->engineer_id ? $deal->engineerToSuggest() : null;
            $before = $this->planner->snapshot($deal);
            $lines = [];

            switch ($to) {
                case DealStatus::Scheduled:
                    $deal->install_date = $data['install_date'];
                    $deal->planned_on = $data['install_date'];
                    $lines[] = 'Install date '.Carbon::parse($data['install_date'])->format('d M Y').'.';
                    break;

                case DealStatus::InProgress:
                    // Started early: the engineer's day is today, not the planned one.
                    if (! $deal->install_date || $deal->install_date->gt(today())) {
                        $deal->install_date = today();
                    }
                    break;

                case DealStatus::Installed:
                    $deal->installed_at = $data['installed_at'] ?? $deal->installed_at ?? today();
                    $deal->cancel_reason = null;
                    break;

                case DealStatus::Cancelled:
                    $deal->cancel_reason = $data['cancel_reason'];
                    $lines[] = 'Reason: '.$data['cancel_reason'];
                    break;

                case DealStatus::Pending:
                case DealStatus::OnHold:
                    $deal->installed_at = null;
                    break;
            }

            if ($to !== DealStatus::Cancelled) {
                $deal->cancel_reason = null;
            }
            if ($to !== DealStatus::Installed && $from === DealStatus::Installed) {
                $deal->installed_at = null;
            }

            $deal->status = $to;
            $deal->save();

            if ($assigns) {
                $this->engineers->assign($deal, $data['engineer_id'] ? (int) $data['engineer_id'] : null, $by);
            } elseif ($returning && $deal->install_date) {
                // Back from hold with a date: the engineer the hold took it from is asked again.
                $this->engineers->assign($deal, $returning, $by);
            } elseif (! $deal->engineer_id && in_array($to, [DealStatus::InProgress, DealStatus::Installed], true) && ($offered = $this->planner->holder($deal))) {
                // Started or done while still offered: the engineer it was offered to is doing it.
                $this->engineers->assign($deal, $offered, $by);
            }
            if (in_array($to, [DealStatus::Cancelled, DealStatus::OnHold], true)) {
                $this->engineers->withdrawOffer($deal, $by, $to === DealStatus::Cancelled ? 'The sale was cancelled.' : 'The sale is on hold.');
            }
            $this->planner->ensureFree($deal, $before, $by);

            if (filled($data['note'] ?? null)) {
                $lines[] = trim($data['note']);
            }
            $headline = $from === $to ? $to->label().' details updated.' : 'Moved from '.$from->label().' to '.$to->label().'.';
            $deal->followUps()->make([
                'kind' => FollowUpKind::System,
                'body' => trim($headline.' '.implode(' ', $lines)),
            ])->forceFill(['user_id' => $by->id])->save();

            if ($from !== $to) {
                $this->tellPeopleOnIt($deal, $to, $by, $assigns);
            } elseif ($dayBefore && $deal->install_date && $deal->install_date->toDateString() !== $dayBefore) {
                $this->tellOfNewDate($deal, $by);
            }

            return $deal;
        }, 3);
    }

    /** The engineer on it (or offered it) and the seller hear when the install day moves. */
    private function tellOfNewDate(Deal $deal, User $by): void
    {
        $client = $deal->customer()->first(['id', 'owner_name', 'business_name'])?->display_name;
        $crew = $deal->engineer_id ?? $this->planner->holder($deal);
        User::query()->whereKey(array_filter([$deal->sold_by, $crew]))->whereKeyNot($by->id)
            ->where('is_active', true)->whereNull('removed_at')->get()
            ->each(fn (User $person) => $person->notify(new InstallNotice('status', $deal, "{$client} ({$deal->reference}) moved to {$deal->install_date->format('D, d M')}.", 'By '.$by->name.'.')));
    }

    /** The seller and the engineer hear when a sale moves, unless they moved it. Stopped installs already told the engineer (withdrawOffer). */
    private function tellPeopleOnIt(Deal $deal, DealStatus $to, User $by, bool $engineerJustTold = false): void
    {
        $client = $deal->customer()->first(['id', 'owner_name', 'business_name'])?->display_name;
        $stopped = $engineerJustTold || in_array($to, [DealStatus::Cancelled, DealStatus::OnHold], true);
        User::query()->whereKey(array_filter([$deal->sold_by, $stopped ? null : $deal->engineer_id]))->whereKeyNot($by->id)
            ->where('is_active', true)->whereNull('removed_at')->get()
            ->each(fn (User $person) => $person->notify(new InstallNotice('status', $deal, "{$client} ({$deal->reference}) is now {$to->label()}.", 'By '.$by->name.'.')));
    }
}
