<?php

namespace App\Support;

use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Wakes a person's browsers. A push here has no body: the service worker
 * (public/sw.js) then fetches what is new over the signed-in session, so the
 * browser vendors' push services never see client names or amounts. That also
 * means only the request signature (VAPID, RFC 8292) is needed, not payload
 * encryption, and no extra package.
 */
class WebPush
{
    private const KEY_SETTING = 'push_vapid';

    /** A notice that waits longer than this has stopped being news. */
    private const TTL_SECONDS = 86400;

    /** Browsers only ever hand out these push services; anything else is not contacted. */
    private const PUSH_HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com'];

    private const PUSH_HOST_SUFFIXES = ['.push.apple.com', '.notify.windows.com'];

    public static function allowsEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }
        $host = strtolower($parts['host']);

        return in_array($host, self::PUSH_HOSTS, true)
            || collect(self::PUSH_HOST_SUFFIXES)->contains(fn ($suffix) => str_ends_with($host, $suffix));
    }

    /** Base64url public key the browser subscribes with. */
    public static function publicKey(): string
    {
        $details = openssl_pkey_get_details(self::privateKey());

        return self::base64Url("\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT));
    }

    public static function toUser(User $user): void
    {
        foreach (PushSubscription::where('user_id', $user->id)->get() as $subscription) {
            self::wake($subscription);
        }
    }

    private static function wake(PushSubscription $subscription): void
    {
        try {
            $response = Http::timeout(5)->withHeaders([
                'TTL' => (string) self::TTL_SECONDS,
                'Urgency' => 'high',
                'Authorization' => self::authorization($subscription->endpoint),
            ])->withBody('', 'application/octet-stream')->post($subscription->endpoint);
        } catch (ConnectionException) {
            Log::notice('Push service could not be reached');

            return;
        }

        // The browser unsubscribed or the person cleared its data: this address is dead for good.
        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();
        } elseif ($response->failed()) {
            Log::notice('Push refused', ['status' => $response->status()]);
        }
    }

    private static function authorization(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $header = self::base64Url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64Url(json_encode([
            'aud' => $parts['scheme'].'://'.$parts['host'],
            'exp' => now()->addHours(12)->timestamp,
            'sub' => config('app.url'),
        ]));
        $signature = '';
        openssl_sign("{$header}.{$claims}", $signature, self::privateKey(), OPENSSL_ALGO_SHA256);

        return "vapid t={$header}.{$claims}.".self::base64Url(self::rawSignature($signature)).', k='.self::publicKey();
    }

    /** openssl gives a DER sequence; a JWT wants the two numbers side by side. */
    private static function rawSignature(string $der): string
    {
        $offset = 3;
        $rLength = ord($der[$offset]);
        $r = substr($der, $offset + 1, $rLength);
        $offset += $rLength + 2;
        $s = substr($der, $offset + 1, ord($der[$offset]));

        return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT).str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    }

    /** The signing key, made on first use and kept encrypted with the app key. */
    private static function privateKey(): \OpenSSLAsymmetricKey
    {
        $stored = Setting::where('key', self::KEY_SETTING)->value('value');
        if ($stored === null) {
            $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
            if ($key === false || ! openssl_pkey_export($key, $pem)) {
                throw new RuntimeException('Could not make the push key.');
            }
            // Two first requests at once: the first one stored wins, and both read it back.
            Setting::firstOrCreate(['key' => self::KEY_SETTING], ['value' => Crypt::encryptString($pem)]);
            $stored = Setting::where('key', self::KEY_SETTING)->value('value');
        }

        return openssl_pkey_get_private(Crypt::decryptString($stored));
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
