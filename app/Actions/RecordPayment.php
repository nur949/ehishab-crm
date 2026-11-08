<?php

namespace App\Actions;

use App\Enums\PaymentType;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\InstallNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPayment
{
    public function handle(Deal $deal, array $data, User $by): Payment
    {
        return DB::transaction(function () use ($deal, $data, $by) {
            // Lock the sale so two people collecting at once cannot both pass the due check.
            $deal = Deal::lockForUpdate()->findOrFail($deal->id);
            $type = PaymentType::from($data['type']);

            if ($type->countsTowardSale() && (float) $data['amount'] > $deal->due + 0.009) {
                throw ValidationException::withMessages(['amount' => 'Amount is more than the due of '.money($deal->due).'.']);
            }

            $payment = $deal->payments()->make($data);
            $payment->received_by = $by->id;
            $payment->save();

            $deal->refreshTotals();

            if ($deal->sold_by && $deal->sold_by !== $by->id) {
                User::query()->whereKey($deal->sold_by)->where('is_active', true)->whereNull('removed_at')->first()
                    ?->notify(new InstallNotice('payment', $deal, money($payment->amount)." received on {$deal->reference}.", 'By '.$by->name.'.'));
            }

            return $payment;
        });
    }

    public function delete(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $deal = Deal::lockForUpdate()->findOrFail($payment->deal_id);
            $payment->delete();
            $deal->refreshTotals();
        });
    }
}
