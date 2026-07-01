<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Event;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    // ==================== إدارة المستخدمين ====================

    // عرض كل المستخدمين
    public function index()
    {
        $users = User::all();
        return response()->json($users);
    }

    // عرض مستخدم محدد
    public function showUser($id)
    {
        $user = User::findOrFail($id);
        return response()->json($user);
    }

    // تغيير دور مستخدم
    public function updateRole(Request $request, $id)
    {
        $request->validate([
            'role' => 'required|in:organizer,provider,admin'
        ]);

        $user = User::findOrFail($id);

        // لا تسمح بتغيير دور الأدمن الوحيد
        if ($user->role == 'admin' && User::where('role', 'admin')->count() == 1) {
            return response()->json(['message' => 'Cannot change role of the only admin'], 400);
        }

        $user->role = $request->role;
        $user->save();

        return response()->json(['message' => 'Role updated successfully', 'user' => $user]);
    }

    // حذف مستخدم
    public function destroyUser($id)
    {
        $user = User::findOrFail($id);

        // لا تسمح بحذف نفسك
        if ($user->id == auth()->id()) {
            return response()->json(['message' => 'Cannot delete yourself'], 400);
        }

        // لا تسمح بحذف الأدمن الوحيد
        if ($user->role == 'admin' && User::where('role', 'admin')->count() == 1) {
            return response()->json(['message' => 'Cannot delete the only admin'], 400);
        }

        $user->delete();
        return response()->json(['message' => 'User deleted successfully']);
    }

    // تعليق مستخدم
    public function banUser($id)
    {
        $user = User::findOrFail($id);

        if ($user->role == 'admin') {
            return response()->json(['message' => 'Cannot ban an admin'], 400);
        }

        $user->is_banned = true;
        $user->save();
        return response()->json(['message' => 'User banned successfully']);
    }

    // إلغاء تعليق مستخدم
    public function unbanUser($id)
    {
        $user = User::findOrFail($id);
        $user->is_banned = false;
        $user->save();
        return response()->json(['message' => 'User unbanned successfully']);
    }

    // ==================== إدارة الفعاليات ====================

    // عرض كل الفعاليات
    public function allEvents()
    {
        $events = Event::with('user')->orderBy('created_at', 'desc')->get();
        return response()->json($events);
    }

    // عرض فعالية محددة
    public function showEvent($id)
    {
        $event = Event::with('user')->findOrFail($id);
        return response()->json($event);
    }

    // حذف فعالية
    public function destroyEvent($id)
    {
        $event = Event::findOrFail($id);
        $event->delete();
        return response()->json(['message' => 'Event deleted successfully']);
    }

    // ==================== إدارة الخدمات ====================

    // عرض كل الخدمات
    public function allServices()
    {
        $services = Service::with('provider')->orderBy('created_at', 'desc')->get();
        return response()->json($services);
    }

    // عرض خدمة محددة
    public function showService($id)
    {
        $service = Service::with('provider')->findOrFail($id);
        return response()->json($service);
    }

    // حذف خدمة
    public function destroyService($id)
    {
        $service = Service::findOrFail($id);
        $service->delete();
        return response()->json(['message' => 'Service deleted successfully']);
    }

    // ==================== إدارة الحجوزات ====================

    // عرض كل الحجوزات
    public function allBookings()
    {
        $bookings = DB::table('event_service')
            ->join('events', 'event_service.event_id', '=', 'events.id')
            ->join('services', 'event_service.service_id', '=', 'services.id')
            ->join('users as organizers', 'events.user_id', '=', 'organizers.id')
            ->join('users as providers', 'services.provider_id', '=', 'providers.id')
            ->select(
                'event_service.*',
                'events.title as event_title',
                'services.name as service_name',
                'organizers.name as organizer_name',
                'providers.name as provider_name'
            )
            ->orderBy('event_service.created_at', 'desc')
            ->get();

        return response()->json($bookings);
    }

    // حذف حجز
    public function destroyBooking($id)
    {
        // جلب booking قبل الحذف لمعرفة event_id
        $booking = DB::table('event_service')->where('id', $id)->first();
        if (!$booking) {
            return response()->json(['message' => 'Booking not found'], 404);
        }

        $event = Event::find($booking->event_id);
        if ($event) {
            // إنقاص عدد الحجوزات إذا كان الحجز محسوباً مسبقاً (مثلاً ليس cancelled)
            if ($booking->status != 'cancelled') {
                $event->decrement('bookings_count');
            }
        }

        DB::table('event_service')->where('id', $id)->delete();
        return response()->json(['message' => 'Booking deleted successfully']);
    }
    // ==================== إحصائيات ====================

    public function dashboard()
    {
        $stats = [
            'total_users' => User::count(),
            'total_organizers' => User::where('role', 'organizer')->count(),
            'total_providers' => User::where('role', 'provider')->count(),
            'total_admins' => User::where('role', 'admin')->count(),
            'banned_users' => User::where('is_banned', true)->count(),
            'total_events' => Event::count(),
            'total_services' => Service::count(),
            'total_bookings' => DB::table('event_service')->count(),
            'pending_bookings' => DB::table('event_service')->where('status', 'pending')->count(),
            'confirmed_bookings' => DB::table('event_service')->where('status', 'confirmed')->count(),
            'cancelled_bookings' => DB::table('event_service')->where('status', 'cancelled')->count(),
            'total_ratings' => DB::table('ratings')->count(),
            'average_rating' => round(DB::table('ratings')->avg('rating'), 1),
        ];

        return response()->json($stats);
    }
    // إلغاء حجز بواسطة الأدمن مع سبب وإشعار
    public function cancelBookingByAdmin(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:500'
        ]);

        $booking = DB::table('event_service')->where('id', $id)->first();
        if (!$booking) {
            return response()->json(['message' => 'Booking not found'], 404);
        }

        // إذا كان الحجز غير ملغى مسبقاً، نخفض العداد
        if ($booking->status != 'cancelled') {
            $event = Event::find($booking->event_id);
            if ($event) {
                $event->decrement('bookings_count');
            }
        }

        // تحديث الحالة وسبب الإلغاء
        DB::table('event_service')->where('id', $id)->update([
            'status' => 'cancelled',
            'cancellation_reason' => $request->reason
        ]);

        // ... باقي الكود (إرسال الإشعارات) كما هو ...
    }
}
