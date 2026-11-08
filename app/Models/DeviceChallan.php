<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A device list sent to a supplier for one install. Names and quantities only, never prices. */
class DeviceChallan extends Model
{
    protected $fillable = ['lines', 'note'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'received_at' => 'datetime'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /**
     * The challan as a WhatsApp message, using WhatsApp's own *bold*: the devices
     * and nothing else. The note is added in the browser (challanSend in ui.js).
     */
    public static function message(Deal $deal): string
    {
        $lines = $deal->items->values()->map(fn (DealItem $item, int $i) => ($i + 1).'. '.$item->name.' - Qty: '.$item->quantity);

        return implode("\n", ['*CHALLAN*', '', ...$lines, 'Total qty: '.$deal->items->sum('quantity')]);
    }
}
