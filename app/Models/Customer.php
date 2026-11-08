<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use RecordsActivity, SoftDeletes;

    protected $fillable = [
        'owner_name', 'business_name', 'phone', 'alt_phone', 'email', 'nid_number', 'nid_received',
        'emergency_contact', 'address', 'district', 'business_type', 'website', 'notes', 'logo_received', 'card_received',
    ];

    protected $hidden = ['nid_number'];

    protected function casts(): array
    {
        return [
            'nid_number' => 'encrypted',
            'nid_received' => 'boolean',
            'logo_received' => 'boolean',
            'card_received' => 'boolean',
        ];
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->business_name ?: ($this->owner_name ?: 'Unnamed client'));
    }

    /** Every number on file, primary first. */
    protected function phones(): Attribute
    {
        return Attribute::get(function () {
            $extra = preg_split('/[,\/;]+/', (string) $this->alt_phone) ?: [];

            return collect([$this->phone, ...$extra])->map(fn ($p) => trim((string) $p))->filter()->unique()->values()->all();
        });
    }

    /** Papers the installation team asks for before going on site. */
    public function requirements(): array
    {
        return [
            'NID' => $this->nid_received || filled($this->nid_number),
            'Email' => filled($this->email),
            'Emergency contact' => filled($this->emergency_contact),
            'Business logo' => $this->logo_received || filled($this->logo_path),
            'Visiting card' => $this->card_received || filled($this->card_path),
        ];
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim(strtr((string) $term, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
        if ($term === '') {
            return;
        }
        $digits = preg_replace('/\D/', '', $term);
        $query->where(function (Builder $w) use ($term, $digits) {
            $w->where('business_name', 'like', "%{$term}%")
                ->orWhere('owner_name', 'like', "%{$term}%")
                ->orWhere('address', 'like', "%{$term}%");
            if (strlen($digits) >= 4) {
                $w->orWhere('phone', 'like', "%{$digits}%")->orWhere('alt_phone', 'like', "%{$digits}%");
            }
        });
    }

    /**
     * Bangladeshi mobile number in 01XXXXXXXXX form. Accepts +880, Bangla digits,
     * spaces and dashes, and the 1.712205452E9 style numbers spreadsheets produce.
     */
    public static function normalizePhone(?string $raw): ?string
    {
        $raw = strtr(trim((string) $raw), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        if (preg_match('/^\d+(\.\d+)?E\+?\d+$/i', $raw)) {
            $raw = number_format((float) $raw, 0, '', '');
        }
        $digits = preg_replace('/\D/', '', $raw);
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 3);
        }
        if (strlen($digits) === 10 && $digits[0] === '1') {
            $digits = '0'.$digits;
        }

        return strlen($digits) >= 6 ? substr($digits, 0, 20) : null;
    }

    protected function activityName(): string
    {
        return 'client';
    }

    protected function activityLabel(): string
    {
        return $this->business_name ?: ($this->owner_name ?: '#'.$this->id);
    }
}
