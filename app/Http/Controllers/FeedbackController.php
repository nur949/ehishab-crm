<?php

namespace App\Http\Controllers;

use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\InstallReview;
use App\Models\User;
use App\Support\Period;
use Illuminate\Http\Request;

/** Client feedback on installs: who still has to give it, and what was said. Engineers see their own. */
class FeedbackController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user->runsInstalls() || $user->isEngineer(), 403);

        $tab = $request->query('tab') === 'given' ? 'given' : 'waiting';
        $engineerId = $user->runsInstalls() ? $request->integer('engineer') : $user->id;
        $period = Period::optional($request);

        $given = fn () => InstallReview::query()->submitted()->whereHas('deal')
            ->when($engineerId, fn ($q) => $q->where('engineer_id', $engineerId))
            ->when($period, fn ($q) => $q->whereBetween('submitted_at', [$period->start->copy()->startOfDay(), $period->end->copy()->endOfDay()]));

        $questions = array_keys(InstallReview::QUESTIONS);
        $summary = $given()->selectRaw('COUNT(*) as n, AVG(stars) as stars')
            ->selectRaw(implode(', ', array_map(fn ($key) => "AVG({$key}) as {$key}", $questions)))
            ->toBase()->first();

        return view('feedback.index', [
            'tab' => $tab,
            'period' => $period,
            'summary' => $summary,
            'waitingCount' => $this->waiting($engineerId)->count(),
            'waiting' => $tab === 'waiting' ? $this->waiting($engineerId)
                ->with(['customer:id,owner_name,business_name,phone,address,district', 'engineer:id,name'])
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [DealStatus::InProgress->value])
                ->orderByDesc('installed_at')->orderByDesc('id')->paginate(30)->withQueryString() : null,
            'reviews' => $tab === 'given' ? $given()
                ->with(['deal:id,reference,customer_id', 'deal.customer:id,owner_name,business_name', 'engineer:id,name'])
                ->latest('submitted_at')->paginate(30)->withQueryString() : null,
            'engineers' => $user->runsInstalls() ? User::pickList('engineers') : [],
        ]);
    }

    /** The QR and link for one install, to show or send to the client. */
    public function show(Request $request, Deal $deal)
    {
        $user = $request->user();
        abort_unless($user->runsInstalls() || ($user->isEngineer() && $deal->engineer_id === $user->id), 403);
        abort_unless($deal->acceptsReview(), 404);

        $deal->load('customer:id,owner_name,business_name,phone,address,district');

        return view('feedback.show', ['deal' => $deal, 'review' => InstallReview::forDeal($deal)->load('engineer:id,name')]);
    }

    /** Installs under way, or done lately, with an engineer on them and no feedback yet. */
    private function waiting(int $engineerId)
    {
        return Deal::query()->whereNotNull('engineer_id')
            ->when($engineerId, fn ($q) => $q->where('engineer_id', $engineerId))
            ->whereDoesntHave('review', fn ($q) => $q->submitted())
            ->where(fn ($q) => $q->where('status', DealStatus::InProgress)
                ->orWhere(fn ($q) => $q->where('status', DealStatus::Installed)->where('installed_at', '>=', today()->subDays(max(1, (int) setting('feedback_ask_days', 60))))));
    }
}
