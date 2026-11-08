<?php

namespace App\Http\Controllers;

use App\Actions\AssignEngineer;
use App\Actions\SaveDeal;
use App\Enums\DealStatus;
use App\Http\Requests\DealRequest;
use App\Models\Deal;
use App\Models\InstallReview;
use App\Models\Product;
use App\Models\User;
use App\Support\Period;
use App\Support\RequirementParser;
use App\Support\Sanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DealController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Deal::query()->visibleTo($user)->search($request->query('q'));

        $period = Period::optional($request);
        if ($period) {
            $query->soldBetween($period->start, $period->end);
        }
        // Installs done in a month (by install date), as the dashboard counts them.
        $installedIn = $request->filled('installed') ? Period::fromKey((string) $request->query('installed')) : null;
        if ($installedIn) {
            $query->where('status', DealStatus::Installed)
                ->whereBetween('installed_at', [$installedIn->start->toDateString(), $installedIn->end->toDateString()]);
        }
        if ($user->isManager()) {
            $query->when($request->integer('seller'), fn ($q, $id) => $q->where('sold_by', $id))
                ->when($user->runsInstalls() ? $request->integer('engineer') : 0, fn ($q, $id) => $q->forEngineer($id));
        }
        if ($request->query('due') === '1') {
            $query->whereColumn('total', '>', 'paid_total')->where('status', '!=', DealStatus::Cancelled);
        }

        // Counts for the status tabs: every other filter applies, the status itself does not.
        $countQuery = clone $query;

        if ($status = DealStatus::tryFrom((string) $request->query('status'))) {
            $query->where('status', $status);
        } elseif ($request->query('status') === 'open') {
            $query->open();
        }
        // Totals under the list: every sale the filters match, not only this page. Cancelled sales
        // carry no money unless the Cancelled tab itself is open.
        $money = (clone $query)->when($status !== DealStatus::Cancelled, fn ($q) => $q->where('status', '!=', DealStatus::Cancelled));
        $totals = [
            'sales' => (clone $query)->count(),
            'cancelled' => $status === DealStatus::Cancelled ? 0 : (clone $query)->where('status', DealStatus::Cancelled)->count(),
            ...(array) $money->selectRaw('COALESCE(SUM(total), 0) as value, COALESCE(SUM(paid_total), 0) as paid')
                ->selectRaw('COALESCE(SUM(CASE WHEN total > paid_total THEN total - paid_total ELSE 0 END), 0) as due')
                ->toBase()->first(),
        ];

        $query->with(['customer:id,owner_name,business_name,phone,address,district', 'seller:id,name', 'engineer:id,name', 'latestFollowUp.user:id,name', 'assignment.engineer:id,name'])
            ->orderByDesc('sale_date')->orderByDesc('id');

        if ($request->query('export') === 'csv') {
            return $this->export($query, $period);
        }

        return view('deals.index', [
            'deals' => $query->paginate(25)->withQueryString(),
            'totals' => $totals,
            'period' => $period,
            'installedIn' => $installedIn,
            'statusCounts' => $countQuery->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            // Filters list everyone with sales, including those who left, so their dues can still be followed up.
            'sellers' => $user->isManager() ? User::query()->where(fn ($q) => $q->whereIn('id', User::query()->sellers()->select('id'))->orWhereHas('soldDeals'))
                ->orderBy('name')->get(['id', 'name', 'left_on', 'removed_at'])
                ->mapWithKeys(fn (User $u) => [$u->id => $u->name.($u->left_on || $u->removed_at ? ' (left)' : '')])->all() : [],
            'engineers' => $user->runsInstalls() ? User::pickList('engineers') : [],
            'assignOptions' => $user->runsInstalls() ? User::engineerOptions() : [],
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Deal::class);
        // A manager picks the seller every time; anyone else is the seller.
        $deal = new Deal(['sale_date' => today(), 'sold_by' => $request->user()->isManager() ? null : $request->user()->id]);

        return view('deals.form', $this->formData($deal));
    }

    public function store(DealRequest $request, SaveDeal $save)
    {
        $deal = $save->handle($request->validated(), $request->user());

        return $this->done('Sale '.$deal->reference.' saved.', route('deals.show', $deal));
    }

    /** Reads a pasted installation requirement and returns values for the sale form. */
    public function parse(Request $request, RequirementParser $parser)
    {
        Gate::authorize('create', Deal::class);
        $data = $request->validate(['text' => ['required', 'string', 'max:10000']]);

        return response()->json($parser->parse($data['text'], $request->user()));
    }

    public function show(Deal $deal)
    {
        Gate::authorize('view', $deal);
        $deal->load(['customer', 'seller:id,name', 'engineer:id,name,phone', 'items', 'payments.receiver:id,name', 'followUps.user:id,name',
            'assignment.engineer:id,name,phone', 'assignment.assigner:id,name', 'assignments.engineer:id,name', 'assignments.assigner:id,name']);

        $user = request()->user();

        return view('deals.show', [
            'deal' => $deal,
            'claims' => $user->runsInstalls() || $deal->engineer_id === $user->id
                ? $deal->claims()->unless($user->runsInstalls(), fn ($q) => $q->where('user_id', $user->id))
                    ->with(['items', 'engineer:id,name,bkash_number', 'reviewer:id,name'])->latest('spent_on')->get()
                : null,
            'engineers' => $this->withCurrent(User::engineerOptions(), $deal->engineer_id),
            // The Cost tab: a manager picks the engineer only when nobody is on the install yet.
            'claimEngineers' => $user->runsInstalls() && ! $deal->engineer_id ? User::pickList('engineers') : [],
            'purchases' => $user->can('suppliers') ? $deal->purchases()->with('supplier:id,name')->orderBy('purchased_on')->get() : null,
            // Only the engineer on the install and the office get a link; everyone else sees a review once it is given.
            'review' => $deal->acceptsReview() && ! $user->isViewOnly() && ($user->runsInstalls() || $deal->engineer_id === $user->id)
                ? InstallReview::forDeal($deal)->load('engineer:id,name')
                : $deal->review()->whereNotNull('submitted_at')->with('engineer:id,name')->first(),
        ]);
    }

    public function edit(Deal $deal)
    {
        Gate::authorize('update', $deal);
        $deal->load(['customer', 'items', 'assignment', 'payments']);

        return view('deals.form', $this->formData($deal));
    }

    public function update(DealRequest $request, Deal $deal, SaveDeal $save)
    {
        $save->handle($request->validated(), $request->user(), $deal);

        return $this->done('Sale updated.', route('deals.show', $deal));
    }

    public function destroy(Request $request, Deal $deal, AssignEngineer $engineers)
    {
        Gate::authorize('delete', $deal);
        DB::transaction(function () use ($request, $deal, $engineers) {
            $engineers->withdrawOffer($deal, $request->user(), 'The sale was deleted.');
            $deal->delete();
        });

        return $this->done('Sale '.$deal->reference.' deleted.', route('deals.index'));
    }

    /** A printable invoice with the payments received. Money pages are not for engineers. */
    public function invoice(Request $request, Deal $deal)
    {
        Gate::authorize('view', $deal);
        abort_if($request->user()->isEngineer(), 403);
        $deal->load(['customer', 'items']);

        return view('deals.print', ['deal' => $deal, 'payments' => $deal->payments()->orderBy('paid_on')->get()]);
    }

    private function formData(Deal $deal): array
    {
        return [
            'deal' => $deal,
            'products' => Product::active()->get(['id', 'name', 'price']),
            'sellers' => $this->withCurrent(User::pickList('sellers'), $deal->sold_by),
            'engineers' => $this->withCurrent(User::engineerOptions(), $deal->engineer_id),
        ];
    }

    /** A removed or switched off person still on the sale stays selectable, so saving does not change them silently. */
    private function withCurrent(array $options, ?int $userId): array
    {
        if ($userId && ! isset($options[$userId])) {
            $options[$userId] = User::whereKey($userId)->value('name') ?? 'Removed user';
        }

        return $options;
    }

    private function export($query, ?Period $period): StreamedResponse
    {
        $name = 'sales-'.($period?->key() ?? now()->format('Y-m-d')).'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Reference', 'Date of sale', 'Install date', 'Installed on', 'Client', 'Business', 'Phone', 'Devices', 'Location', 'Sold by', 'Software price', 'Hardware', 'Total', 'Paid', 'Due', 'Maintenance', 'Engineer', 'Status', 'Note']);
            $query->with('items:id,deal_id,name,quantity')->chunk(500, function ($deals) use ($out) {
                foreach ($deals as $d) {
                    $row = [
                        $d->reference, $d->sale_date?->format('d-m-Y'), $d->install_date?->format('d-m-Y'), $d->installed_at?->format('d-m-Y'),
                        $d->customer?->owner_name, $d->customer?->business_name, $d->customer?->phone,
                        $d->items->map(fn ($i) => $i->quantity > 1 ? $i->name.' x'.$i->quantity : $i->name)->implode(', '),
                        $d->customer?->address, $d->seller?->name, $d->software_price, $d->hardware_total, $d->total, $d->paid_total, $d->due,
                        $d->maintenanceLabel(), $d->engineer?->name, $d->status->label(), $d->install_note,
                    ];
                    fputcsv($out, array_map(fn ($v) => Sanitizer::csvCell((string) $v), $row));
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
