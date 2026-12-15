<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LiveChatConversation;
use App\Models\LiveChatMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminLiveChatController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin();

        $query = LiveChatConversation::with([
            'user:id,name,email,avatar,school,program',
            'user.roles:id,name',
            'assignedAdmin:id,name',
            'latestMessage',
        ])->withCount('messages');

        $status = (string) $request->query('status', 'all');
        if (in_array($status, ['open', 'resolved'], true)) {
            $query->where('status', $status);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('visitor_name', 'like', "%{$search}%")
                    ->orWhere('visitor_email', 'like', "%{$search}%")
                    ->orWhere('visitor_phone', 'like', "%{$search}%");
            });
        }

        $conversations = $query
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        $totalUnread = (int) LiveChatConversation::sum('unread_for_admin');

        return response()->json([
            'conversations' => $conversations,
            'total_unread' => $totalUnread,
        ]);
    }

    public function show(LiveChatConversation $conversation): JsonResponse
    {
        $this->authorizeAdmin();

        if ($conversation->unread_for_admin > 0) {
            $conversation->update(['unread_for_admin' => 0]);
        }

        $conversation->messages()
            ->where('sender_type', '!=', 'admin')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        $conversation->load([
            'user:id,name,email,avatar,school,program',
            'user.roles:id,name',
            'assignedAdmin:id,name',
        ]);

        return response()->json([
            'conversation' => $conversation,
            'messages' => $conversation->messages()->get(),
        ]);
    }

    public function reply(Request $request, LiveChatConversation $conversation): JsonResponse
    {
        $admin = $this->authorizeAdmin();

        $validated = $request->validate([
            'message' => 'required|string|max:2000',
        ]);

        $messageText = trim($validated['message']);
        if ($messageText === '') {
            return response()->json(['message' => 'Pesan balasan tidak boleh kosong.'], 422);
        }

        $chatMessage = DB::transaction(function () use ($admin, $conversation, $messageText): LiveChatMessage {
            $msg = LiveChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $admin->id,
                'sender_type' => 'admin',
                'sender_name' => $admin->name,
                'message' => $messageText,
                'is_read' => false,
            ]);

            $conversation->messages()
                ->where('sender_type', '!=', 'admin')
                ->where('is_read', false)
                ->update(['is_read' => true]);

            $conversation->update([
                'assigned_admin_id' => $admin->id,
                'status' => 'open',
                'last_message_at' => now(),
                'unread_for_admin' => 0,
                'unread_for_user' => $conversation->unread_for_user + 1,
            ]);

            return $msg;
        });

        $conversation->load([
            'user:id,name,email,avatar,school,program',
            'user.roles:id,name',
            'assignedAdmin:id,name',
            'latestMessage',
        ]);

        return response()->json([
            'conversation' => $conversation,
            'message' => $chatMessage,
        ], 201);
    }

    public function updateStatus(Request $request, LiveChatConversation $conversation): JsonResponse
    {
        $this->authorizeAdmin();

        $validated = $request->validate([
            'status' => 'required|in:open,resolved',
        ]);

        $payload = ['status' => $validated['status']];
        if ($validated['status'] === 'resolved') {
            $payload['unread_for_admin'] = 0;
        }

        $conversation->update($payload);

        return response()->json([
            'conversation' => $conversation->fresh(['user:id,name,email,avatar,school,program', 'user.roles:id,name', 'assignedAdmin:id,name', 'latestMessage']),
        ]);
    }

    public function destroy(LiveChatConversation $conversation): JsonResponse
    {
        $this->authorizeAdmin();

        $conversation->delete();

        return response()->json(['message' => 'Percakapan berhasil dihapus.']);
    }

    private function authorizeAdmin()
    {
        $user = auth('api')->user();
        if (! $user || ! $user->hasRole('admin')) {
            abort(403, 'Hanya Admin yang dapat mengakses Live Chat.');
        }

        return $user;
    }
}
