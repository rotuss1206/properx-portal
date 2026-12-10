<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Member\NotificationFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The notifications panel of the member area: opening one marks it read and leads to its page;
 * "Mark all read" marks the rest; "Clear read" removes the read ones. Notifications are never
 * marked read just by showing them.
 * Only the member's own notifications are reachable (looked up through their relation).
 */
class NotificationController extends Controller
{
    public function open(Request $request, string $notification): RedirectResponse
    {
        $record = $request->user()->notifications()->whereKey($notification)->firstOrFail();
        $record->markAsRead();

        return redirect(NotificationFeed::target($record) ?? route('member.dashboard'));
    }

    public function readAll(Request $request): RedirectResponse|JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson()
            ? response()->json(['unread' => 0])
            : redirect()->back(fallback: route('member.dashboard'));
    }

    /**
     * "Clear read": the member's read notifications are removed from the panel for good; unread
     * ones stay. Emails that went out with them are not touched.
     */
    public function clearRead(Request $request): RedirectResponse|JsonResponse
    {
        $cleared = $request->user()->readNotifications()->delete();

        return $request->expectsJson()
            ? response()->json(['cleared' => $cleared])
            : redirect()->back(fallback: route('member.dashboard'));
    }
}
