<?php

namespace App\Models;

use App\Enums\DealStatus;
use App\Enums\Permission;
use App\Notifications\InstallNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Devices bought from a supplier. With a sale it is that install's package,
 * paid once the install is done; without one it is a manual purchase.
 */
class SupplierPurchase extends Model
{
    protected $fillable = ['purchased_on', 'invoice_no', 'note'];

    protected function casts(): array
    {
        return [
            'purchased_on' => 'date',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (SupplierPurchase $purchase) {
            if (! $purchase->reference) {
                $purchase->reference = sprintf('P-%05d', $purchase->id);
                $purchase->saveQuietly();
            }
        });
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierPurchaseItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function due(): Attribute
    {
        return Attribute::get(fn () => max(0, round((float) $this->total - (float) $this->paid_total, 2)));
    }

    public function scopeUnpaid(Builder $query): void
    {
        $query->whereColumn('paid_total', '<', 'total');
    }

    /** Owed and payable now: a manual purchase, or the install it was for is done (or the sale is gone). */
    public function scopePayNow(Builder $query): void
    {
        $query->unpaid()->where(fn ($q) => $q->whereNull('deal_id')
            ->orWhereHas('deal', fn ($d) => $d->where(fn ($d) => $d->whereIn('status', [DealStatus::Installed, DealStatus::Cancelled])->orWhereNotNull('deleted_at'))));
    }

    /** Owed, but paid only when the install it was bought for is done. */
    public function scopeWaitingForInstall(Builder $query): void
    {
        $query->unpaid()->whereHas('deal', fn ($d) => $d->whereNull('deleted_at')->whereIn('status', DealStatus::open()));
    }

    public function isForInstall(): bool
    {
        return $this->deal_id !== null;
    }

    /** Needs paying now (true), waits for its install (false), or is paid (null). Needs deal loaded. */
    public function payableNow(): ?bool
    {
        if ($this->due <= 0) {
            return null;
        }

        return ! $this->deal || $this->deal->trashed() || ! $this->deal->status->isOpen();
    }

    public function refreshTotals(): void
    {
        $this->forceFill([
            'total' => round((float) $this->items()->sum('line_total'), 2),
            'paid_total' => round((float) $this->payments()->sum('amount'), 2),
        ])->save();
    }

    /** The install is done: whoever pays suppliers hears about every package still owed for it. */
    public static function installDone(Deal $deal): void
    {
        $owed = static::where('deal_id', $deal->id)->unpaid()->with('supplier:id,name')->get();
        if ($owed->isEmpty()) {
            return;
        }

        $line = $owed->map(fn (self $p) => $p->supplier->name.' '.money($p->due))->implode(', ');
        User::query()->where('is_active', true)->whereNull('removed_at')->get()
            ->filter(fn (User $user) => $user->hasPermission(Permission::Suppliers))
            ->each(fn (User $user) => $user->notify(new InstallNotice('pay_supplier', $deal,
                "Install {$deal->reference} is done: pay the supplier.", "Owed for its devices: {$line}.")));
    }
}
