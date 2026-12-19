<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $unreadOnly = $request->boolean('unread');
        $user = $request->user();
        $page = ($unreadOnly ? $user->unreadNotifications() : $user->notifications())->paginate(30);

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'data' => collect($page->items())->map(fn ($n) => [
                'id' => $n->id,
                'data' => $n->data,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return response()->json(['message' => 'Notification lue.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['message' => 'Toutes les notifications sont lues.']);
    }

    /** Enregistre le jeton FCM du téléphone pour les notifications push. */
    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'in:android,ios,web'],
        ]);

        DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            ['user_id' => $request->user()->id, 'platform' => $data['platform'] ?? 'android', 'last_used_at' => now()]
        );

        return response()->json(['message' => 'Appareil enregistré.'], 201);
    }

    public function unregisterDevice(Request $request): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'max:512']])['token'];
        DeviceToken::where('user_id', $request->user()->id)->where('token', $token)->delete();

        return response()->json(['message' => 'Appareil retiré.']);
    }
}
