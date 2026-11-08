<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/** A client's star review of an install, given from a link without signing in. */
class InstallReview extends Model
{
    /** The questions, as stored and as the client reads them: column => [office label, what the client reads]. */
    public const QUESTIONS = [
        'understanding' => ['Understood the software', 'সফটওয়্যারের কাজগুলো কতটা বুঝতে পেরেছেন?'],
        'training' => ['Training', 'ইঞ্জিনিয়ার কেমন ট্রেনিং দিয়েছেন?'],
        'setup' => ['Software and device setup', 'সফটওয়্যার ও ডিভাইস সেটআপ কেমন হয়েছে?'],
        'punctuality' => ['Came on time', 'ইঞ্জিনিয়ার কতটা সময়মতো এসেছেন?'],
        'behaviour' => ['Behaviour', 'ইঞ্জিনিয়ারের ব্যবহার কেমন ছিল?'],
        'support' => ['Solved problems', 'আপনার প্রশ্ন ও সমস্যার সমাধান কেমন পেয়েছেন?'],
        'overall' => ['Overall', 'ইন্সটলেশন সার্ভিস সব মিলিয়ে কেমন ছিল?'],
    ];

    protected $fillable = [];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'understanding' => 'integer',
            'training' => 'integer',
            'setup' => 'integer',
            'punctuality' => 'integer',
            'behaviour' => 'integer',
            'support' => 'integer',
            'overall' => 'integer',
            'stars' => 'decimal:2',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The average lives on the row so reports can add ratings up in SQL.
        static::saving(function (InstallReview $review) {
            $answers = array_filter(array_map(fn ($key) => $review->{$key}, array_keys(self::QUESTIONS)));
            $review->stars = $review->submitted_at && $answers ? round(array_sum($answers) / count($answers), 2) : null;
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }

    public function scopeSubmitted(Builder $query): void
    {
        $query->whereNotNull('submitted_at');
    }

    /** The sale's review row, made the first time its link is needed. */
    public static function forDeal(Deal $deal): self
    {
        $existing = static::where('deal_id', $deal->id)->first();
        if ($existing) {
            return $existing;
        }

        try {
            return tap((new static)->forceFill(['deal_id' => $deal->id, 'token' => Str::random(40)]))->save();
        } catch (UniqueConstraintViolationException) {
            // Two people opened the sale at the same moment; the first one's link wins.
            return static::where('deal_id', $deal->id)->firstOrFail();
        }
    }

    public function url(): string
    {
        return route('reviews.show', $this->token);
    }

    /** The message that goes to the client with the link. */
    public function shareText(): string
    {
        return "আসসালামু আলাইকুম। আপনার eHishab সফটওয়্যারের ইন্সটলেশন নিয়ে আপনার মতামত জানাতে এই লিংকে রিভিউ দিন: {$this->url()}\nধন্যবাদ।";
    }

    /** All the answers together, one decimal. */
    public function average(): ?float
    {
        return $this->stars === null ? null : round((float) $this->stars, 1);
    }
}
