<?php

namespace App\Http\Controllers;

use App\Actions\AssignEngineer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** An engineer answers an install offered to them, or the office records their answer from a phone call. */
class AssignmentController extends Controller
{
    public function respond(Request $request, Deal $deal, AssignEngineer $engineers)
    {
        Gate::authorize('respondToAssignment', $deal);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'decline'])],
            'reply' => ['nullable', 'required_if:decision,decline', 'string', 'max:500'],
            'engineer' => ['nullable', 'integer'],
        ], ['reply.required_if' => 'Tell the office why you cannot take this install.']);

        $accept = $data['decision'] === 'accept';
        $me = $request->user();
        // An engineer answers for themselves; the office answers for the engineer named on the page it saw.
        $engineer = $deal->isOfferedTo($me) ? $me : User::find($data['engineer'] ?? 0);
        if (! $engineer) {
            return $this->failed('This install is no longer waiting for an answer. Refresh the page.');
        }
        $engineers->respond($deal, $engineer, $accept, $data['reply'] ?? null, $me);

        if (! $me->is($engineer)) {
            return $this->done($accept ? "Saved. The install is {$engineer->name}'s now." : 'Saved. The install needs another engineer.');
        }

        // After declining, the sale is no longer theirs to see.
        return $accept
            ? $this->done('Install accepted. It is on your list.')
            : $this->done('Install declined. The office will give it to someone else.', route('engineers.me'));
    }
}
