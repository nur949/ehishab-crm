<?php

namespace App\Http\Controllers;

use App\Enums\ClaimStatus;
use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\EngineerHold;
use App\Models\ExpenseClaim;
use App\Models\InstallAssignment;
use App\Models\InstallReview;
use App\Models\User;
use App\Support\Districts;
use App\Support\EngineerPlanner;
use App\Support\Incentive;
use App\Support\Performance;
use App\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Engineer profiles: who they are, where they are sent, and what it costs. */
class EngineerController extends Controller
{
    public function index()
    {
        $month = [today()->startOfMonth()->toDateString(), today()->endOfMonth()->toDateString()];

        $engineers = User::engineers()
            ->withCount([
                'installs as installed_month' => fn ($q) => $q->where('status', DealStatus::Installed)->whereBetween('installed_at', $month),
                'installs as open_jobs' => fn ($q) => $q->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress]),
                'claims as waiting_claims' => fn ($q) => $q->where('status', ClaimStatus::Submitted),
                'assignments as waiting_accept' => fn ($q) => $q->pending()->whereHas('deal', fn ($d) => $d->open()),
                'assignments as declined_90' => fn ($q) => $q->where('status', 'declined')->where('created_at', '>=', now()->subDays(90)),
            ])
            ->withSum(['claims as cost_month' => fn ($q) => $q->accepted()->whereBetween('spent_on', $month)], DB::raw('COALESCE(approved_amount, total)'))
            ->withSum(['claims as unpaid' => fn ($q) => $q->where('status', ClaimStatus::Approved)], 'approved_amount')
            ->orderByDesc('is_active')->orderBy('name')
            ->get();

        // This month's client rating per engineer, for the incentive.
        $reviews = InstallReview::query()->submitted()->whereHas('deal')->whereBetween('submitted_at', [$month[0], $month[1].' 23:59:59'])
            ->whereIn('engineer_id', $engineers->pluck('id'))
            ->selectRaw('engineer_id, COUNT(*) as n, AVG(stars) as stars')
            ->groupBy('engineer_id')->get()->keyBy('engineer_id');
        $engineers->each(function (User $e) use ($reviews) {
            $row = $reviews[$e->id] ?? null;
            $e->incentive = Incentive::check($row ? (float) $row->stars : null, (int) ($row->n ?? 0));
        });

        return view('engineers.index', compact('engineers'));
    }

    /**
     * Engineer picker data: who fits an install and who is free that day. The
     * form's own district, address and device count win over the saved sale,
     * so a new sale or an edited one gets the right answer before saving.
     */
    public function suggest(Request $request, EngineerPlanner $planner)
    {
        $data = $request->validate([
            'date' => ['nullable', 'date'],
            'deal' => ['nullable', 'integer', 'exists:deals,id'],
            'district' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
            'devices' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'plan' => ['nullable', 'boolean'],
        ]);
        $planning = $request->boolean('plan', true);
        $deal = isset($data['deal'])
            ? Deal::with(['customer:id,address,district', 'items:id,deal_id,name,quantity'])->find($data['deal'])
            : null;

        $district = Districts::canonical($data['district'] ?? null)
            ?? Districts::guess($data['address'] ?? null)
            ?? Districts::of($deal?->customer);
        $devices = $data['devices'] ?? EngineerPlanner::devices($deal?->items ?? []);

        return response()->json($planner->suggest(
            isset($data['date']) ? Carbon::parse($data['date']) : null,
            $district,
            $devices,
            $deal?->id,
            $planning,
        ));
    }

    public function me(Request $request)
    {
        return redirect()->route('engineers.show', $request->user());
    }

    public function show(Request $request, User $user)
    {
        abort_unless($request->user()->runsInstalls() || $request->user()->is($user), 403);

        $monthStart = today()->startOfMonth()->toDateString();
        $claims = ExpenseClaim::where('user_id', $user->id);

        $stats = [
            'installed_month' => Deal::where('engineer_id', $user->id)->where('status', DealStatus::Installed)->whereDate('installed_at', '>=', $monthStart)->count(),
            'installed_total' => Deal::where('engineer_id', $user->id)->where('status', DealStatus::Installed)->count(),
            'open_jobs' => Deal::where('engineer_id', $user->id)->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress])->count(),
            'waiting' => (float) (clone $claims)->where('status', ClaimStatus::Submitted)->sum('total'),
            'unpaid' => (float) (clone $claims)->where('status', ClaimStatus::Approved)->sum('approved_amount'),
            'cost_month' => (float) (clone $claims)->accepted()->whereDate('spent_on', '>=', $monthStart)->sum(DB::raw('COALESCE(approved_amount, total)')),
            'paid_total' => (float) (clone $claims)->where('status', ClaimStatus::Paid)->sum('approved_amount'),
        ];

        $customer = 'customer:id,owner_name,business_name,phone,alt_phone,address,district';
        $waitingOnMe = fn ($q) => $q->pending()->where('engineer_id', $user->id);

        $waiting = Deal::query()->open()->whereHas('assignment', $waitingOnMe)
            ->with([$customer, 'items:id,deal_id,name', 'assignment.assigner:id,name', 'assignment.engineer:id,name', 'latestFollowUp.user:id,name'])
            ->orderByRaw('install_date IS NULL')->orderBy('install_date')->get();

        // Answers in the last 90 days to installs someone else gave them.
        $answers = InstallAssignment::where('engineer_id', $user->id)->whereColumn('assigned_by', '!=', 'engineer_id')
            ->where('created_at', '>=', now()->subDays(90))->whereIn('status', ['accepted', 'declined'])
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $stats['waiting_accept'] = $waiting->count();
        $stats['accepted_90'] = (int) ($answers['accepted'] ?? 0);
        $stats['declined_90'] = (int) ($answers['declined'] ?? 0);

        $period = Period::fromQuery($request);
        $performance = Performance::engineer($user, $period);

        return view('engineers.show', [
            'engineer' => $user,
            'stats' => $stats,
            'period' => $period,
            'performance' => $performance,
            'trend' => Performance::engineerTrend($user, $period),
            'ratings' => Performance::ratings($user),
            'incentive' => Incentive::check($performance['rating_exact'], $performance['reviews']),
            'waiting' => $waiting,
            'jobs' => Deal::where('engineer_id', $user->id)->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress, DealStatus::Pending, DealStatus::OnHold])
                ->whereDoesntHave('assignment', $waitingOnMe)
                ->with([$customer, 'items:id,deal_id,name', 'latestFollowUp.user:id,name'])->orderByRaw('install_date IS NULL')->orderBy('install_date')->limit(30)->get(),
            'recent' => Deal::where('engineer_id', $user->id)->where('status', DealStatus::Installed)
                ->with($customer)->withSum(['claims as cost' => fn ($q) => $q->accepted()], DB::raw('COALESCE(approved_amount, total)'))
                ->orderByDesc('installed_at')->limit(10)->get(),
            'claims' => ExpenseClaim::where('user_id', $user->id)
                ->with(['items', 'engineer:id,name,bkash_number', 'deal:id,reference,customer_id', 'deal.customer:id,owner_name,business_name', 'reviewer:id,name'])
                ->latest('spent_on')->latest('id')->paginate(15)->withQueryString(),
            'dealOptions' => $this->dealOptions($user),
            'holds' => EngineerHold::where('engineer_id', $user->id)->open()->with('creator:id,name')->orderBy('day')->get(),
        ]);
    }

    /** Installs an engineer can claim costs against: open ones and those finished in the last 60 days. */
    public static function dealOptions(User $user): array
    {
        return Deal::where('engineer_id', $user->id)
            ->where(fn ($q) => $q->whereIn('status', [DealStatus::Scheduled, DealStatus::InProgress])
                ->orWhere(fn ($q) => $q->where('status', DealStatus::Installed)->whereDate('installed_at', '>=', today()->subDays(60))))
            ->with('customer:id,owner_name,business_name')
            ->orderByDesc('install_date')->limit(60)->get()
            ->mapWithKeys(fn (Deal $d) => [$d->id => $d->reference.' · '.$d->customer->display_name.($d->install_date ? ' · '.$d->install_date->format('d M') : '')])
            ->all();
    }
}
