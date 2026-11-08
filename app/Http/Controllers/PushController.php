<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Notifications\InstallNotice;
use App\Support\WebPush;
use Illuminate\Http\Request;

/** The notifications gate after sign in, and what the service worker asks for. */
class PushController extends Controller
{
    private const SESSION_ENDPOINT = 'push_endpoint';

    /** Notices older than this are not news when a browser finally wakes. */
    private const LATEST_MINUTES = 10;

    public function gate(Request $request)
    {
        if ($request->session()->get('push_ok')) {
            return redirect()->intended(route('dashboard'));
        }

        try {
            $key = WebPush::publicKey();
        } catch (\Throwable $e) {
            // The server cannot sign pushes: blocking everyone would stop the business.
            report($e);
            $request->session()->put(['push_ok' => true, 'push_unsupported' => true]);

            return redirect()->intended(route('dashboard'));
        }

        return view('auth.push', ['publicKey' => $key]);
    }

    public function subscribe(Request $request)
    {
        if ($request->session()->has(ImpersonationController::SESSION_KEY)) {
            $request->session()->put('push_ok', true);

            return $this->done('Viewing as someone else: notifications stay with your own account.', redirect()->intended(route('dashboard'))->getTargetUrl());
        }
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', function ($attribute, $value, $fail) {
                if (! WebPush::allowsEndpoint((string) $value)) {
                    $fail('This is not a push service.');
                }
            }],
        ]);

        // A shared computer: the browser now belongs to whoever signed in, so nobody else's news reaches it.
        $subscription = PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashOf($data['endpoint'])],
            ['user_id' => $request->user()->id, 'endpoint' => $data['endpoint'], 'user_agent' => substr((string) $request->userAgent(), 0, 255)],
        );
        $request->session()->put(['push_ok' => true, self::SESSION_ENDPOINT => $data['endpoint']]);

        if ($subscription->wasRecentlyCreated) {
            $request->user()->notify(new InstallNotice('push_on', null, 'Notifications are on for this device.'));
        }

        return $this->done('Notifications are on.', redirect()->intended(route('dashboard'))->getTargetUrl());
    }

    /** This browser cannot get notifications at all, so asking again would only lock the person out. */
    public function unsupported(Request $request)
    {
        $request->session()->put(['push_ok' => true, 'push_unsupported' => true]);

        return $this->done('This browser cannot get notifications.', redirect()->intended(route('dashboard'))->getTargetUrl());
    }

    /** Notifications were switched off in the browser: back to the gate. */
    public function forget(Request $request)
    {
        self::dropDevice($request);
        $request->session()->forget('push_ok');

        return $this->done('Turn on notifications to continue.', route('push.gate'));
    }

    /** What the service worker shows when a push wakes it. */
    public function latest(Request $request)
    {
        return response()->json([
            'notices' => $request->user()->unreadNotifications()
                ->where('created_at', '>=', now()->subMinutes(self::LATEST_MINUTES))
                ->limit(5)->get()
                ->map(fn ($notice) => [
                    'id' => $notice->id,
                    'title' => $notice->data['title'] ?? 'Something new',
                    'body' => $notice->data['body'] ?? null,
                    'url' => route('notifications.open', $notice->id, false),
                ]),
        ]);
    }

    /** Signing out stops this device getting that person's news. */
    public static function dropDevice(Request $request): void
    {
        if ($endpoint = $request->session()->get(self::SESSION_ENDPOINT)) {
            PushSubscription::where('endpoint_hash', PushSubscription::hashOf($endpoint))->delete();
        }
        $request->session()->forget(self::SESSION_ENDPOINT);
    }
}
