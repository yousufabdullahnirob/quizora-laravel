<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('shared.notifications', ['items' => $request->user()->inbox()->orderByDesc('id')->limit(100)->get()]);
    }

    public function feed(Request $request): JsonResponse
    {
        return response()->json([
            'unread' => $request->user()->inbox()->where('is_read', false)->count(),
            'items' => $request->user()->inbox()->orderByDesc('id')->limit(15)->get(),
        ]);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->inbox()->update(['is_read' => true]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect()->route('notifications');
    }

    public function read(Request $request, int $notification): JsonResponse
    {
        $request->user()->inbox()->whereKey($notification)->update(['is_read' => true]);

        return response()->json(['ok' => true]);
    }

    public function clear(Request $request): RedirectResponse
    {
        $request->user()->inbox()->where('is_read', true)->delete();

        return redirect()->route('notifications')->with('success', 'Cleared read notifications.');
    }
}
