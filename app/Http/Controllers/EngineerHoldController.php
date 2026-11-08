<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\User;
use App\Notifications\InstallNotice;
use App\Support\Activity;
use App\Support\EngineerPlanner;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The office keeps an engineer's day before the client is decided. */
class EngineerHoldController extends Controller
{
    public function store(Request $request, User $user, EngineerPlanner $planner)
    {
        abort_unless($request->user()->runsInstalls() && $user->isEngineer(), 403);
        $data = $request->validate([
            'day' => ['required', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:160'],
        ]);
        $day = Carbon::parse($data['day']);
        // A hold an install used comes back first if that install has since moved away.
        $used = EngineerHold::where('engineer_id', $user->id)->whereDate('day', $day->toDateString())->whereNotNull('deal_id')->value('deal_id');
        if ($used && ($deal = Deal::withTrashed()->find($used))) {
            EngineerHold::releaseFor($deal);
        }
        if (EngineerHold::where('engineer_id', $user->id)->whereDate('day', $day->toDateString())->exists()) {
            throw ValidationException::withMessages(['day' => "{$user->name} is already held for that day."]);
        }

        DB::transaction(function () use ($request, $user, $data, $day, $planner) {
            $planner->hold($user->id);
            if ($other = $planner->clash($user->id, $day)) {
                throw ValidationException::withMessages(['day' => "{$user->name} already has an install that day: {$other->customer->display_name}."]);
            }
            $hold = new EngineerHold(['day' => $day->toDateString(), 'note' => $data['note'] ?? null]);
            $hold->forceFill(['engineer_id' => $user->id, 'created_by' => $request->user()->id])->save();
            Activity::log('hold.created', "Held {$user->name} for ".$day->format('D, d M').($hold->note ? " ({$hold->note})" : ''), $user, label: $user->name);
            if (! $user->is($request->user())) {
                $user->notify(new InstallNotice('held', null,
                    'Keep '.$day->format('D, d M').' free: the office has an install for you that day.',
                    $hold->note ? "{$request->user()->name}: {$hold->note}" : "From {$request->user()->name}. The client will follow."));
            }
        });

        return $this->done("{$user->name} is held for ".$day->format('D, d M').'.');
    }

    public function destroy(Request $request, EngineerHold $hold)
    {
        abort_unless($request->user()->runsInstalls(), 403);
        $hold->load('engineer:id,name');
        Activity::log('hold.removed', "Removed the hold on {$hold->engineer?->name} for ".$hold->day->format('D, d M'), $hold->engineer, label: $hold->engineer?->name);
        if ($hold->engineer && ! $hold->deal_id && ! $hold->engineer->is($request->user())) {
            $hold->engineer->notify(new InstallNotice('withdrawn', null, $hold->day->format('D, d M').' is free again: the office no longer needs you that day.'));
        }
        $hold->delete();

        return $this->done('Hold removed.');
    }
}
