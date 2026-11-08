<?php

use App\Models\Setting;
use App\Support\Icon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

if (! function_exists('setting')) {
    /** Read a site setting (cached). */
    function setting(string $key, $default = null)
    {
        static $all = null;
        if ($all === null || app()->runningUnitTests()) {
            try {
                $all = Cache::rememberForever('site_settings', fn () => Schema::hasTable('settings')
                    ? Setting::pluck('value', 'key')->toArray() : []);
            } catch (Throwable $e) {
                $all = [];
            }
        }
        $value = $all[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }
}

if (! function_exists('media')) {
    /** Public URL for an uploaded file path, or null when empty. */
    function media(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return preg_match('#^https?://#', $path) ? $path : asset($path);
    }
}

if (! function_exists('logo_url')) {
    /** Logo for light backgrounds: the uploaded one, else the eHishab logo that ships with the app. */
    function logo_url(): ?string
    {
        return media(setting('logo')) ?: asset('assets/brand/ehishab-logo.png');
    }
}

if (! function_exists('logo_dark_url')) {
    /** Logo for dark backgrounds and dark mode. */
    function logo_dark_url(): ?string
    {
        return media(setting('logo_light')) ?: (setting('logo') ? logo_url() : asset('assets/brand/ehishab-logo-dark.png'));
    }
}

if (! function_exists('favicon_url')) {
    /** Browser icon: the square mark when uploaded, otherwise the logo. */
    function favicon_url(): ?string
    {
        return media(setting('favicon')) ?: asset('assets/brand/favicon-64.png');
    }
}

if (! function_exists('icon')) {
    /** Inline SVG icon markup. */
    function icon(?string $name, string $class = 'icon'): string
    {
        return Icon::svg($name ?: 'circle', $class);
    }
}

if (! function_exists('money')) {
    /** Format an amount in taka, for example "Tk 1,250". */
    function money($amount): string
    {
        $amount = (float) $amount;
        $decimals = floor($amount) == $amount ? 0 : 2;

        return 'Tk '.number_format($amount, $decimals);
    }
}

if (! function_exists('dhaka_time')) {
    function dhaka_time($date, string $format = 'd M Y, h:i A'): string
    {
        return $date ? $date->copy()->timezone('Asia/Dhaka')->format($format) : '';
    }
}

if (! function_exists('initials')) {
    function initials(?string $name): string
    {
        // Skip filler words so "University of Windsor" becomes UW, not UO.
        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $name)), fn ($w) => ! in_array(strtolower($w), ['of', 'the', 'and', 'for', 'at', '&'], true)));

        return strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }
}

if (! function_exists('clean_dashes')) {
    /** Replace em dashes in user-facing copy (team design rule). */
    function clean_dashes(?string $text): string
    {
        return str_replace([' — ', '—', ' – ', '–'], [', ', ', ', ' - ', '-'], (string) $text);
    }
}

if (! function_exists('chip')) {
    /** Status chip: a coloured dot plus the label, so colour never carries meaning alone. */
    function chip(?BackedEnum $value): string
    {
        if (! $value) {
            return '';
        }
        $tone = method_exists($value, 'tone') ? $value->tone() : 'muted';

        return '<span class="chip chip-'.e($tone).'">'.e($value->label()).'</span>';
    }
}

if (! function_exists('day')) {
    /** Short date such as 21 Oct 2026, or a dash when empty. */
    function day($date, string $empty = '-'): string
    {
        return $date ? $date->format('d M Y') : $empty;
    }
}

if (! function_exists('whatsapp_url')) {
    /** wa.me link for a Bangladeshi number (adds the 88 country code), optionally with a prepared message. */
    function whatsapp_url(?string $phone, ?string $text = null): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        $digits = str_starts_with($digits, '0') ? '88'.$digits : $digits;

        return 'https://wa.me/'.$digits.($text ? '?text='.rawurlencode($text) : '');
    }
}
