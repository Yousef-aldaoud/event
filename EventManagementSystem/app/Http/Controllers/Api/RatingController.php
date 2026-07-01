<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Rating;
use App\Models\Service;
use App\Models\Event;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RatingController extends Controller
{
    // ✅ تقييم خدمة
   public function store(Request $request, $serviceId)
{
    try {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
            'event_id' => 'required|integer|exists:events,id', // ✅ أضف هاد
        ]);

        $service = Service::findOrFail($serviceId);
        $eventId = $request->event_id; // ✅ الفعالية المحددة

        // ✅ تحقق إن المستخدم حجز هالخدمة بهالفعالية المحددة
        $booking = Booking::whereHas('event', function ($q) {
                $q->where('user_id', auth()->id());
            })
            ->where('service_id', $serviceId)
            ->where('event_id', $eventId) // ✅ فعالية محددة
            ->whereIn('status', ['confirmed', 'pending', 'active'])
            ->first();

        if (!$booking) {
            return response()->json([
                'message' => 'You can only rate services you have booked for this event'
            ], 403);
        }

        // ✅ تحقق: هل قيّم هالخدمة بهالفعالية المحددة؟
        $existingRating = Rating::where('user_id', auth()->id())
            ->where('service_id', $serviceId)
            ->where('event_id', $eventId) // ✅ فعالية محددة فقط!
            ->first();

        if ($existingRating) {
            // ✅ تحديث التقييم القديم
            $existingRating->update([
                'rating' => $request->rating,
                'comment' => $request->comment
            ]);

            return response()->json([
                'message' => 'تم تحديث التقييم بنجاح',
                'rating' => $existingRating
            ], 200);
        }

        // ✅ إنشاء تقييم جديد
        $rating = Rating::create([
            'user_id' => auth()->id(),
            'service_id' => $serviceId,
            'event_id' => $eventId, // ✅ الفعالية المحددة
            'rating' => $request->rating,
            'comment' => $request->comment
        ]);

        return response()->json([
            'message' => 'تم التقييم بنجاح',
            'rating' => $rating
        ], 201);

    } catch (\Exception $e) {
        Log::error('Rate Service Error: ' . $e->getMessage());
        return response()->json([
            'message' => 'Server error',
            'error' => $e->getMessage()
        ], 500);
    }
}

    // ✅ تقييم فعالية
    public function rateEvent(Request $request, $eventId)
    {
        try {
            $request->validate([
                'rating' => 'required|integer|min:1|max:5',
                'comment' => 'nullable|string|max:1000',
            ]);

            $event = Event::findOrFail($eventId);

            if ($event->status !== 'completed') {
                return response()->json([
                    'message' => 'يمكن تقييم الفعالية فقط بعد انتهائها'
                ], 400);
            }

            if ($event->user_id != auth()->id()) {
                return response()->json([
                    'message' => 'غير مصرح'
                ], 403);
            }

            $existingRating = Rating::where('user_id', auth()->id())
                ->where('event_id', $event->id)
                ->whereNull('service_id')
                ->first();

            if ($existingRating) {
                return response()->json([
                    'message' => 'لقد قيّمت هذه الفعالية مسبقاً'
                ], 400);
            }

            $rating = Rating::create([
                'user_id' => auth()->id(),
                'event_id' => $event->id,
                'service_id' => null,
                'rating' => $request->rating,
                'comment' => $request->comment,
            ]);

            return response()->json([
                'message' => 'تم تقييم الفعالية بنجاح',
                'rating' => $rating
            ], 201);
        } catch (\Exception $e) {
            Log::error('Rate Event Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Server error',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // ✅ جديد — جلب تقييماتي
    public function myRatings()
    {
        try {
            $ratings = Rating::where('user_id', auth()->id())
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($rating) {
                    $serviceName = null;
                    if ($rating->service_id) {
                        $service = Service::find($rating->service_id);
                        $serviceName = $service ? $service->name : 'خدمة';
                    }

                    $eventTitle = null;
                    if ($rating->event_id) {
                        $event = Event::find($rating->event_id);
                        $eventTitle = $event ? $event->title : 'فعالية';
                    }

                    return [
                        'id' => $rating->id,
                        'user_id' => $rating->user_id,
                        'service_id' => $rating->service_id,
                        'event_id' => $rating->event_id,
                        'rating' => $rating->rating,
                        'comment' => $rating->comment,
                        'created_at' => $rating->created_at,
                        'service_name' => $serviceName,
                        'event_title' => $eventTitle,
                    ];
                });

            return response()->json([
                'ratings' => $ratings
            ]);
        } catch (\Exception $e) {
            Log::error('My Ratings Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Server error',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}