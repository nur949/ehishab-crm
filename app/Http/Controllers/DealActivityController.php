<?php

namespace App\Http\Controllers;

use App\Actions\ChangeDealStatus;
use App\Actions\LogFollowUp;
use App\Actions\RecordPayment;
use App\Enums\DealStatus;
use App\Http\Requests\ChangeStatusRequest;
use App\Http\Requests\FollowUpRequest;
use App\Http\Requests\PaymentRequest;
use App\Models\Deal;
use App\Models\Payment;
use Illuminate\Support\Facades\Gate;

/** Everything done from the sale page after the sale is recorded. */
class DealActivityController extends Controller
{
    public function status(ChangeStatusRequest $request, Deal $deal, ChangeDealStatus $change)
    {
        $to = DealStatus::from($request->validated('status'));
        $change->handle($deal, $to, $request->validated(), $request->user());

        return $this->done($request->boolean('assigning') ? 'Assigned.' : 'Status set to '.$to->label().'.');
    }

    public function followUp(FollowUpRequest $request, Deal $deal, LogFollowUp $log)
    {
        $log->handle($deal, $request->validated(), $request->user());

        return $this->done('Note saved.');
    }

    public function payment(PaymentRequest $request, Deal $deal, RecordPayment $record)
    {
        $payment = $record->handle($deal, $request->validated(), $request->user());

        return $this->done(money($payment->amount).' recorded.');
    }

    public function destroyPayment(Payment $payment, RecordPayment $record)
    {
        Gate::authorize('edit_payments');
        $record->delete($payment);

        return $this->done('Payment removed.');
    }
}
