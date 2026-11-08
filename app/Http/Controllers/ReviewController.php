<?php

namespace App\Http\Controllers;

use App\Actions\ChangeDealStatus;
use App\Enums\DealStatus;
use App\Models\Deal;
use App\Models\InstallReview;
use App\Notifications\InstallNotice;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** The client's review page, opened from the link sent after the install. No sign in. */
class ReviewController extends Controller
{
    public function show(string $token)
    {
        $review = InstallReview::where('token', $token)->with(['deal.customer:id,owner_name,business_name', 'deal.engineer:id,name'])->first();
        if (! $review?->deal) {
            return response()->view('reviews.missing', [], 404)->header('X-Robots-Tag', 'noindex, nofollow');
        }

        return response()->view('reviews.show', ['review' => $review, 'deal' => $review->deal])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request, string $token, ChangeDealStatus $change)
    {
        // The client gives this from their own phone; staff signed in to the CRM cannot give it for them.
        if ($request->user()) {
            return back()->withErrors(['review' => 'এই রিভিউ ক্লায়েন্টের নিজের ফোন থেকে দিতে হবে। আপনি CRM-এ সাইন ইন করা আছেন।']);
        }

        // A dead link answers the same whatever was posted to it.
        $open = InstallReview::where('token', $token)->with('deal')->firstOrFail();
        abort_if($open->submitted_at !== null || ! $open->deal?->acceptsReview(), 404);

        $questions = array_keys(InstallReview::QUESTIONS);
        $data = $request->validate(
            array_fill_keys($questions, ['required', 'integer', 'between:1,5']) + ['comment' => ['nullable', 'string', 'max:2000']],
            ['*.required' => 'প্রতিটি প্রশ্নে স্টার দিন।', '*.between' => 'প্রতিটি প্রশ্নে স্টার দিন।', 'comment.max' => 'মতামত ২০০০ অক্ষরের মধ্যে লিখুন।'],
        );

        $review = DB::transaction(function () use ($token, $data, $change) {
            $review = InstallReview::where('token', $token)->lockForUpdate()->firstOrFail();
            $deal = $review->deal;
            abort_if($review->submitted_at !== null || ! $deal?->acceptsReview(), 404);

            $review->forceFill(Arr::only($data, array_keys(InstallReview::QUESTIONS)) + [
                'comment' => filled($data['comment'] ?? null) ? trim($data['comment']) : null,
                // The engineer who did the install when the client answered.
                'engineer_id' => $deal->engineer_id,
                'submitted_at' => now(),
            ])->save();

            // The engineer cannot mark an install done alone: this is what submits it.
            if ($deal->finishesByReview()) {
                $change->handle($deal, DealStatus::Installed, ['note' => "Client review {$review->average()} of 5."], $deal->engineer);
            }

            return $review;
        });

        $deal = $review->deal;
        $stars = $review->average();
        Activity::log('review.submitted', "Client review for {$deal->reference}: {$stars} of 5", $deal, label: $deal->reference);
        $review->engineer?->notify(new InstallNotice('reviewed', $deal,
            "{$deal->customer->display_name} gave your install {$stars} of 5 stars.",
            $review->comment ? Str::limit($review->comment, 160) : null));

        return redirect()->route('reviews.show', $token);
    }

    /** Lets the engineer's open page notice the client has answered. */
    public function status(Deal $deal)
    {
        Gate::authorize('view', $deal);

        return response()->json(['submitted' => $deal->review()->whereNotNull('submitted_at')->exists()]);
    }

    private function find(string $token): InstallReview
    {
        $review = InstallReview::where('token', $token)
            ->with(['deal.customer:id,owner_name,business_name', 'deal.engineer:id,name'])->firstOrFail();
        abort_unless($review->deal, 404);

        return $review;
    }
}
