<?php

namespace App\Models;

use App\Enums\FollowUpKind;
use App\Enums\FollowUpOutcome;
use App\Models\Concerns\RecordsActivity;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class FollowUp extends Model
{
    use RecordsActivity;

    protected $fillable = ['kind', 'outcome', 'body', 'next_follow_up_on'];

    protected function casts(): array
    {
        return [
            'kind' => FollowUpKind::class,
            'outcome' => FollowUpOutcome::class,
            'next_follow_up_on' => 'date',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function activityName(): string
    {
        return 'note';
    }

    protected function activityLabel(): string
    {
        return Activity::dealRef($this->deal_id) ?? 'sale';
    }

    /** Status changes write their own line, so system entries are skipped here. */
    protected function activityDescription(string $event, array $changes): ?string
    {
        if ($event !== 'created' || $this->kind === FollowUpKind::System) {
            return null;
        }
        $body = '"'.Str::limit($this->body, 160).'"';

        return $this->outcome
            ? 'Logged a call on '.$this->activityLabel().' ('.$this->outcome->label().'): '.$body
            : 'Added a note on '.$this->activityLabel().': '.$body;
    }
}
