<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Payment;
use App\Support\Period;
use Illuminate\Http\Request;

/** Money screen for managers: every payment received. */
class FinanceController extends Controller
{
    public function payments(Request $request)
    {
        $period = Period::fromQuery($request);
        $query = Payment::query()->onLiveSales()
            ->whereBetween('paid_on', [$period->start->toDateString(), $period->end->toDateString()])
            ->when(PaymentType::tryFrom((string) $request->query('type')), fn ($q, $t) => $q->where('type', $t))
            ->when(PaymentMethod::tryFrom((string) $request->query('method')), fn ($q, $m) => $q->where('method', $m));

        if ($request->query('export') === 'csv') {
            $rows = (clone $query)->with(['deal:id,reference,customer_id', 'deal.customer:id,owner_name,business_name', 'receiver:id,name'])->orderBy('paid_on')->orderBy('id');

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Date', 'Sale', 'Client', 'Type', 'Method', 'Reference', 'Received by', 'Amount']);
                $rows->chunk(500, function ($payments) use ($out) {
                    foreach ($payments as $p) {
                        fputcsv($out, [$p->paid_on?->format('d-m-Y'), $p->deal?->reference, $p->deal?->customer?->display_name, $p->type->label(), $p->method->label(), $p->reference, $p->receiver?->name, $p->amount]);
                    }
                });
                fclose($out);
            }, 'payments-'.$period->key().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('finance.payments', [
            'period' => $period,
            'totals' => (clone $query)->selectRaw('type, SUM(amount) as total, COUNT(*) as n')->groupBy('type')->get()->keyBy(fn ($r) => $r->type->value),
            'byMethod' => (clone $query)->selectRaw('method, SUM(amount) as total')->groupBy('method')->pluck('total', 'method'),
            'payments' => $query->with(['deal:id,reference,customer_id', 'deal.customer:id,owner_name,business_name', 'receiver:id,name'])
                ->orderByDesc('paid_on')->orderByDesc('id')->paginate(40)->withQueryString(),
        ]);
    }
}
