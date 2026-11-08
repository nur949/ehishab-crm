<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallAssignment extends Model
{
    protected $fillable = ['note', 'reply'];

    protected function casts(): array
    {
        return ['status' => AssignmentStatus::class, 'responded_at' => 'datetime'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function scopePending(Builder $query): void
    {
        $query->where('status', AssignmentStatus::Pending);
    }

    public function isPending(): bool
    {
        return $this->status === AssignmentStatus::Pending;
    }
}
