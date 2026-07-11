<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\Event;
use App\Models\ServiceAvailability;
use App\Models\ServiceImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ServiceController extends Controller
{
    private function storageUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        return request()->getSchemeAndHttpHost() . Storage::url($path);
    }

    // جلب كل الخدمات (للمزود الحالي)
    public function index()
    {
        $services = Service::where('provider_id', auth()->id())
            ->with(['images', 'primaryImage'])
            ->get();

        foreach ($services as $service) {
            foreach ($service->images as $image) {
                $image->url = $this->storageUrl($image->image_path);
            }
            $service->images_url = $service->images->map(function ($img) {
                return $this->storageUrl($img->image_path);
            });
            $service->primary_image_url = $this->storageUrl($service->primaryImage?->image_path);
        }

        return response()->json($services);
    }

    // إضافة خدمة جديدة
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'category' => 'required|string',
            'location' => 'required|string',
        ]);

        $service = Service::create([
            'provider_id' => auth()->id(),
            'name' => $request->name,
            'description' => $request->description,
            'price' => $request->price,
            'category' => $request->category,
            'location' => $request->location,
            'status' => 'active',
        ]);

        return response()->json($service, 201);
    }

    // عرض تفاصيل خدمة (لأي مستخدم مسجل – منظم، مزود، أدمن)
    public function show($id)
    {
        $service = Service::findOrFail($id);

        // السماح لأي مستخدم مسجل بمشاهدة تفاصيل الخدمة (المنظم يحتاج لرؤيتها قبل الحجز)
        if (!auth()->check()) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        // إضافة روابط الصور
        $service->load(['images', 'primaryImage']);
        foreach ($service->images as $image) {
            $image->url = $this->storageUrl($image->image_path);
        }

        $service->images_url = $service->images->map(function ($img) {
            return $this->storageUrl($img->image_path);
        });
        $service->primary_image_url = $this->storageUrl($service->primaryImage?->image_path);

        return response()->json($service);
    }

    // تحديث خدمة
    public function update(Request $request, $id)
    {
        $service = Service::findOrFail($id);

        if ($service->provider_id != auth()->id() && auth()->user()->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $service->update($request->all());
        return response()->json($service);
    }

    // حذف خدمة
    public function destroy($id)
    {
        $service = Service::findOrFail($id);

        if ($service->provider_id != auth()->id() && auth()->user()->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $service->delete();
        return response()->json(['message' => 'Service deleted']);
    }

    // جلب كل الخدمات النشطة (للمنظمين)
    public function indexPublic(Request $request)
    {
        $query = Service::where('status', 'active');

        if ($request->has('category')) {
            $query->where('category', $request->category);
        }

        if ($request->has('min_price')) {
            $query->where('price', '>=', $request->min_price);
        }

        if ($request->has('max_price')) {
            $query->where('price', '<=', $request->max_price);
        }

        if ($request->has('location')) {
            $query->where('location', 'like', '%' . $request->location . '%');
        }

        // فلتر حسب ميزانية الفعالية
        if ($request->has('event_id')) {
            $event = Event::find($request->event_id);
            if ($event) {
                $query->where('price', '<=', $event->budget);
            }
        }

        $services = $query->get();

        // إضافة روابط الصور لكل خدمة
        foreach ($services as $service) {
            $service->images_url = $service->images->map(function ($img) {
                return $this->storageUrl($img->image_path);
            });
            $service->primary_image_url = $this->storageUrl($service->primaryImage?->image_path);
        }

        return response()->json($services);
    }
    // مقارنة بين خدمات
    public function compare(Request $request)
    {
        $request->validate([
            'service_ids' => 'required|array|min:2|max:5',
            'service_ids.*' => 'exists:services,id'
        ]);

        $services = Service::whereIn('id', $request->service_ids)
            ->with('provider')
            ->get();

        // جلب التقييمات لكل خدمة
        foreach ($services as $service) {
            $service->average_rating = round($service->ratings()->avg('rating'), 1);
            $service->total_ratings = $service->ratings()->count();
        }

        // ترتيب حسب السعر
        $sortedByPrice = $services->sortBy('price');
        $cheapest = $sortedByPrice->first();
        $mostExpensive = $sortedByPrice->last();

        return response()->json([
            'services' => $services,
            'comparison' => [
                'cheapest' => [
                    'id' => $cheapest->id,
                    'name' => $cheapest->name,
                    'price' => $cheapest->price
                ],
                'most_expensive' => [
                    'id' => $mostExpensive->id,
                    'name' => $mostExpensive->name,
                    'price' => $mostExpensive->price
                ],
                'price_range' => [
                    'min' => $sortedByPrice->first()->price,
                    'max' => $sortedByPrice->last()->price
                ]
            ]
        ]);
    }

    // إحصائيات المزود
    public function providerStats()
    {
        $user = auth()->user();

        if ($user->role != 'provider' && $user->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $services = Service::where('provider_id', $user->id)->get();
        $serviceIds = $services->pluck('id');

        // الحجوزات على خدمات هذا المزود
        $bookings = DB::table('event_service')
            ->whereIn('service_id', $serviceIds)
            ->get();

        $stats = [
            'total_services' => $services->count(),
            'active_services' => $services->where('status', 'active')->count(),
            'total_bookings' => $bookings->count(),
            'pending_bookings' => $bookings->where('status', 'pending')->count(),
            'confirmed_bookings' => $bookings->where('status', 'confirmed')->count(),
            'cancelled_bookings' => $bookings->where('status', 'cancelled')->count(),
            'total_revenue' => $bookings->where('status', 'confirmed')->sum('price_at_booking'),
            'average_rating' => round($services->avg(function ($s) {
                return $s->ratings()->avg('rating');
            }), 1),
        ];

        return response()->json($stats);
    }

    // تعيين توفر خدمة
    public function setAvailability(Request $request, $id)
    {
        $request->validate([
            'availabilities' => 'required|array',
            'availabilities.*.date' => 'required|date',
            'availabilities.*.is_available' => 'boolean',
        ]);

        $service = Service::findOrFail($id);

        if ($service->provider_id != auth()->id() && auth()->user()->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        foreach ($request->availabilities as $item) {
            ServiceAvailability::updateOrCreate(
                ['service_id' => $id, 'date' => $item['date']],
                ['is_available' => $item['is_available'] ?? true]
            );
        }

        return response()->json(['message' => 'Availability updated successfully']);
    }

    // جلب توفر خدمة
    public function getAvailability($id)
    {
        $service = Service::findOrFail($id);
        $availabilities = $service->availabilities()->orderBy('date')->get();

        return response()->json($availabilities);
    }
    // رفع صورة للخدمة
    public function uploadImage(Request $request, $id)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:8192',
            'is_primary' => 'boolean'
        ]);

        $service = Service::findOrFail($id);

        if ($service->provider_id != auth()->id() && auth()->user()->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $path = $request->file('image')->store('services', 'public');

        if ($request->is_primary) {
            ServiceImage::where('service_id', $id)->update(['is_primary' => false]);
        }

        $image = ServiceImage::create([
            'service_id' => $id,
            'image_path' => $path,
            'is_primary' => $request->is_primary ?? false
        ]);

        return response()->json([
            'image' => $image,
            'url' => $this->storageUrl($path)
        ], 201);
    }

    // جلب صور الخدمة
    public function getImages($id)
    {
        $service = Service::findOrFail($id);
        $images = $service->images()->get();

        foreach ($images as $image) {
            $image->url = $this->storageUrl($image->image_path);
        }

        return response()->json($images);
    }

    // حذف صورة
    public function deleteImage($serviceId, $imageId)
    {
        $service = Service::findOrFail($serviceId);

        if ($service->provider_id != auth()->id() && auth()->user()->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $image = ServiceImage::where('id', $imageId)->where('service_id', $serviceId)->firstOrFail();

        Storage::disk('public')->delete($image->image_path);
        $image->delete();

        return response()->json(['message' => 'Image deleted successfully']);
    }

    // تعيين صورة كأساسية
    public function setPrimaryImage($serviceId, $imageId)
    {
        $service = Service::findOrFail($serviceId);

        if ($service->provider_id != auth()->id() && auth()->user()->role != 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        ServiceImage::where('service_id', $serviceId)->update(['is_primary' => false]);

        $image = ServiceImage::where('id', $imageId)->where('service_id', $serviceId)->firstOrFail();
        $image->update(['is_primary' => true]);

        return response()->json(['message' => 'Primary image set successfully']);
    }
}
