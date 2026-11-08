<?php

namespace App\Support;

/**
 * The engineer incentive: a month whose client reviews average the set
 * rating (4.5 of 5 by default) or more, from enough reviews, earns it.
 * The rule lives in Settings, Installs.
 */
class Incentive
{
    public const MAX_STARS = 5;

    /** @return array{earned: bool, rating: ?float, reviews: int, threshold: float, min_reviews: int, amount: ?float} */
    public static function check(?float $rating, int $reviews): array
    {
        $threshold = min(self::MAX_STARS, max(1, (float) setting('incentive_rating', 4.5)));
        $minReviews = max(1, (int) setting('incentive_min_reviews', 1));
        $amount = (float) setting('incentive_amount', 0);

        return [
            'earned' => $rating !== null && $reviews >= $minReviews && $rating >= $threshold,
            'rating' => $rating === null ? null : round($rating, 1),
            'reviews' => $reviews,
            'threshold' => $threshold,
            'min_reviews' => $minReviews,
            'amount' => $amount > 0 ? $amount : null,
        ];
    }
}
