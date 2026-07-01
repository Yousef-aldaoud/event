<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    public function conversations()
    {
        $user = auth()->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversations = Conversation::where('organizer_id', $user->id)
            ->orWhere('provider_id', $user->id)
            ->with(['service', 'lastMessage', 'organizer', 'provider'])
            ->get()
            ->map(function ($conversation) use ($user) {
                $conversation->other_party = $conversation->organizer_id == $user->id
                    ? $conversation->provider
                    : $conversation->organizer;
                $conversation->unread_count = $conversation->unreadMessagesFor($user->id);
                return $conversation;
            });

        return response()->json($conversations);
    }

    public function startConversation($serviceId)
    {
        $user = auth()->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $service = Service::findOrFail($serviceId);

        if ($user->role != 'organizer') {
            return response()->json(['message' => 'Only organizers can start conversations'], 403);
        }

        $conversation = Conversation::where('service_id', $serviceId)
            ->where('organizer_id', $user->id)
            ->where('provider_id', $service->provider_id)
            ->first();

        if (!$conversation) {
            $conversation = Conversation::create([
                'service_id' => $serviceId,
                'organizer_id' => $user->id,
                'provider_id' => $service->provider_id,
            ]);
        }

        return response()->json([
            'conversation' => $conversation,
            'message' => $conversation->wasRecentlyCreated ? 'Conversation started' : 'Conversation already exists'
        ]);
    }

    public function messages($conversationId)
    {
        $user = auth()->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversation = Conversation::findOrFail($conversationId);

        if ($conversation->organizer_id != $user->id && $conversation->provider_id != $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $messages = Message::where('conversation_id', $conversationId)
            ->with('sender')
            ->orderBy('created_at', 'asc')
            ->get();

        Message::where('conversation_id', $conversationId)
            ->where('sender_id', '!=', $user->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json($messages);
    }

    public function sendMessage(Request $request, $conversationId)
    {
        $request->validate([
            'message' => 'required|string|max:1000'
        ]);

        $user = auth()->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $conversation = Conversation::findOrFail($conversationId);

        if ($conversation->organizer_id != $user->id && $conversation->provider_id != $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $message = Message::create([
            'conversation_id' => $conversationId,
            'sender_id' => $user->id,
            'message' => $request->message,
            'is_read' => false,
        ]);

        return response()->json($message, 201);
    }

    public function markAsRead($messageId)
    {
        $user = auth()->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $message = Message::findOrFail($messageId);
        $conversation = $message->conversation;

        if ($conversation->organizer_id != $user->id && $conversation->provider_id != $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($message->sender_id == $user->id) {
            return response()->json(['message' => 'Cannot mark your own message as read'], 400);
        }

        $message->update(['is_read' => true]);

        return response()->json(['message' => 'Message marked as read']);
    }


    public function sendImage(Request $request, $conversationId)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048'
        ]);

        $conversation = Conversation::findOrFail($conversationId);
        // تحقق من أن المستخدم طرف في المحادثة
        if ($conversation->organizer_id != auth()->id() && $conversation->provider_id != auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $path = $request->file('image')->store('chat_images', 'public');
        $url = Storage::url($path);

        $message = Message::create([
            'conversation_id' => $conversationId,
            'sender_id' => auth()->id(),
            'type' => 'image',
            'message' => $url, // تخزين الرابط في عمود message
            'is_read' => false,
        ]);

        return response()->json($message, 201);
    }
}
