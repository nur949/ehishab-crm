<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\BillingCycle;
use App\Enums\DealStatus;
use App\Enums\PaymentType;
use App\Models\Concerns\RecordsActivity;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Deal extends Model
{
    use RecordsActivity, SoftDeletes;

    protected $fillable = [
        'customer_id', 'sold_by', 'engineer_id', 'sale_date', 'software_price', 'discount',
        'maintenance_fee', 'billing_cycle', 'branches', 'install_date', 'install_note', 'notes', 'requirement_text',
    ];

    protected $attributes = [
        'status' => 'pending',
        'billing_cycle' => 'monthly',
        'branches' => 1,
    ];

    protected function casts(): array
    {
        return [
            'sale_date' => 'date',
            'install_date' => 'date',
            'planned_on' => 'date',
            'installed_at' => 'date',
            'next_follow_up_on' => 'date',
            'software_price' => 'decimal:2',
            'hardware_total' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'maintenance_fee' => 'decimal:2',
            'status' => DealStatus::class,
            'billing_cycle' => BillingCycle::class,
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Deal $deal) {
            if (! $deal->reference) {
                $deal->reference = sprintf('S-%05d', $deal->id);
                $deal->saveQuietly();
            }
        });
        static::saved(function (Deal $deal) {
            EngineerHold::releaseFor($deal);
            if ($deal->wasChanged('status') && $deal->status === DealStatus::Installed) {
                SupplierPurchase::installDone($deal);
            }
        });
        static::deleted(fn (Deal $deal) => EngineerHold::releaseFor($deal));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DealItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('paid_on')->latest('id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class)->latest()->latest('id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(ExpenseClaim::class);
    }

    public function latestFollowUp(): HasOne
    {
        return $this->hasOne(FollowUp::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('kind', '!=', 'system'));
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(InstallAssignment::class)->latest('id');
    }

    /** The newest engineer assignment; sales from before assignments existed have none. */
    /** Under way with an engineer on it: the client's review is what submits it. */
    public function finishesByReview(): bool
    {
        return $this->status === DealStatus::InProgress && $this->engineer_id !== null;
    }

    /** A review link only works while the install is being finished or is done. */
    public function acceptsReview(): bool
    {
        return $this->finishesByReview() || $this->status === DealStatus::Installed;
    }

    public function challans(): HasMany
    {
        return $this->hasMany(DeviceChallan::class);
    }

    /** The device list last sent to a supplier. */
    public function challan(): HasOne
    {
        return $this->hasOne(DeviceChallan::class)->latestOfMany();
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(SupplierPurchase::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(InstallReview::class);
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(InstallAssignment::class)->latestOfMany();
    }

    /**
     * The install requirement as a WhatsApp message for the engineer, using
     * WhatsApp's own *bold*. Needs the full customer and items loaded. The NID
     * number never goes in a message, only whether it was received.
     */
    public function jobMessage(): string
    {
        $c = $this->customer;
        $papers = $c->requirements();
        $got = fn (bool $yes) => $yes ? 'received' : 'not received';
        $address = implode(', ', array_filter([$c->address, $c->district]));
        $engineer = $this->relationLoaded('engineer') ? ($this->engineer ?? ($this->relationLoaded('assignment') && $this->assignment?->relationLoaded('engineer') ? $this->offeredTo() : null)) : null;
        $officeNote = $this->relationLoaded('assignment') ? $this->assignment?->note : null;
        $devices = $this->items->isEmpty()
            ? ['Client has their own hardware']
            : $this->items->map(fn ($i) => '- '.$i->name.($i->quantity > 1 ? ' x'.$i->quantity : ''))->all();

        $lines = [
            '*Installation job '.$this->reference.'*',
            '',
            '*Client*',
            $c->business_name ?: null,
            $c->owner_name ?: null,
            'Phone: '.(implode(', ', $c->phones) ?: '-'),
            $c->emergency_contact ? 'Emergency contact: '.$c->emergency_contact : null,
            'Address: '.($address ?: '-'),
            $address ? 'Map: https://maps.google.com/?q='.rawurlencode($address) : null,
            '',
            '*Install*',
            'Date: '.($this->install_date?->format('D, d M Y') ?? 'not fixed yet'),
            $engineer ? 'Engineer: '.$engineer->name : null,
            $this->branches > 1 ? 'Branches: '.$this->branches : null,
            '',
            '*Devices*',
            ...$devices,
            '',
            '*Papers*',
            'NID: '.$got($papers['NID']),
            'Business logo: '.$got($papers['Business logo']),
            'Visiting card: '.$got($papers['Visiting card']),
            '',
            '*Payment*',
            'Software: '.money($this->software_price),
            $this->hardware_total > 0 ? 'Devices: '.money($this->hardware_total) : null,
            $this->discount > 0 ? 'Discount: '.money($this->discount) : null,
            'Total: '.money($this->total),
            'Paid: '.money($this->paid_total),
            '*Collect on site: '.money($this->due).'*',
            'Maintenance: '.$this->maintenanceLabel(),
        ];
        if ($this->install_note || $officeNote) {
            array_push($lines, '', '*Notes*', $this->install_note ?: null, $officeNote ? 'Office: '.$officeNote : null);
        }
        array_push($lines, '', 'Details: '.route('deals.show', $this));

        return implode("\n", array_filter($lines, fn ($line) => $line !== null));
    }

    /** jobMessage as HTML for the preview: escaped, with *bold* lines shown bold. */
    public function jobMessageHtml(): string
    {
        return collect(explode("\n", $this->jobMessage()))
            ->map(fn ($line) => preg_replace('/\*(.+?)\*/u', '<strong>$1</strong>', e($line)))
            ->implode('<br>');
    }

    /** Waiting for the engineer on it to accept. */
    /**
     * The status chip as people read it: a scheduled install with an engineer
     * on it (or offered to one) shows as Assigned.
     */
    public function statusChip(): string
    {
        $assigned = $this->status === DealStatus::Scheduled
            && ($this->engineer_id || ($this->relationLoaded('assignment') && $this->awaitsEngineer()));

        return $assigned ? '<span class="chip chip-assigned">Assigned</span>' : chip($this->status);
    }

    /** Offered to an engineer who has not answered yet. Needs assignment loaded. */
    public function awaitsEngineer(): bool
    {
        return (bool) $this->assignment?->isPending();
    }

    /** The engineer it is offered to and waiting on. Needs assignment.engineer loaded. */
    public function offeredTo(): ?User
    {
        return $this->awaitsEngineer() ? $this->assignment->engineer : null;
    }

    /**
     * The engineer to put on it next: the one on it, the one it is offered to,
     * or, for a sale on hold, the one whose offer the hold took back. Needs
     * assignment loaded.
     */
    public function engineerToSuggest(): ?int
    {
        if ($this->engineer_id) {
            return $this->engineer_id;
        }
        $assignment = $this->relationLoaded('assignment') ? $this->assignment : $this->assignment()->first();
        if ($assignment?->isPending()) {
            return $assignment->engineer_id;
        }

        return $this->status === DealStatus::OnHold && $assignment?->status === AssignmentStatus::Withdrawn ? $assignment->engineer_id : null;
    }

    /** Who is going: the engineer on the install, or the one it is offered to. */
    public function crew(): ?User
    {
        return $this->engineer ?? $this->offeredTo();
    }

    /** Whether it waits on anyone's answer; asks the database when the assignment is not loaded. */
    public function isOffered(): bool
    {
        $assignment = $this->relationLoaded('assignment') ? $this->assignment : $this->assignment()->first();

        return (bool) $assignment?->isPending();
    }

    /** Whether the install waits on this person's answer; asks the database when the assignment is not loaded. */
    public function isOfferedTo(User $user): bool
    {
        $assignment = $this->relationLoaded('assignment') ? $this->assignment : $this->assignment()->first();

        return (bool) $assignment?->isPending() && $assignment->engineer_id === $user->id;
    }

    protected function due(): Attribute
    {
        return Attribute::get(fn () => max(0, (float) $this->total - (float) $this->paid_total));
    }

    /** Money still to collect: a cancelled sale owes nothing. */
    public function owes(): bool
    {
        return $this->status !== DealStatus::Cancelled && $this->due > 0;
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', DealStatus::open());
    }

    /** Sales staff see their own sales, engineers their own installs, managers everything. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->isManager()) {
            return;
        }
        if ($user->isEngineer()) {
            // Their installs, and the ones offered to them so they can look before answering.
            $query->forEngineer($user->id);

            return;
        }
        $query->where('sold_by', $user->id);
    }

    /** The engineer's installs and the ones offered to them. */
    public function scopeForEngineer(Builder $query, int $engineerId): void
    {
        $query->where(fn ($q) => $q->where('engineer_id', $engineerId)
            ->orWhereHas('assignments', fn ($a) => $a->pending()->where('engineer_id', $engineerId)));
    }

    public function scopeSoldBetween(Builder $query, Carbon $from, Carbon $to): void
    {
        $query->whereBetween('sale_date', [$from->toDateString(), $to->toDateString()]);
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim(strtr((string) $term, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
        if ($term === '') {
            return;
        }
        $query->where(function (Builder $w) use ($term) {
            $w->where('reference', 'like', "%{$term}%")
                ->orWhereHas('customer', fn (Builder $c) => $c->search($term));
        });
    }

    /** Recalculate hardware, total and the amount paid toward the sale. */
    public function refreshTotals(): void
    {
        $saleTypes = collect(PaymentType::cases())->filter->countsTowardSale()->map->value->all();

        $this->hardware_total = (float) $this->items()->sum('line_total');
        $this->total = max(0, (float) $this->software_price + (float) $this->hardware_total - (float) $this->discount);
        $this->paid_total = (float) Payment::where('deal_id', $this->id)->whereIn('type', $saleTypes)->sum('amount');
        $this->save();
    }

    /** Costs can be claimed while an install is planned or running, and up to 60 days after it is done. */
    public function acceptsCosts(): bool
    {
        return in_array($this->status, [DealStatus::Scheduled, DealStatus::InProgress], true)
            || ($this->status === DealStatus::Installed && $this->installed_at?->gte(today()->subDays(60)));
    }

    public function hasMaintenance(): bool
    {
        return (float) $this->maintenance_fee > 0;
    }

    /** Charge for one billing period across all branches. */
    public function maintenancePeriodAmount(): float
    {
        return (float) $this->maintenance_fee * max(1, (int) $this->branches);
    }

    public function maintenanceLabel(): string
    {
        if (! $this->hasMaintenance()) {
            return 'None';
        }
        $branches = $this->branches > 1 ? ' x '.$this->branches.' branches' : '';

        return money($this->maintenance_fee).($this->billing_cycle?->short() ?? '').$branches;
    }

    protected function activityName(): string
    {
        return 'sale';
    }

    protected function activityLabel(): string
    {
        $ref = $this->reference ?? sprintf('S-%05d', $this->id);

        return trim($ref.' · '.(Activity::customerName($this->customer_id) ?? ''), ' ·');
    }

    protected function activityIgnore(): array
    {
        return ['total', 'paid_total', 'hardware_total', 'next_follow_up_on', 'reference'];
    }

    protected function activityDescription(string $event, array $changes): ?string
    {
        $status = collect($changes)->firstWhere('field', 'Status');

        return match (true) {
            $event === 'created' => 'Created sale '.$this->activityLabel(),
            $event === 'deleted' => 'Deleted sale '.$this->activityLabel(),
            $status !== null => 'Changed status of '.$this->activityLabel().' to '.$status['new'],
            default => 'Edited sale '.$this->activityLabel(),
        };
    }
}
