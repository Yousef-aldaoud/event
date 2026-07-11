<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BookingNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    // حجز خدمة لفعالية
    public function book(Request $request, $eventId, $serviceId)
    {
        $event = Event::where('id', $eventId)->where('user_id', auth()->id())->firstOrFail();
        $service = Service::findOrFail($serviceId);

        // منع الحجز إذا كانت الفعالية بتاريخ قديم (قبل اليوم)
        if ($event->event_date < now()->toDateString()) {
            return response()->json(['message' => 'Cannot book services for past events'], 400);
        }

        $totalBooked = $event->services()
            ->wherePivot('status', '!=', 'cancelled')
            ->sum('price_at_booking');
        $remainingBudget = $event->budget - $totalBooked;

        if ($service->price > $remainingBudget) {
            return response()->json([
                'message' => 'Cannot book this service. Remaining budget: ' . $remainingBudget .
                    ', Service price: ' . $service->price
            ], 400);
        }

        // التحقق من توفر الخدمة في التاريخ
        if (!$service->isAvailableOn($event->event_date)) {
            return response()->json(['message' => 'Service is not available on this date'], 400);
        }

        if ($service->status != 'active') {
            return response()->json(['message' => 'Service is not available'], 400);
        }

        if ($event->services()
            ->where('service_id', $serviceId)
            ->wherePivot('status', '!=', 'cancelled')
            ->exists()) {
            return response()->json(['message' => 'Service already booked for this event'], 400);
        }

        $event->services()->attach($serviceId, [
            'status' => 'pending',
            'price_at_booking' => $service->price,
        ]);

        // ✅ زيادة عدد الحجوزات للفعالية (للترويج)
        $event->increment('bookings_count');

        // إرسال إشعار للمزود
        try {
            $service->provider->notify(new BookingNotification($event, $service, 'new'));
        } catch (\Exception $e) {
            // تجاهل الخطأ
        }

        return response()->json(['message' => 'Service booked successfully'], 201);
    }

    // عرض حجوزات الفعالية
    public function eventBookings($eventId)
    {
        $event = Event::where('id', $eventId)->where('user_id', auth()->id())->firstOrFail();
        $bookings = $event->services()
            ->wherePivot('status', '!=', 'cancelled')
            ->withPivot('id', 'status', 'price_at_booking', 'created_at')
            ->get();
        return response()->json($bookings);
    }

    // تحديث حالة الحجز (للمزود)
    public function updateStatus(Request $request, $bookingId)
    {
        $request->validate([
            'status' => 'required|in:pending,confirmed,cancelled'
        ]);

        $event = Event::whereHas('services', function ($q) use ($bookingId) {
            $q->where('event_service.id', $bookingId);
        })->firstOrFail();

        $service = $event->services()->wherePivot('id', $bookingId)->first();

        if (!$service) {
            return response()->json(['message' => 'Booking not found'], 404);
        }

        if ($service->provider_id != auth()->id() && auth()->user()->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // جلب الحالة القديمة قبل التحديث
        $oldStatus = DB::table('event_service')->where('id', $bookingId)->value('status');

        // تحديث الحالة
        $event->services()->updateExistingPivot($service->id, [
            'status' => $request->status
        ]);

        // ✅ تعديل bookings_count بناءً على تغير الحالة
        if ($oldStatus != 'confirmed' && $request->status == 'confirmed') {
            $event->increment('bookings_count');
        } elseif ($oldStatus == 'confirmed' && $request->status != 'confirmed') {
            $event->decrement('bookings_count');
        }
        // إرسال إشعار للمنظم عند تغيير الحالة
        try {
            $event->user->notify(new BookingNotification($event, $service, $request->status));
        } catch (\Exception $e) {
            // تجاهل الخطأ
        }

        return response()->json(['message' => 'Booking status updated']);
    }

    // إلغاء حجز (للمنظم) خلال 24 ساعة فقط
    public function cancelBooking($bookingId)
    {
        $event = Event::whereHas('services', function ($q) use ($bookingId) {
            $q->where('event_service.id', $bookingId);
        })->where('user_id', auth()->id())->firstOrFail();

        $booking = DB::table('event_service')->where('id', $bookingId)->first();
        if (!$booking) {
            return response()->json(['message' => 'Booking not found'], 404);
        }

        // منع الإلغاء بعد 24 ساعة
        if (now()->diffInHours($booking->created_at) > 24) {
            return response()->json([
                'message' => 'You can only cancel within 24 hours of booking',
                'hours_passed' => now()->diffInHours($booking->created_at),
                'cancellation_deadline' => $booking->created_at->addHours(24)
            ], 400);
        }

        // منع الإلغاء إذا كان الحجز ملغي أو مؤكد
        if ($booking->status == 'cancelled') {
            return response()->json(['message' => 'Booking already cancelled'], 400);
        }

        if ($booking->status == 'confirmed') {
            return response()->json(['message' => 'Cannot cancel a confirmed booking, please contact the provider'], 400);
        }

        DB::table('event_service')->where('id', $bookingId)->update([
            'status' => 'cancelled'
        ]);

        // ✅ إنقاص عدد الحجوزات عند الإلغاء
        $event->decrement('bookings_count');

        // إرسال إشعار للمنظم (تأكيد الإلغاء)
        try {
            $event = Event::find($booking->event_id);
            $service = Service::find($booking->service_id);
            $event->user->notify(new BookingNotification($event, $service, 'cancelled_by_organizer'));
        } catch (\Exception $e) {
            // تجاهل الخطأ
        }

        // إرسال إشعار للمزود (الحجز ألغي)
        try {
            $event = Event::find($booking->event_id);
            $service = Service::find($booking->service_id);
            $service->provider->notify(new BookingNotification($event, $service, 'cancelled_by_organizer_provider'));
        } catch (\Exception $e) {
            // تجاهل الخطأ
        }

        return response()->json([
            'message' => 'Booking cancelled successfully',
            'cancelled_at' => now()
        ]);
    }

    // ==================== دوال جديدة للمزود ====================

    // جلب جميع الحجوزات التي تخص خدمات المزود الحالي
    public function providerBookings()
    {
        $user = auth()->user();
        $serviceIds = Service::where('provider_id', $user->id)->pluck('id');
        if ($serviceIds->isEmpty()) {
            return response()->json([]);
        }
        $bookings = DB::table('event_service')
            ->whereIn('service_id', $serviceIds)
            ->join('events', 'event_service.event_id', '=', 'events.id')
            ->join('services', 'event_service.service_id', '=', 'services.id')
            ->join('users as organizers', 'events.user_id', '=', 'organizers.id')
            ->select(
                'event_service.*',
                'events.title as event_title',
                'services.name as service_name',
                'organizers.name as organizer_name',
                'events.event_date'
            )
            ->orderBy('event_service.created_at', 'desc')
            ->get();

        return response()->json($bookings);
    }

    // جلب تفاصيل حجز معين للمزود (التحقق من ملكية الخدمة)
    public function providerBookingDetails($id)
    {
        $booking = DB::table('event_service')->where('id', $id)->first();
        if (!$booking) {
            return response()->json(['message' => 'Booking not found'], 404);
        }
        $service = Service::find($booking->service_id);
        if ($service->provider_id != auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
        $event = Event::find($booking->event_id);
        $organizer = User::find($event->user_id);
        $serviceData = Service::find($booking->service_id);

        return response()->json([
            'id' => $booking->id,
            'event_title' => $event->title,
            'service_name' => $serviceData->name,
            'organizer_name' => $organizer->name,
            'event_date' => $event->event_date,
            'status' => $booking->status,
            'price_at_booking' => $booking->price_at_booking,
            'created_at' => $booking->created_at,
            'cancellation_reason' => $booking->cancellation_reason ?? null,
        ]);
    }
}
