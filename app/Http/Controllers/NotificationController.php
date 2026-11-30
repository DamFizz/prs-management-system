<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', ['notifications' => $request->user()->notifications()->paginate(20)]);
    }

    /**
     * Marks the notification as read and goes to the page it is about.
     */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();
        $url = $notification->data['url'] ?? null;

        // Only follow links that point back into this application.
        return $url && str_starts_with($url, url('/')) ? redirect()->to($url) : redirect()->route('notifications.index');
    }

    /**
     * Polled by every open page (every ~20 s) so new notifications pop up inside the app straight
     * away, like a real app. Returns the unread count and anything that arrived since `since`.
     */
    public function live(Request $request): JsonResponse
    {
        $user = $request->user();
        $since = Carbon::createFromTimestampMs(max(0, (int) $request->query('since', 0)))->setTimezone(config('app.timezone'))
            // created_at only keeps whole seconds: look one second back (the page skips ids it has shown).
            ->startOfSecond()->subSecond();

        $items = $user->unreadNotifications()->where('created_at', '>=', $since)->latest()->limit(5)->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'title' => (string) ($n->data['title'] ?? 'PRS'),
                'message' => (string) ($n->data['message'] ?? ''),
                'url' => route('notifications.open', $n->id),
            ])->values();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'items' => $items,
            'now' => now()->getTimestampMs(),
        ])->header('Cache-Control', 'no-store');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }
}
