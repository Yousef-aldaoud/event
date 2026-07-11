<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventTemplate;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;

class EventController extends Controller
{
    private function attachImageUrl($events)
    {
        foreach ($events as $event) {
            $event->image_url = $event->image_path ? Storage::url($event->image_path) : null;
        }

        return $events;
    }

    private function attachSingleImageUrl(Event $event): Event
    {
        $event->image_url = $event->image_path ? Storage::url($event->image_path) : null;
        return $event;
    }

    public function index(Request $request)
    {
        $query = Event::where('user_id', auth()->id());

        // فلتر حسب النوع
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // فلتر حسب أقل ميزانية
        if ($request->has('min_budget')) {
            $query->where('budget', '>=', $request->min_budget);
        }

        // فلتر حسب أعلى ميزانية
        if ($request->has('max_budget')) {
            $query->where('budget', '<=', $request->max_budget);
        }

        // فلتر حسب التاريخ (من)
        if ($request->has('from_date')) {
            $query->where('event_date', '>=', $request->from_date);
        }

        // فلتر حسب التاريخ (إلى)
        if ($request->has('to_date')) {
            $query->where('event_date', '<=', $request->to_date);
        }

        // فلتر حسب الحالة
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // ترتيب النتائج
        $sortBy = $request->get('sort_by', 'event_date');
        $sortOrder = $request->get('sort_order', 'asc');
        $query->orderBy($sortBy, $sortOrder);

        $events = $this->attachImageUrl($query->get());
        return response()->json($events);
    }
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'type' => 'required|in:wedding,birthday,corporate,concert,other',
            'budget' => 'required|numeric|min:0',
            'event_date' => 'required|date|after_or_equal:today',
            'location' => 'required|string',
            'guests_count' => 'required|integer|min:1',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('events', 'public')
            : null;

        $event = Event::create([
            'user_id' => Auth::id(),
            'title' => $request->title,
            'type' => $request->type,
            'budget' => $request->budget,
            'event_date' => $request->event_date,
            'location' => $request->location,
            'guests_count' => $request->guests_count,
            'image_path' => $imagePath,
            'status' => 'draft',
        ]);

        return response()->json($this->attachSingleImageUrl($event), 201);
    }

    public function show($id)
    {
        $event = Event::find($id);

        if (!$event) {
            return response()->json(['message' => 'Event not found'], 404);
        }

        if ($event->user_id != Auth::id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($this->attachSingleImageUrl($event));
    }

    public function update(Request $request, $id)
    {
        $event = Event::find($id);

        if (!$event) {
            return response()->json(['message' => 'Event not found'], 404);
        }

        if ($event->user_id != Auth::id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // ✅ أضف هذا التحقق
        $request->validate([
            'event_date' => 'sometimes|date|after_or_equal:today',
            // يمكنك إضافة قواعد أخرى للحقول التي تسمح بتحديثها
            'title' => 'sometimes|string|max:255',
            'type' => 'sometimes|in:wedding,birthday,corporate,concert,other',
            'budget' => 'sometimes|numeric|min:0',
            'location' => 'sometimes|string',
            'guests_count' => 'sometimes|integer|min:1',
        ]);

        $event->update($request->all());
        return response()->json($this->attachSingleImageUrl($event));
    }

    public function destroy($id)
    {
        $event = Event::find($id);

        if (!$event) {
            return response()->json(['message' => 'Event not found'], 404);
        }

        if ($event->user_id != Auth::id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $event->delete();
        return response()->json(['message' => 'Event deleted']);
    }
    public function indexPublic(Request $request)
    {
        $query = Event::where('status', 'published');

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('min_budget')) {
            $query->where('budget', '>=', $request->min_budget);
        }

        if ($request->has('max_budget')) {
            $query->where('budget', '<=', $request->max_budget);
        }

        return response()->json($this->attachImageUrl($query->get()));
    }
    // حاسبة الميزانية الذكية
    public function budgetCalculator(Request $request)
    {
        $request->validate([
            'total_budget' => 'required|numeric|min:1',
            'guests_count' => 'required|integer|min:1',
            'event_type' => 'required|in:wedding,birthday,corporate,concert,other'
        ]);

        $total = $request->total_budget;
        $guests = $request->guests_count;
        $type = $request->event_type;

        // نسب مختلفة حسب نوع الفعالية
        $ratios = [
            'wedding' => [
                'venue' => 0.35,
                'catering' => 0.25,
                'photography' => 0.12,
                'decoration' => 0.10,
                'cake' => 0.08,
                'music' => 0.05,
                'other' => 0.05
            ],
            'birthday' => [
                'venue' => 0.25,
                'catering' => 0.30,
                'photography' => 0.10,
                'decoration' => 0.15,
                'cake' => 0.12,
                'music' => 0.05,
                'other' => 0.03
            ],
            'corporate' => [
                'venue' => 0.40,
                'catering' => 0.25,
                'photography' => 0.10,
                'decoration' => 0.10,
                'cake' => 0.03,
                'music' => 0.02,
                'other' => 0.10
            ],
            'concert' => [
                'venue' => 0.45,
                'catering' => 0.15,
                'photography' => 0.10,
                'decoration' => 0.10,
                'cake' => 0.02,
                'music' => 0.10,
                'other' => 0.08
            ],
            'other' => [
                'venue' => 0.30,
                'catering' => 0.20,
                'photography' => 0.10,
                'decoration' => 0.10,
                'cake' => 0.05,
                'music' => 0.05,
                'other' => 0.20
            ]
        ];

        $typeRatios = $ratios[$type];

        $suggestions = [];
        foreach ($typeRatios as $category => $ratio) {
            $suggestions[$category] = [
                'percentage' => $ratio * 100,
                'amount' => round($total * $ratio, 2),
                'per_person' => round(($total * $ratio) / $guests, 2)
            ];
        }

        return response()->json([
            'total_budget' => $total,
            'guests_count' => $guests,
            'event_type' => $type,
            'suggestions' => $suggestions,
            'message' => 'You can adjust these percentages based on your preferences'
        ]);
    }
    // إحصائيات المنظم
    public function organizerStats()
    {
        $user = auth()->user();

        if ($user->role != 'organizer' && $user->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $events = Event::where('user_id', $user->id)->get();
        $eventIds = $events->pluck('id');

        // الحجوزات على فعاليات هذا المنظم
        $bookings = DB::table('event_service')
            ->whereIn('event_id', $eventIds)
            ->get();

        $stats = [
            'total_events' => $events->count(),
            'published_events' => $events->where('status', 'published')->count(),
            'completed_events' => $events->where('status', 'completed')->count(),
            'total_budget' => $events->sum('budget'),
            'total_bookings' => $bookings->count(),
            'pending_bookings' => $bookings->where('status', 'pending')->count(),
            'confirmed_bookings' => $bookings->where('status', 'confirmed')->count(),
            'cancelled_bookings' => $bookings->where('status', 'cancelled')->count(),
            'total_spent' => $bookings->where('status', 'confirmed')->sum('price_at_booking'),
            'remaining_budget' => $events->sum('budget') - $bookings->where('status', 'confirmed')->sum('price_at_booking'),
        ];

        return response()->json($stats);
    }

    // جلب كل القوالب الجاهزة
    public function getTemplates()
    {
        $templates = EventTemplate::all();
        return response()->json($templates);
    }

    // تطبيق قالب على فعالية جديدة (ترجع بيانات مقترحة)
    public function applyTemplate($templateId)
    {
        $template = EventTemplate::findOrFail($templateId);

        return response()->json([
            'template' => $template,
            'suggested_data' => [
                'title' => $template->title_prefix . ' جديد',
                'type' => $template->type,
                'budget' => $template->suggested_budget,
                'location' => $template->suggested_location,
                'guests_count' => $template->suggested_guests,
            ],
            'suggested_services' => $template->suggested_services
        ]);
    }
    public function promotedEvents()
    {
        $events = Event::where('status', 'published')
            ->orderBy('bookings_count', 'desc')
            ->take(10)
            ->get();

        // إضافة متوسط التقييم (اختياري)
        foreach ($events as $event) {
            $event->avg_rating = $event->averageRating();
        }

        return response()->json($this->attachImageUrl($events));
    }
}
