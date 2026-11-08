<?php

namespace App\Actions;

use App\Enums\AssignmentStatus;
use App\Enums\DealStatus;
use App\Enums\FollowUpKind;
use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\InstallAssignment;
use App\Models\User;
use App\Notifications\InstallNotice;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Offers an install to an engineer. It becomes theirs only when they accept
 * (in their account, or the office records a yes given on the phone); until
 * then the sale has no engineer but the offer holds that engineer's day.
 * It is given straight away when there is nobody to ask: people assigning
 * themselves, office staff doing the install, or work already under way or
 * done. Declining leaves the install without an engineer.
 */
class AssignEngineer
{
    /** Runs inside the caller's transaction; $deal->status already holds its new value. */
    public function assign(Deal $deal, ?int $engineerId, User $by, ?string $note = null): void
    {
        $engineerId = $engineerId ?: null;
        $offer = InstallAssignment::where('deal_id', $deal->id)->pending()->with('engineer:id,name')->latest('id')->first();
        $engineer = $engineerId ? User::findOrFail($engineerId) : null;
        $now = $engineer && ($engineer->is($by) || ! $engineer->isEngineer() || in_array($deal->status, [DealStatus::InProgress, DealStatus::Installed], true));

        if ($engineerId === $deal->engineer_id && ! $offer) {
            return;
        }
        if ($engineerId && $offer?->engineer_id === $engineerId) {
            if (! $now) {
                return;
            }
            // The office started or finished the work with the engineer it was offered to.
            $offer->forceFill(['status' => AssignmentStatus::Accepted, 'responded_at' => now()])->save();
            $deal->engineer_id = $engineer->id;
            $deal->save();
            $deal->unsetRelation('assignment');
            $this->note($deal, $by, "Assigned to {$engineer->name} when the work was recorded.");
            $this->tell($engineer, $by, 'assigned', $deal, 'You are on an install: '.$this->client($deal).'.');

            return;
        }
        if ($engineer && ! $now && ! in_array($deal->status, [DealStatus::Pending, DealStatus::Scheduled], true)) {
            throw ValidationException::withMessages(['engineer_id' => 'Move the sale back to Pending or Scheduled before offering it to an engineer.']);
        }

        if ($offer) {
            $offer->forceFill(['status' => AssignmentStatus::Withdrawn, 'responded_at' => now()])->save();
            $this->tell($offer->engineer, $by, 'withdrawn', $deal, 'The office took back an install it offered you: '.$this->client($deal).'.');
        }
        if ($deal->engineer_id && $deal->engineer_id !== $engineerId) {
            $previous = User::find($deal->engineer_id, ['id', 'name']);
            $deal->engineer_id = null;
            $this->tell($previous, $by, 'removed', $deal, 'You were taken off an install: '.$this->client($deal).'.');
        }
        if (! $engineerId) {
            if ($deal->isDirty()) {
                $deal->save();
            }
            $deal->unsetRelation('assignment');
            $this->note($deal, $by, 'Engineer taken off this install.');

            return;
        }
        // Back to the engineer already on it: only the other offer was dropped.
        if ($engineerId === $deal->engineer_id) {
            $deal->save();
            $deal->unsetRelation('assignment');

            return;
        }

        $assignment = new InstallAssignment(['note' => $note]);
        $assignment->deal()->associate($deal);
        $assignment->forceFill([
            'engineer_id' => $engineer->id,
            'assigned_by' => $by->id,
            'status' => $now ? AssignmentStatus::Accepted : AssignmentStatus::Pending,
            'responded_at' => $now ? now() : null,
        ])->save();

        if ($now) {
            $deal->engineer_id = $engineer->id;
        }
        $deal->save();
        $deal->unsetRelation('assignment');

        if ($now) {
            $this->note($deal, $by, "Assigned to {$engineer->name}.", $note);
            if ($engineer->isEngineer()) {
                $this->tell($engineer, $by, 'assigned', $deal, 'You are on an install: '.$this->client($deal).'.');
            }

            return;
        }
        $this->note($deal, $by, "Offered to {$engineer->name}. It is theirs once they accept.", $note);
        $when = $deal->install_date ? ' on '.$deal->install_date->format('D, d M') : '';
        $this->tell($engineer, $by, 'offered', $deal, "New install for you{$when}: {$this->client($deal)}.", $note ? "{$by->name}: {$note}" : "From {$by->name}. Accept or decline it.");
    }

    /** A cancelled or paused sale takes back its open offer, so nobody accepts work that is not happening. */
    public function withdrawOffer(Deal $deal, User $by, string $why): void
    {
        $offer = InstallAssignment::where('deal_id', $deal->id)->pending()->with('engineer:id,name')->latest('id')->first();
        if (! $offer) {
            // Nothing waiting, but the engineer who took it should know too.
            $this->tell($deal->engineer_id ? User::find($deal->engineer_id, ['id', 'name']) : null, $by, 'withdrawn', $deal, "An install of yours is off: {$this->client($deal)}. {$why}");

            return;
        }
        $offer->forceFill(['status' => AssignmentStatus::Withdrawn, 'responded_at' => now()])->save();
        $deal->unsetRelation('assignment');
        EngineerHold::releaseFor($deal);
        $this->tell($offer->engineer, $by, 'withdrawn', $deal, "An install offered to you is off: {$this->client($deal)}. {$why}");
    }

    /**
     * The engineer's answer, from their account or, for someone without a sign
     * in, recorded by the office after a phone call ($by is then the office).
     */
    public function respond(Deal $deal, User $engineer, bool $accept, ?string $reply = null, ?User $by = null): InstallAssignment
    {
        $by ??= $engineer;

        if (! $by->is($engineer) && ! $by->runsInstalls()) {
            throw ValidationException::withMessages(['decision' => 'Only the engineer or the office can answer this install.']);
        }

        return DB::transaction(function () use ($deal, $engineer, $accept, $reply, $by) {
            $deal = Deal::lockForUpdate()->findOrFail($deal->id);
            $assignment = InstallAssignment::where('deal_id', $deal->id)->latest('id')->lockForUpdate()->first();

            if (! $assignment?->isPending() || $assignment->engineer_id !== $engineer->id || ! $deal->status->isOpen()) {
                throw ValidationException::withMessages(['decision' => 'This install is no longer waiting for an answer.']);
            }

            $assignment->forceFill([
                'status' => $accept ? AssignmentStatus::Accepted : AssignmentStatus::Declined,
                'reply' => filled($reply) ? trim($reply) : null,
                'responded_at' => now(),
            ])->save();

            if ($accept) {
                $deal->engineer_id = $engineer->id;
                $deal->save();
            } else {
                EngineerHold::releaseFor($deal);
            }

            $byPhone = ! $by->is($engineer);
            $line = match (true) {
                $accept && $byPhone => "{$by->name} spoke to {$engineer->name} on the phone: they accepted the install.",
                $accept => "{$engineer->name} accepted the install.",
                $byPhone => "{$by->name} spoke to {$engineer->name} on the phone: they cannot take it. It needs another engineer.",
                default => "{$engineer->name} declined the install. It needs another engineer.",
            };
            $this->note($deal, $by, $line, $reply);
            Activity::log('assignment.'.($accept ? 'accepted' : 'declined'), ($accept ? 'Accepted' : 'Declined').' install '.$deal->reference.($byPhone ? ' for '.$engineer->name : ''), $deal, [], $deal->reference);

            $assigner = $assignment->assigned_by ? User::find($assignment->assigned_by, ['id', 'name']) : null;
            $this->tell($assigner, $by, $accept ? 'accepted' : 'declined', $deal,
                $accept ? "{$engineer->name} accepted {$this->client($deal)}." : "{$engineer->name} declined {$this->client($deal)}. It needs another engineer.",
                filled($reply) ? trim($reply) : null);

            return $assignment;
        }, 3);
    }

    /** A notice in their account, never to the person who did it themselves. */
    private function tell(?User $to, User $by, string $kind, Deal $deal, string $title, ?string $body = null): void
    {
        if ($to && ! $to->is($by)) {
            $to->notify(new InstallNotice($kind, $deal, $title, $body));
        }
    }

    private function client(Deal $deal): string
    {
        $customer = $deal->relationLoaded('customer') ? $deal->customer : $deal->customer()->first(['id', 'owner_name', 'business_name']);

        return trim(($customer?->display_name ?? 'a client').' ('.$deal->reference.')');
    }

    private function note(Deal $deal, User $by, string $body, ?string $extra = null): void
    {
        $deal->followUps()->make([
            'kind' => FollowUpKind::System,
            'body' => trim($body.(filled($extra) ? ' '.trim($extra) : '')),
        ])->forceFill(['user_id' => $by->id])->save();
    }
}
