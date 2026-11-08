<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\User;
use App\Support\Performance;
use App\Support\Period;
use Illuminate\Http\Request;

/** The sales team: who sold how much, and each salesperson's own page. */
class SellerController extends Controller
{
    public function index(Request $request)
    {
        $period = Period::fromQuery($request);

        return view('sellers.index', [
            'period' => $period,
            'team' => Performance::salesTeam($period),
            'noSeller' => Performance::withoutSeller($period),
            // Pending and hold above are this month's sales; older ones must not drop out of sight.
            'olderOpen' => Deal::query()->open()->whereDate('sale_date', '<', $period->start->toDateString())->count(),
        ]);
    }

    public function me(Request $request)
    {
        return redirect()->route('sellers.show', $request->user());
    }

    public function show(Request $request, User $user)
    {
        abort_unless($request->user()->isManager() || $request->user()->is($user), 403);
        // An engineer only has a sales page if they once sold something (their role changed later).
        abort_if($user->isEngineer() && ! $user->soldDeals()->exists(), 404);

        $period = Period::fromQuery($request);
        $own = fn () => Deal::query()->where('sold_by', $user->id);

        return view('sellers.show', [
            'seller' => $user,
            'period' => $period,
            'stats' => Performance::seller($user, $period),
            'trend' => Performance::trend($own, $period),
            'sales' => $own()->soldBetween($period->start, $period->end)
                ->with(['customer:id,owner_name,business_name,phone', 'engineer:id,name', 'latestFollowUp.user:id,name'])
                ->orderByDesc('sale_date')->orderByDesc('id')->limit(50)->get(),
            'waiting' => $own()->open()
                ->with(['customer:id,owner_name,business_name,phone', 'engineer:id,name', 'assignment.engineer:id,name', 'latestFollowUp.user:id,name'])
                ->orderBy('sale_date')->limit(15)->get(),
        ]);
    }
}
