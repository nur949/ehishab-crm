<?php

namespace App\Http\Controllers;

use App\Actions\ExpenseClaims;
use App\Enums\ClaimStatus;
use App\Enums\PaymentMethod;
use App\Http\Requests\ExpenseClaimRequest;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $period = Period::optional($request);
        $status = ClaimStatus::tryFrom((string) $request->query('status'));

        $base = fn () => ExpenseClaim::query()->visibleTo($user)
            ->when($period, fn ($q) => $q->whereBetween('spent_on', [$period->start->toDateString(), $period->end->toDateString()]))
            ->when($user->runsInstalls() && $request->integer('engineer'), fn ($q) => $q->where('user_id', $request->integer('engineer')));

        $totals = $base()->selectRaw('status, COUNT(*) as n, SUM(COALESCE(approved_amount, total)) as amount')
            ->groupBy('status')->get()->keyBy(fn ($r) => $r->status->value);

        $byCategory = DB::table('expense_items')
            ->join('expense_claims', 'expense_claims.id', '=', 'expense_items.expense_claim_id')
            ->whereIn('expense_claims.id', $base()->accepted()->select('id'))
            ->selectRaw('expense_items.category, SUM(expense_items.amount) as amount')
            ->groupBy('expense_items.category')->orderByDesc('amount')->pluck('amount', 'category');

        return view('expenses.index', [
            'period' => $period,
            'status' => $status,
            'totals' => $totals,
            'byCategory' => $byCategory,
            'claims' => $base()->when($status, fn ($q) => $q->where('status', $status))
                ->with(['engineer:id,name,bkash_number', 'items', 'deal:id,reference,customer_id', 'deal.customer:id,owner_name,business_name', 'reviewer:id,name'])
                ->orderByRaw("CASE WHEN status = 'submitted' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
                ->latest('spent_on')->latest('id')->paginate(25)->withQueryString(),
            'engineers' => $user->runsInstalls() ? User::pickList('engineers') : [],
            'dealOptions' => $user->isEngineer() ? EngineerController::dealOptions($user) : [],
        ]);
    }

    public function store(ExpenseClaimRequest $request, ExpenseClaims $claims)
    {
        $claim = $claims->submit($request->safe()->except('receipts'), $request->file('receipts', []), $request->user());

        return $this->done('Cost claim of '.money($claim->total).' sent for approval.');
    }

    public function review(Request $request, ExpenseClaim $claim, ExpenseClaims $claims)
    {
        Gate::authorize('review', $claim);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject', 'pay'])],
            'approved_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'review_note' => ['nullable', 'required_if:decision,reject', 'string', 'max:255'],
            'paid_on' => ['required_if:decision,pay', 'nullable', 'date', 'before_or_equal:today'],
            'paid_method' => ['required_if:decision,pay', 'nullable', Rule::enum(PaymentMethod::class)],
            'paid_reference' => ['nullable', 'string', 'max:100'],
        ], ['review_note.required_if' => 'Write why the claim is rejected.']);

        match ($data['decision']) {
            'approve' => $claims->approve($claim, isset($data['approved_amount']) ? (float) $data['approved_amount'] : null, $data['review_note'] ?? null, $request->user()),
            'reject' => $claims->reject($claim, $data['review_note'], $request->user()),
            'pay' => $claims->pay($claim, $data, $request->user()),
        };

        return $this->done(match ($data['decision']) {
            'approve' => 'Claim approved.',
            'reject' => 'Claim rejected.',
            'pay' => 'Marked as paid.',
        });
    }

    public function destroy(ExpenseClaim $claim, ExpenseClaims $claims)
    {
        Gate::authorize('delete', $claim);
        $claims->delete($claim);

        return $this->done('Claim removed.');
    }

    public function receipt(ExpenseClaim $claim, int $index)
    {
        Gate::authorize('view', $claim);
        $path = $claim->receipts[$index] ?? abort(404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'receipt-'.$claim->id.'-'.($index + 1).'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
