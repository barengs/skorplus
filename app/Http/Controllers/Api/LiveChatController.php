<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LiveChatConversation;
use App\Models\LiveChatMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LiveChatController extends Controller
{
    public function conversation(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $guestToken = $this->extractGuestToken($request);

        $conversation = $this->findConversationForActor($user, $guestToken);

        if (! $conversation) {
            return response()->json([
                'conversation' => null,
                'messages' => [],
            ]);
        }

        if ($request->boolean('mark_read')) {
            $this->markUserMessagesRead($conversation);
            $conversation->refresh();
        }

        return response()->json([
            'conversation' => $conversation,
            'messages' => $conversation->messages()->get(),
        ]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:2000',
            'guest_token' => 'nullable|string|max:64',
            'name' => 'nullable|string|max:120',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:30',
        ]);

        $user = auth('api')->user();
        $guestToken = $this->extractGuestToken($request, $validated['guest_token'] ?? null);
        $messageText = trim($validated['message']);

        if ($messageText === '') {
            return response()->json(['message' => 'Pesan tidak boleh kosong.'], 422);
        }

        if (! $user) {
            $existing = $guestToken ? $this->findConversationForActor(null, $guestToken) : null;
            $visitorName = trim((string) ($validated['name'] ?? ''));

            if (! $existing && $visitorName === '') {
                return response()->json(['message' => 'Nama lengkap wajib diisi untuk memulai chat.'], 422);
            }
        }

        $result = DB::transaction(function () use ($user, $guestToken, $validated, $messageText): array {
            $now = now();

            if ($user) {
                $conversation = LiveChatConversation::where('user_id', $user->id)
                    ->latest('id')
                    ->first();

                if (! $conversation) {
                    $conversation = LiveChatConversation::create([
                        'user_id' => $user->id,
                        'visitor_name' => $user->name,
                        'visitor_email' => $user->email,
                        'visitor_phone' => $user->phone,
                        'status' => 'open',
                        'last_message_at' => $now,
                        'unread_for_admin' => 0,
                        'unread_for_user' => 0,
                    ]);
                }

                $senderType = 'user';
                $senderId = $user->id;
                $senderName = $user->name;
            } else {
                $conversation = $guestToken
                    ? LiveChatConversation::whereNull('user_id')->where('guest_token', $guestToken)->first()
                    : null;

                if (! $conversation) {
                    $conversation = LiveChatConversation::create([
                        'guest_token' => Str::random(48),
                        'visitor_name' => trim((string) $validated['name']),
                        'visitor_email' => $validated['email'] ?? null,
                        'visitor_phone' => $validated['phone'] ?? null,
                        'status' => 'open',
                        'last_message_at' => $now,
                        'unread_for_admin' => 0,
                        'unread_for_user' => 0,
                    ]);
                }

                $senderType = 'guest';
                $senderId = null;
                $senderName = $conversation->visitor_name;
            }

            $chatMessage = LiveChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_id' => $senderId,
                'sender_type' => $senderType,
                'sender_name' => $senderName,
                'message' => $messageText,
                'is_read' => false,
            ]);

            $conversation->update([
                'status' => 'open',
                'last_message_at' => $now,
                'unread_for_admin' => $conversation->unread_for_admin + 1,
                'unread_for_user' => 0,
            ]);

            return [
                'conversation' => $conversation->fresh(),
                'message' => $chatMessage,
            ];
        });

        return response()->json([
            'conversation' => $result['conversation'],
            'message' => $result['message'],
            'guest_token' => $result['conversation']->guest_token,
        ], 201);
    }

    public function markRead(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $guestToken = $this->extractGuestToken($request);

        $conversation = $this->findConversationForActor($user, $guestToken);
        if (! $conversation) {
            return response()->json(['unread_for_user' => 0]);
        }

        $this->markUserMessagesRead($conversation);

        return response()->json([
            'unread_for_user' => 0,
        ]);
    }

    private function findConversationForActor(?User $user, ?string $guestToken): ?LiveChatConversation
    {
        if ($user) {
            return LiveChatConversation::where('user_id', $user->id)
                ->latest('id')
                ->first();
        }

        if ($guestToken !== null && strlen($guestToken) >= 16) {
            return LiveChatConversation::whereNull('user_id')
                ->where('guest_token', $guestToken)
                ->first();
        }

        return null;
    }

    private function extractGuestToken(Request $request, ?string $fallback = null): ?string
    {
        $token = $request->header('X-Live-Chat-Token')
            ?? $request->query('guest_token')
            ?? $fallback;

        if ($token === null) {
            return null;
        }

        $trimmed = trim((string) $token);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function markUserMessagesRead(LiveChatConversation $conversation): void
    {
        if ($conversation->unread_for_user > 0) {
            $conversation->update(['unread_for_user' => 0]);
        }

        $conversation->messages()
            ->where('sender_type', 'admin')
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }
}
