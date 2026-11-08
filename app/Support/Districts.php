<?php

namespace App\Support;

use App\Models\Customer;
use Normalizer;

/**
 * The 64 districts (config/crm.php), read from what people type: English,
 * Bangla, old spellings ("Comilla", "Narayangonj") and a few well known places.
 */
class Districts
{
    /** @var array<string, string>|null needle => district */
    private static ?array $needles = null;

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(config('crm.districts'));
    }

    /** @return array<string, list<string>> division => districts */
    public static function byDivision(): array
    {
        return config('crm.divisions');
    }

    /**
     * The district an address names. Bangladeshi addresses end with the
     * district ("Sherpur, Bogura"), so the last one named wins, unless it is
     * only the division after a district of that division ("Tangail, Dhaka").
     */
    public static function guess(?string $text): ?string
    {
        if (blank($text)) {
            return null;
        }
        $plain = ' '.self::plain($text).' ';
        $found = [];
        foreach (self::needles() as $needle => $district) {
            $pos = mb_strrpos($plain, $needle);
            if ($pos !== false) {
                $found[] = [$pos, $district, $pos + mb_strlen(rtrim($needle))];
            }
        }
        if (! $found) {
            return null;
        }
        usort($found, fn ($a, $b) => $a[0] <=> $b[0]);
        [$at, $last] = end($found);
        [, $previous, $end] = count($found) > 1 ? $found[count($found) - 2] : [null, null, null];
        // Only "Tangail (Sadar), Dhaka": a road or market named after a district ("Natore Road, Rajshahi") is not.
        $between = $previous ? mb_substr($plain, $end, max(0, $at - $end)) : '';
        $adjacent = preg_match('/^(\s|sadar|sador|zila|zilla|district|সদর|জেলা)*$/u', $between);

        return $previous && $previous !== $last && $adjacent && in_array($previous, config('crm.divisions')[$last] ?? [], true) ? $previous : $last;
    }

    /** A district name typed by hand ("cumilla", "Coxs Bazar"), as it is on the list. */
    public static function canonical(?string $name): ?string
    {
        return blank($name) ? null : (self::needles()[' '.self::plain($name).' '] ?? self::guess($name));
    }

    /** The client's district: the one on file, else the one in the address. */
    public static function of(?Customer $customer): ?string
    {
        return $customer ? (self::canonical($customer->district) ?? self::guess($customer->address)) : null;
    }

    /** @return list<string> Districts the full-time team covers (Settings > Installs). */
    public static function home(): array
    {
        $typed = setting('home_districts');
        $names = $typed
            ? array_map(fn ($name) => self::canonical(trim($name)), explode(',', $typed))
            : config('crm.home_districts');

        return array_values(array_unique(array_filter($names)));
    }

    /** Lower case, "gonj" read as "ganj", punctuation gone, Bangla in one Unicode form. */
    private static function plain(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        }
        $text = str_replace(["'", "\u{2019}"], '', mb_strtolower($text));
        $text = preg_replace('/gonj\b/u', 'ganj', $text);

        return trim(preg_replace('/[^\p{L}\p{M}]+/u', ' ', $text));
    }

    /**
     * English names and aliases match whole words (" feni "), so "Feni" is
     * not found inside another word. Bangla ones must start a word but may
     * carry a case ending ("ঢাকার").
     *
     * @return array<string, string>
     */
    private static function needles(): array
    {
        if (self::$needles !== null) {
            return self::$needles;
        }
        $needle = fn (string $name) => preg_match('/\p{Bengali}/u', $name) ? ' '.self::plain($name) : ' '.self::plain($name).' ';
        $needles = [];
        foreach (config('crm.districts') as $english => $bangla) {
            $needles[$needle($english)] = $english;
            $needles[$needle($bangla)] = $english;
        }
        foreach (config('crm.district_aliases') as $alias => $english) {
            $needles[$needle($alias)] = $english;
        }

        return self::$needles = $needles;
    }
}
