<?php

namespace App\Actions;

use App\Enums\FollowUpKind;
use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LogFollowUp
{
    public function handle(Deal $deal, array $data, User $by): FollowUp
    {
        return DB::transaction(function () use ($deal, $data, $by) {
            $followUp = $deal->followUps()->make(['kind' => FollowUpKind::Note, 'body' => $data['body']]);
            $followUp->user_id = $by->id;
            $followUp->save();

            return $followUp;
        });
    }
}
