<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Concerns\RecordsActivity;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use RecordsActivity;

    protected $fillable = ['type', 'method', 'amount', 'paid_on', 'reference', 'note'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_on' => 'date',
            'type' => PaymentType::class,
            'method' => PaymentMethod::class,
        ];
    }

    /** Only payments on sales that still exist; a deleted sale takes its money out of the totals. */
    public function scopeOnLiveSales(Builder $query): void
    {
        $query->whereHas('deal', fn ($q) => $q->whereNull('deals.deleted_at'));
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    protected function activityName(): string
    {
        return 'payment';
    }

    protected function activityLabel(): string
    {
        return money($this->amount).' '.$this->type?->label().' · '.(Activity::dealRef($this->deal_id) ?? 'sale');
    }

    protected function activityDescription(string $event, array $changes): ?string
    {
        $ref = Activity::dealRef($this->deal_id) ?? 'a sale';

        return match ($event) {
            'created' => 'Recorded '.money($this->amount).' ('.$this->type?->label().', '.$this->method?->label().') on '.$ref,
            'deleted' => 'Removed payment of '.money($this->amount).' ('.$this->type?->label().') from '.$ref,
            default => 'Edited payment of '.money($this->amount).' on '.$ref,
        };
    }
}
