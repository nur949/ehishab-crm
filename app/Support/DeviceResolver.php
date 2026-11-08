<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Matches a device line from a requirement message ("Barcod scaner",
 * "রিসিট প্রিন্টার", "Computer full setup") to the Devices list on our own
 * server: Bangla words, common typos, keywords, then the list itself.
 */
class DeviceResolver
{
    /** Keywords => device name in the Devices list. Paper rolls before printers. */
    private const KEYWORDS = [
        '/rol(e|l)|paper|thermal/' => 'POS Roll',
        '/sticker|label/' => 'Barcode Sticker',
        '/stand/' => 'Barcode Stand',
        '/scan/' => 'Barcode Scanner',
        '/barcode ?print/' => 'Barcode Printer',
        '/receipt ?print|pos ?print|invoice ?print/' => 'Receipt Printer',
        '/a4/' => 'A4 Printer',
        '/drawer|cash ?box/' => 'Cash Drawer',
        '/desktop|computer|\bpc\b|cpu/' => 'Desktop',
        '/laptop|notebook/' => 'Laptop',
    ];

    /** Bangla spellings the sales team uses, read as the English word. */
    private const BANGLA = [
        'বারকোড' => 'barcode', 'স্ক্যানার' => 'scanner', 'স্কেনার' => 'scanner', 'প্রিন্টার' => 'printer',
        'রিসিট' => 'receipt', 'স্ট্যান্ড' => 'stand', 'স্টিকার' => 'sticker', 'রোল' => 'roll', 'পেপার' => 'paper',
        'ক্যাশ' => 'cash', 'ড্রয়ার' => 'drawer', 'কম্পিউটার' => 'computer', 'ডেস্কটপ' => 'desktop',
        'ল্যাপটপ' => 'laptop', 'মনিটর' => 'monitor',
    ];

    /** Words a one or two letter typo is corrected to before the keywords run. */
    private const WORDS = ['barcode', 'scanner', 'printer', 'receipt', 'sticker', 'stand', 'drawer', 'desktop', 'laptop', 'computer', 'thermal', 'paper', 'label', 'monitor', 'roll'];

    private ?Collection $products = null;

    /** The device a line means, or null when nothing on file fits. */
    public function match(string $label): ?Product
    {
        $plain = $this->plain($label);
        if ($plain === '') {
            return null;
        }

        if ($product = $this->product($plain)) {
            return $product;
        }

        foreach (self::KEYWORDS as $pattern => $device) {
            if (preg_match($pattern, $plain)) {
                return $this->product($device);
            }
        }

        // A device added later (for example "UPS") still matches "UPS 650VA" or "Ups".
        $words = explode(' ', $plain);
        foreach ($this->products() as $name => $product) {
            $nameWords = explode(' ', $name);
            if (array_diff($nameWords, $words) === [] || (similar_text($plain, $name, $percent) && $percent >= 85)) {
                return $product;
            }
        }

        return null;
    }

    public function product(string $name): ?Product
    {
        return $this->products()->get(Str::lower(trim($name)));
    }

    /** A tidy name for a device that is not on file yet. */
    public function newName(string $label): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s\-\/&.]/u', ' ', $label)), ' -.');
        if (mb_strlen($name) <= 4 && preg_match('/^[a-z]+$/i', $name)) {
            return Str::upper($name);
        }

        // "UPS 650VA" keeps its capitals; "ojon mapar machine" becomes "Ojon Mapar Machine".
        return Str::limit(preg_match('/\b[A-Z]{2,}/', $name) ? $name : Str::title($name), 80, '');
    }

    /** Lower case, Bangla device words in English, common typos fixed. */
    public function plain(string $label): string
    {
        if (class_exists(\Normalizer::class)) {
            $label = \Normalizer::normalize($label, \Normalizer::FORM_C) ?: $label;
        }
        $text = Str::lower(strtr($label, $this->bangla()));
        $text = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N} ]/u', ' ', $text)));

        $words = array_map(function (string $word) {
            if (mb_strlen($word) < 4 || in_array($word, self::WORDS, true)) {
                return $word;
            }
            foreach (self::WORDS as $known) {
                if (levenshtein($word, $known) <= (strlen($known) >= 6 ? 2 : 1)) {
                    return $known;
                }
            }

            return $word;
        }, explode(' ', $text));

        return implode(' ', $words);
    }

    private function products(): Collection
    {
        return $this->products ??= Product::where('is_active', true)->get(['id', 'name', 'price'])
            ->keyBy(fn (Product $p) => Str::lower($p->name));
    }

    private function bangla(): array
    {
        if (! class_exists(\Normalizer::class)) {
            return self::BANGLA;
        }

        return collect(self::BANGLA)->mapWithKeys(fn ($en, $bn) => [\Normalizer::normalize($bn, \Normalizer::FORM_C) => $en])->all();
    }
}
