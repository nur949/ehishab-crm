<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use App\Enums\PaymentMethod;
use App\Models\Concerns\RecordsActivity;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseClaim extends Model
{
    use RecordsActivity;

    protected $fillable = ['deal_id', 'spent_on', 'note'];

    protected function casts(): array
    {
        return [
            'spent_on' => 'date',
            'paid_on' => 'date',
            'reviewed_at' => 'datetime',
            'total' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'status' => ClaimStatus::class,
            'paid_method' => PaymentMethod::class,
            'receipts' => 'array',
        ];
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExpenseItem::class);
    }

    /** What the company owes or paid: the approved figure once reviewed, the claimed total before. */
    public function payable(): float
    {
        return (float) ($this->approved_amount ?? $this->total);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->runsInstalls()) {
            $query->where('user_id', $user->id);
        }
    }

    /** Approved or paid: money the company accepted as install cost. */
    public function scopeAccepted(Builder $query): void
    {
        $query->whereIn('status', [ClaimStatus::Approved, ClaimStatus::Paid]);
    }

    protected function activityName(): string
    {
        return 'claim';
    }

    protected function activityLabel(): string
    {
        return money($this->total).' · '.Activity::userName($this->user_id);
    }

    protected function activityDescription(string $event, array $changes): ?string
    {
        $status = collect($changes)->firstWhere('field', 'Status');

        return match (true) {
            $event === 'created' => 'Sent cost claim of '.money($this->total).' for '.Activity::userName($this->user_id),
            $event === 'deleted' => 'Removed cost claim of '.money($this->total).' ('.Activity::userName($this->user_id).')',
            $status !== null => 'Set cost claim of '.money($this->total).' ('.Activity::userName($this->user_id).') to '.$status['new'],
            default => 'Edited cost claim of '.money($this->total),
        };
    }
}
