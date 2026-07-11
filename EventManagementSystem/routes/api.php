<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\GuestController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\PackageController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

/*
| API Routes
*/

// ==================== Routes عامة (بدون توكن) ====================
Route::get('/events/promoted', [EventController::class, 'promotedEvents']);
Route::get('/events/public', [EventController::class, 'indexPublic']);
Route::get('/services/public', [ServiceController::class, 'indexPublic']);
Route::get('/services/{service}/ratings', [RatingController::class, 'index']);
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);

// ==================== Routes محمية (تحتاج توكن) ====================
Route::middleware('auth:sanctum')->group(function () {

    // -------------------- Auth --------------------
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // -------------------- إدارة الحساب --------------------
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::put('/update-profile', [AuthController::class, 'updateProfile']);
    Route::post('/update-profile-image', [AuthController::class, 'updateProfileImage']);
    Route::delete('/delete-account', [AuthController::class, 'deleteAccount']);

    // -------------------- إعدادات المستخدم --------------------
    Route::prefix('settings')->group(function () {
        Route::get('/', [SettingController::class, 'getSettings']);
        Route::put('/language', [SettingController::class, 'setLanguage']);
        Route::put('/theme', [SettingController::class, 'setTheme']);
    });

    // -------------------- المحفظة (جديد) --------------------
    Route::prefix('wallet')->group(function () {
        Route::get('/', [PaymentController::class, 'getWallet']);
        Route::get('/transactions', [PaymentController::class, 'getTransactions']);
    });

    // -------------------- قوالب جاهزة للفعاليات --------------------
    Route::get('/event-templates', [EventController::class, 'getTemplates']);
    Route::get('/event-templates/{id}/apply', [EventController::class, 'applyTemplate']);

    // -------------------- باقات ثابتة (Packages) --------------------
    Route::apiResource('packages', PackageController::class);
    Route::post('/packages/{id}/purchase', [PackageController::class, 'purchase']);

    // -------------------- إدارة الضيوف (للمنظم فقط) --------------------
    Route::prefix('events/{event}/guests')->middleware('role:organizer,admin')->group(function () {
        Route::get('/', [GuestController::class, 'index']);
        Route::post('/', [GuestController::class, 'store']);
        Route::put('/{guest}/status', [GuestController::class, 'updateStatus']);
        Route::delete('/{guest}', [GuestController::class, 'destroy']);
        Route::get('/stats', [GuestController::class, 'stats']);
    });

    // -------------------- أدوات مساعدة --------------------
    Route::post('/budget-calculator', [EventController::class, 'budgetCalculator']);
    Route::post('/services/compare', [ServiceController::class, 'compare']);

    // -------------------- إحصائيات --------------------
    Route::get('/provider/stats', [ServiceController::class, 'providerStats']);
    Route::get('/organizer/stats', [EventController::class, 'organizerStats']);

    // -------------------- إشعارات المستخدم --------------------
    Route::get('/notifications', function () {
        return auth()->user()->notifications;
    });
    Route::delete('/notifications/{id}', function ($id) {
        auth()->user()->notifications()->where('id', $id)->delete();
        return response()->json(['message' => 'Notification deleted']);
    });

    // -------------------- فعاليات المستخدم (للمنظم والأدمن) --------------------
    Route::prefix('events')->middleware('role:organizer,admin')->group(function () {
        Route::get('/', [EventController::class, 'index']);
        Route::post('/', [EventController::class, 'store']);
        Route::get('/{id}', [EventController::class, 'show']);
        Route::put('/{id}', [EventController::class, 'update']);
        Route::delete('/{id}', [EventController::class, 'destroy']);
    });

    // -------------------- عرض تفاصيل الخدمة (لأي مستخدم مسجل) --------------------
    Route::get('/services/{id}', [ServiceController::class, 'show']);

    // -------------------- خدمات المزودين (للمزود والأدمن) --------------------
    Route::prefix('services')->middleware('role:provider,admin')->group(function () {
        Route::get('/', [ServiceController::class, 'index']);
        Route::post('/', [ServiceController::class, 'store']);
        Route::put('/{id}', [ServiceController::class, 'update']);
        Route::delete('/{id}', [ServiceController::class, 'destroy']);

        // معرض صور الخدمة
        Route::prefix('{id}/images')->group(function () {
            Route::post('/', [ServiceController::class, 'uploadImage']);
            Route::get('/', [ServiceController::class, 'getImages']);
            Route::delete('/{image}', [ServiceController::class, 'deleteImage']);
            Route::put('/{image}/primary', [ServiceController::class, 'setPrimaryImage']);
        });

        // تقويم توفر الخدمة
        Route::post('/{id}/availability', [ServiceController::class, 'setAvailability']);
        Route::get('/{id}/availability', [ServiceController::class, 'getAvailability']);
    });

    // -------------------- حجوزات المنظمين --------------------
    Route::prefix('events')->middleware('role:organizer,admin')->group(function () {
        Route::post('/{event}/services/{service}', [BookingController::class, 'book']);
        Route::get('/{event}/bookings', [BookingController::class, 'eventBookings']);
    });

    Route::delete('/bookings/{booking}/cancel', [BookingController::class, 'cancelBooking'])
        ->middleware('role:organizer,admin');

    // -------------------- تحديث حالة الحجز (للمزود أو الأدمن) --------------------
    Route::put('/bookings/{booking}/status', [BookingController::class, 'updateStatus']);

    // -------------------- تقييمات --------------------
    Route::middleware('role:organizer,admin')->group(function () {
        Route::post('/services/{service}/rate', [RatingController::class, 'store']);
        Route::post('/events/{event}/rate', [RatingController::class, 'rateEvent']);
    });

    // جلب تقييمات خدمة (عام — بدون توكن)
    Route::get('/services/{service}/ratings', [RatingController::class, 'index']);

    // جلب تقييماتي (محمي)
    Route::middleware('auth:sanctum')->get('/my-ratings', [RatingController::class, 'myRatings']);

    // -------------------- المفضلة --------------------
    Route::prefix('favorites')->group(function () {
        Route::get('/', [FavoriteController::class, 'index']);
        Route::post('/{service}/toggle', [FavoriteController::class, 'toggle']);
        Route::get('/{service}/check', [FavoriteController::class, 'check']);
        Route::get('/stats', [FavoriteController::class, 'stats']);
    });

    // -------------------- نظام الرسائل --------------------
    Route::prefix('messages')->group(function () {
        Route::get('/conversations', [MessageController::class, 'conversations']);
        Route::post('/conversations/{service}/start', [MessageController::class, 'startConversation']);
        Route::get('/conversations/{conversation}/messages', [MessageController::class, 'messages']);
        Route::post('/conversations/{conversation}/send', [MessageController::class, 'sendMessage']);
        Route::put('/messages/{message}/read', [MessageController::class, 'markAsRead']);
        Route::post('/conversations/{conversation}/send-image', [MessageController::class, 'sendImage']);
    });

    // -------------------- الدفع --------------------
    Route::prefix('payments')->group(function () {
        Route::post('/create-intent', [PaymentController::class, 'createPaymentIntent']);
        Route::post('/confirm', [PaymentController::class, 'confirmPayment']);
    });

    // -------------------- التحقق من صحة الكوبون --------------------
    Route::post('/validate-coupon', [CouponController::class, 'validateCoupon']);

    // -------------------- Routes خاصة بالمزود --------------------
    Route::prefix('provider')->middleware('role:provider,admin')->group(function () {
        Route::get('/bookings', [BookingController::class, 'providerBookings']);
        Route::get('/bookings/{id}', [BookingController::class, 'providerBookingDetails']);
    });

    // -------------------- لوحة تحكم الأدمن --------------------
    Route::prefix('admin')->middleware('role:admin')->group(function () {
        
        // ✅ جديد: شحن محفظة منظم
        Route::post('/wallet/deposit', [PaymentController::class, 'depositToWallet']);

        // إدارة المستخدمين
        Route::prefix('users')->group(function () {
            Route::get('/', [AdminController::class, 'index']);
            Route::get('/{id}', [AdminController::class, 'showUser']);
            Route::put('/{id}/role', [AdminController::class, 'updateRole']);
            Route::delete('/{id}', [AdminController::class, 'destroyUser']);
            Route::put('/{id}/ban', [AdminController::class, 'banUser']);
            Route::put('/{id}/unban', [AdminController::class, 'unbanUser']);
        });

        // إدارة الكوبونات
        Route::apiResource('coupons', CouponController::class);

        // إدارة الفعاليات
        Route::prefix('events')->group(function () {
            Route::get('/', [AdminController::class, 'allEvents']);
            Route::get('/{id}', [AdminController::class, 'showEvent']);
            Route::delete('/{id}', [AdminController::class, 'destroyEvent']);
        });

        // إدارة الخدمات
        Route::prefix('services')->group(function () {
            Route::get('/', [AdminController::class, 'allServices']);
            Route::get('/{id}', [AdminController::class, 'showService']);
            Route::delete('/{id}', [AdminController::class, 'destroyService']);
        });

        // إدارة الحجوزات
        Route::prefix('bookings')->group(function () {
            Route::get('/', [AdminController::class, 'allBookings']);
            Route::delete('/{id}', [AdminController::class, 'destroyBooking']);
            Route::delete('/{id}/cancel-with-reason', [AdminController::class, 'cancelBookingByAdmin']);
        });

        // إحصائيات
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
    });
});

// كوبونات متاحة للجميع
Route::middleware('auth:sanctum')->get('/coupons/available', [CouponController::class, 'availableCoupons']);
