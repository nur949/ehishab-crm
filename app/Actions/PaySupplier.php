<?php

namespace App\Actions;

use App\Models\SupplierPayment;
use App\Models\SupplierPurchase;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Money paid to a supplier against one purchase, never more than is owed on it. */
class PaySupplier
{
    public function pay(SupplierPurchase $purchase, array $data, User $by): SupplierPayment
    {
        return DB::transaction(function () use ($purchase, $data, $by) {
            $purchase = SupplierPurchase::lockForUpdate()->with('supplier:id,name')->findOrFail($purchase->id);
            if ((float) $data['amount'] > $purchase->due + 0.009) {
                throw ValidationException::withMessages(['amount' => 'Only '.money($purchase->due).' is owed on this purchase.']);
            }

            $payment = $purchase->payments()->make($data);
            $payment->paid_by = $by->id;
            $payment->save();
            $purchase->refreshTotals();

            Activity::log('purchase.paid', 'Paid '.$purchase->supplier->name.' '.money($payment->amount).' for '.$purchase->reference, $purchase, label: $purchase->reference);

            return $payment;
        });
    }

    public function remove(SupplierPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $purchase = SupplierPurchase::lockForUpdate()->findOrFail($payment->supplier_purchase_id);
            $payment->delete();
            $purchase->refreshTotals();
            Activity::log('purchase.payment_removed', 'Removed a payment of '.money($payment->amount).' from '.$purchase->reference, $purchase, label: $purchase->reference);
        });
    }
}
