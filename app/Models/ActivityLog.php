<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in the activity report: who did what, when, from where. Never edited. */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /** Filter groups for the report: label => action prefixes. */
    public const GROUPS = [
        'sign_in' => ['Sign in and out', ['auth.']],
        'sales' => ['Sales', ['sale.']],
        'notes' => ['Calls and notes', ['note.']],
        'payments' => ['Payments', ['payment.']],
        'clients' => ['Clients', ['client.']],
        'costs' => ['Install costs', ['claim.']],
        'team' => ['Team and access', ['user.', 'impersonate.']],
        'setup' => ['Devices and settings', ['device.', 'setting.']],
    ];

    protected $fillable = ['user_id', 'impersonator_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'description', 'changes', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    public function scopeInGroup(Builder $query, ?string $group): void
    {
        $prefixes = self::GROUPS[$group][1] ?? null;
        if (! $prefixes) {
            return;
        }
        $query->where(function (Builder $q) use ($prefixes) {
            foreach ($prefixes as $prefix) {
                $q->orWhere('action', 'like', $prefix.'%');
            }
        });
    }

    /** Link to the record this line is about, when it still exists in the app. */
    public function subjectUrl(): ?string
    {
        if (! $this->subject_id) {
            return null;
        }

        return match ($this->subject_type) {
            'deal' => route('deals.show', $this->subject_id),
            'customer' => route('customers.show', $this->subject_id),
            'user' => route('engineers.show', $this->subject_id),
            default => null,
        };
    }
}
