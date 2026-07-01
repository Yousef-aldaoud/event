<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\Service;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    // إضافة أو إزالة من المفضلة
    public function toggle($serviceId)
    {
        $service = Service::findOrFail($serviceId);

        $favorite = Favorite::where('user_id', auth()->id())
            ->where('service_id', $serviceId)
            ->first();

        if ($favorite) {
            $favorite->delete();
            return response()->json([
                'favorited' => false,
                'message' => 'Removed from favorites'
            ]);
        } else {
            Favorite::create([
                'user_id' => auth()->id(),
                'service_id' => $serviceId
            ]);
            return response()->json([
                'favorited' => true,
                'message' => 'Added to favorites'
            ]);
        }
    }

    // جلب قائمة المفضلة للمستخدم الحالي
    public function index()
    {
        $favorites = Favorite::where('user_id', auth()->id())
            ->with('service')
            ->get()
            ->pluck('service');

        return response()->json($favorites);
    }

    // التحقق إذا كانت خدمة معينة في المفضلة
    public function check($serviceId)
    {
        $isFavorited = Favorite::where('user_id', auth()->id())
            ->where('service_id', $serviceId)
            ->exists();

        return response()->json([
            'service_id' => $serviceId,
            'is_favorited' => $isFavorited
        ]);
    }

    // إحصائيات المفضلة
    public function stats()
    {
        $count = Favorite::where('user_id', auth()->id())->count();

        return response()->json([
            'total_favorites' => $count
        ]);
    }
}
