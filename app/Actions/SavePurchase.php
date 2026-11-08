<?php

namespace App\Actions;

use App\Enums\PaymentMethod;
use App\Models\Product;
use App\Models\SupplierPurchase;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records a device purchase from a supplier, its devices and anything paid on the spot. */
class SavePurchase
{
    public function handle(array $data, User $by, ?SupplierPurchase $purchase = null): SupplierPurchase
    {
        return DB::transaction(function () use ($data, $by, $purchase) {
            $isNew = ! $purchase;
            $purchase = $purchase ? SupplierPurchase::lockForUpdate()->findOrFail($purchase->id) : new SupplierPurchase;

            $purchase->fill($data);
            $purchase->forceFill(['supplier_id' => $data['supplier_id'], 'deal_id' => $data['deal_id'] ?? null]);
            if ($isNew) {
                $purchase->created_by = $by->id;
            }
            $purchase->save();

            $names = Product::whereIn('id', collect($data['items'])->pluck('product_id')->filter())->pluck('name', 'id');
            $purchase->items()->delete();
            foreach ($data['items'] as $row) {
                $quantity = (int) $row['quantity'];
                $cost = round((float) $row['unit_cost'], 2);
                $purchase->items()->create([
                    'product_id' => $row['product_id'] ?? null,
                    'name' => filled($row['name'] ?? null) ? trim($row['name']) : ($names[$row['product_id'] ?? 0] ?? 'Device'),
                    'quantity' => $quantity,
                    'unit_cost' => $cost,
                    'line_total' => round($quantity * $cost, 2),
                ]);
            }

            if ($isNew && (float) ($data['paid_now'] ?? 0) > 0) {
                $payment = $purchase->payments()->make([
                    'amount' => $data['paid_now'],
                    'paid_on' => $purchase->purchased_on,
                    'method' => $data['paid_method'] ?? PaymentMethod::Cash->value,
                    'note' => 'Paid at purchase',
                ]);
                $payment->paid_by = $by->id;
                $payment->save();
            }

            $purchase->refreshTotals();
            if ($purchase->paid_total > $purchase->total + 0.009) {
                throw ValidationException::withMessages([$isNew ? 'paid_now' : 'items' => 'Paid '.money($purchase->paid_total).' is more than the purchase total of '.money($purchase->total).'.']);
            }

            $purchase->load('supplier:id,name');
            Activity::log($isNew ? 'purchase.created' : 'purchase.updated',
                ($isNew ? 'Bought devices from ' : 'Edited purchase from ').$purchase->supplier->name.' for '.money($purchase->total), $purchase, label: $purchase->reference);

            return $purchase;
        });
    }
}
