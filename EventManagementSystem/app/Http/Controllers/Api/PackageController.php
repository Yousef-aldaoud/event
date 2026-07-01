<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Event;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PackageController extends Controller
{
    // قائمة كل الباقات
    public function index()
    {
        $packages = Package::all();
        return response()->json($packages);
    }

    // عرض باقة واحدة
    public function show($id)
    {
        $package = Package::findOrFail($id);
        return response()->json($package);
    }

    // إضافة باقة جديدة (للأدمن فقط)
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:wedding,birthday,corporate,concert,other',
            'price' => 'required|numeric|min:0',
            'services' => 'required|array',
            'services.*.service_id' => 'exists:services,id',
            'services.*.quantity' => 'integer|min:1',
            'is_active' => 'boolean'
        ]);

        // تجهيز services كـ JSON بالشكل {service_id: quantity}
        $servicesArray = [];
        foreach ($request->services as $item) {
            $servicesArray[$item['service_id']] = $item['quantity'];
        }

        $package = Package::create([
            'name' => $request->name,
            'description' => $request->description,
            'type' => $request->type,
            'price' => $request->price,
            'services' => json_encode($servicesArray),
            'is_active' => $request->is_active ?? true,
        ]);

        return response()->json($package, 201);
    }

    // تحديث باقة
    public function update(Request $request, $id)
    {
        $package = Package::findOrFail($id);

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'type' => 'sometimes|in:wedding,birthday,corporate,concert,other',
            'price' => 'sometimes|numeric|min:0',
            'services' => 'sometimes|array',
            'services.*.service_id' => 'exists:services,id',
            'services.*.quantity' => 'integer|min:1',
            'is_active' => 'boolean'
        ]);

        if ($request->has('services')) {
            $servicesArray = [];
            foreach ($request->services as $item) {
                $servicesArray[$item['service_id']] = $item['quantity'];
            }
            $package->services = json_encode($servicesArray);
        }

        $package->fill($request->except('services'));
        $package->save();

        return response()->json($package);
    }

    // حذف باقة
    public function destroy($id)
    {
        $package = Package::findOrFail($id);
        $package->delete();
        return response()->json(['message' => 'Package deleted']);
    }

    // شراء الباقة (يقوم بإنشاء فعالية وحجز الخدمات المضمنة)
    public function purchase(Request $request, $id)
    {
        $package = Package::findOrFail($id);
        if (!$package->is_active) {
            return response()->json(['message' => 'هذه الباقة غير متاحة حالياً'], 400);
        }

        $user = auth()->user();
        if ($user->role !== 'organizer') {
            return response()->json(['message' => 'Only organizers can purchase packages'], 403);
        }

        // التحقق من الميزانية (إذا أردت مقارنة مع رصيد المحفظة أو ميزانية محددة)
        // يمكنك إضافة منطق التحقق من الرصيد هنا إذا كان لديك محفظة

        DB::beginTransaction();
        try {
            // 1. إنشاء فعالية جديدة
            $event = Event::create([
                'user_id' => $user->id,
                'title' => $package->name . ' - ' . now()->format('Y-m-d H:i'),
                'type' => $package->type,
                'budget' => $package->price,
                'event_date' => $request->event_date ?? now()->addDays(30),
                'location' => $request->location ?? 'دمشق',
                'guests_count' => $request->guests_count ?? 100,
                'status' => 'published'
            ]);

            // 2. فك تشفير الخدمات المضمنة
            $services = json_decode($package->services, true);
            if (!is_array($services)) {
                $services = [];
            }

            foreach ($services as $serviceId => $quantity) {
                $service = Service::find($serviceId);
                if ($service) {
                    // نحسب السعر الإجمالي حسب الكمية
                    $totalPrice = $service->price * $quantity;
                    $event->services()->attach($serviceId, [
                        'status' => 'pending',
                        'price_at_booking' => $totalPrice
                    ]);
                }
            }

            // 3. معالجة الدفع (يمكنك ربطها بالمحفظة أو الدفع اليدوي هنا)
            // مثلاً: خصم المبلغ من محفظة المنظم إذا كان الرصيد كافياً
            // وإلا، يمكن إرجاع رسالة تطلب شحن الرصيد.

            DB::commit();

            return response()->json([
                'message' => 'تم شراء الباقة بنجاح وإنشاء الفعالية',
                'event' => $event
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'فشلت عملية الشراء: ' . $e->getMessage()], 500);
        }
    }
}
