<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use Illuminate\Http\Request;

/** Each person's notices (install offers and the answers to them), kept in their account. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return view('notifications.index', [
            'notices' => $request->user()->notifications()->paginate(30)->withQueryString(),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /** Opens the sale a notice is about and marks the notice read. */
    public function open(Request $request, string $id)
    {
        $notice = $request->user()->notifications()->findOrFail($id);
        $notice->markAsRead();
        $deal = Deal::find($notice->data['deal_id'] ?? 0);

        return $deal && $request->user()->can('view', $deal)
            ? redirect()->route('deals.show', $deal)
            : redirect()->route('notifications.index');
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->done('All notifications marked as read.');
    }
}
