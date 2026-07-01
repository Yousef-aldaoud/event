<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserSetting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    // جلب إعدادات المستخدم
    public function getSettings()
    {
        $user = auth()->user();
        $settings = $user->setting;

        if (!$settings) {
            $settings = UserSetting::create([
                'user_id' => $user->id,
                'language' => 'ar',
                'theme' => 'light'
            ]);
        }

        return response()->json($settings);
    }

    // تغيير اللغة
    public function setLanguage(Request $request)
    {
        $request->validate([
            'language' => 'required|in:ar,en,fr'
        ]);

        $user = auth()->user();
        $settings = $user->setting;

        if (!$settings) {
            $settings = UserSetting::create([
                'user_id' => $user->id,
                'language' => $request->language,
                'theme' => 'light'
            ]);
        } else {
            $settings->update(['language' => $request->language]);
        }

        return response()->json([
            'message' => 'Language updated successfully',
            'language' => $request->language
        ]);
    }

    // تغيير السمة (الوضع المظلم/الفاتح)
    public function setTheme(Request $request)
    {
        $request->validate([
            'theme' => 'required|in:light,dark'
        ]);

        $user = auth()->user();
        $settings = $user->setting;

        if (!$settings) {
            $settings = UserSetting::create([
                'user_id' => $user->id,
                'language' => 'ar',
                'theme' => $request->theme
            ]);
        } else {
            $settings->update(['theme' => $request->theme]);
        }

        return response()->json([
            'message' => 'Theme updated successfully',
            'theme' => $request->theme
        ]);
    }
}
