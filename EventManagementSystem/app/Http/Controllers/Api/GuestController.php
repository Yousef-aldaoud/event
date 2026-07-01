<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Guest;
use Illuminate\Http\Request;

class GuestController extends Controller
{
    // جلب قائمة الضيوف لفعالية
    public function index($eventId)
    {
        $event = Event::where('id', $eventId)->where('user_id', auth()->id())->firstOrFail();
        $guests = $event->guests;
        return response()->json($guests);
    }

    // إضافة ضيف جديد
    public function store(Request $request, $eventId)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:20',
        ]);

        $event = Event::where('id', $eventId)->where('user_id', auth()->id())->firstOrFail();

        $guest = Guest::create([
            'event_id' => $eventId,
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone,
            'status' => 'pending'
        ]);

        return response()->json($guest, 201);
    }

    // تحديث حالة ضيف (تأكيد حضور أو رفض)
    public function updateStatus(Request $request, $eventId, $guestId)
    {
        $request->validate([
            'status' => 'required|in:pending,confirmed,declined'
        ]);

        $event = Event::where('id', $eventId)->where('user_id', auth()->id())->firstOrFail();
        $guest = Guest::where('id', $guestId)->where('event_id', $eventId)->firstOrFail();

        $guest->update(['status' => $request->status]);

        return response()->json($guest);
    }

    // حذف ضيف
    public function destroy($eventId, $guestId)
    {
        $event = Event::where('id', $eventId)->where('user_id', auth()->id())->firstOrFail();
        $guest = Guest::where('id', $guestId)->where('event_id', $eventId)->firstOrFail();

        $guest->delete();

        return response()->json(['message' => 'Guest deleted successfully']);
    }

    // إحصائيات الضيوف لفعالية
    public function stats($eventId)
    {
        $event = Event::where('id', $eventId)->where('user_id', auth()->id())->firstOrFail();

        $stats = [
            'total' => $event->guests->count(),
            'pending' => $event->guests->where('status', 'pending')->count(),
            'confirmed' => $event->guests->where('status', 'confirmed')->count(),
            'declined' => $event->guests->where('status', 'declined')->count(),
        ];

        return response()->json($stats);
    }
}
