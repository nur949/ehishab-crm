<?php

namespace App\Models;

use App\Enums\DealStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A day kept for an engineer before the client is known; used by the first install that day. */
class EngineerHold extends Model
{
    protected $fillable = ['day', 'note'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /**
     * Frees the holds this sale used once it no longer takes that engineer's
     * day: cancelled, deleted, moved, declined or given to someone else.
     */
    public static function releaseFor(Deal $deal): void
    {
        $holds = static::where('deal_id', $deal->id)->get();
        if ($holds->isEmpty()) {
            return;
        }
        $planned = ! $deal->trashed() && in_array($deal->status, [DealStatus::Pending, DealStatus::Scheduled, DealStatus::InProgress], true);
        $crew = $deal->engineer_id ?? InstallAssignment::where('deal_id', $deal->id)->pending()->value('engineer_id');
        $day = $deal->install_date?->toDateString();

        $holds->reject(fn (self $hold) => $planned && $hold->engineer_id === $crew && $hold->day->toDateString() === $day)
            ->each(fn (self $hold) => $hold->forceFill(['deal_id' => null])->save());
    }

    /** Still waiting for its client, today or later. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('deal_id')->whereDate('day', '>=', today()->toDateString());
    }
}
