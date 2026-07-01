<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Stripe;
use Stripe\PaymentIntent;

class PaymentController extends Controller
{
   public function __construct()
    {
        Stripe::setApiKey(env('STRIPE_SECRET'));
    }

    // ✅ المعدل: جلب بيانات المحفظة من جدول payments
    public function getWallet()
    {
        $user = auth()->user();
        
        // ✅ حساب إجمالي الشحنات من جدول payments
        $totalDeposits = Payment::where('user_id', $user->id)
            ->where('payment_method', 'wallet_deposit')
            ->where('status', 'paid')
            ->sum('amount') ?? 0;
        
        // ✅ حساب إجمالي المصروفات
        $totalSpent = Payment::where('user_id', $user->id)
            ->where('status', 'paid')
            ->where(function($query) {
                $query->where('payment_method', 'wallet')
                      ->orWhere('payment_method', 'cash')
                      ->orWhere('payment_method', 'stripe');
            })
            ->sum('amount') ?? 0;

        // ✅ الرصيد = الشحنات - المصروفات
        $walletBalance = max(0, $totalDeposits - $totalSpent);

        return response()->json([
            'wallet_balance' => $walletBalance,
            'currency' => 'USD',
            'total_spent' => $totalSpent,
            'total_deposits' => $totalDeposits,
            'net_balance' => $walletBalance,
        ]);
    }
    // ✅ جديد: جلب سجل المعاملات
    public function getTransactions(Request $request)
    {
        $user = auth()->user();
        
        $transactions = Payment::where('user_id', $user->id)
            ->with(['booking' => function($query) {
                $query->with(['event', 'service']);
            }])
            ->orderBy('created_at', 'desc')
            ->paginate($request->per_page ?? 20);

        return response()->json([
            'data' => $transactions->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                    'payment_method' => $payment->payment_method,
                    'status' => $payment->status,
                    'transaction_id' => $payment->transaction_id,
                    'booking_id' => $payment->booking_id,
                    'event_title' => $payment->booking->event->title ?? null,
                    'service_name' => $payment->booking->service->name ?? null,
                    'created_at' => $payment->created_at,
                    'updated_at' => $payment->updated_at,
                ];
            }),
            'pagination' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
            ]
        ]);
    }

    // ✅ جديد: شحن المحفظة (للأدمن فقط)
    public function depositToWallet(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'amount' => 'required|numeric|min:1',
            'notes' => 'nullable|string'
        ]);

        $user = \App\Models\User::findOrFail($request->user_id);
        
        DB::beginTransaction();
        try {
            // إضافة للرصيد
            $previousBalance = $user->wallet_balance;
            $user->wallet_balance += $request->amount;
            $user->save();

            // تسجيل العملية
            $payment = Payment::create([
                'user_id' => $user->id,
                'booking_id' => null,
                'amount' => $request->amount,
                'currency' => 'USD',
                'payment_method' => 'wallet_deposit',
                'status' => 'paid',
                'transaction_id' => 'DEPOSIT_' . time(),
                'payment_details' => json_encode([
                    'deposited_by' => auth()->id(),
                    'notes' => $request->notes,
                    'previous_balance' => $user->wallet_balance - $request->amount,
                    'new_balance' => $user->wallet_balance,
                ])
            ]);

            DB::commit();

            return response()->json([
                'message' => 'تم شحن المحفظة بنجاح',
                'user_id' => $user->id,
                'amount' => $request->amount,
                'new_balance' => $user->wallet_balance,
                'payment_id' => $payment->id,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'فشلت عملية الشحن: ' . $e->getMessage()
            ], 500);
        }
    }

    public function createPaymentIntent(Request $request)
    {
        $request->validate([
            'booking_id' => 'required|exists:event_service,id',
            'payment_method' => 'required|in:stripe,wallet,cash',
            'coupon_code' => 'nullable|string|exists:coupons,code'
        ]);

        $booking = Booking::find($request->booking_id);
        if (!$booking) {
            return response()->json(['message' => 'Booking not found'], 404);
        }

        $event = $booking->event;
        $service = $booking->service;
        if (!$event || !$service) {
            return response()->json(['message' => 'Event or Service not found'], 404);
        }

        $originalAmount = $service->price;
        $discountedAmount = $originalAmount;
        $coupon = null;

        if ($request->coupon_code) {
            $coupon = Coupon::where('code', $request->coupon_code)->first();
            if ($coupon && $coupon->isValid($originalAmount)) {
                $discountedAmount = $coupon->applyDiscount($originalAmount);
                $coupon->increment('used_count');
            } else {
                return response()->json(['message' => 'Invalid or expired coupon'], 400);
            }
        }

        $paymentMethod = $request->payment_method;

        // WALLET
        if ($paymentMethod === 'wallet') {
            $user = auth()->user();
            
            if ($user->wallet_balance < $discountedAmount) {
                return response()->json([
                    'message' => 'Insufficient wallet balance',
                    'required' => $discountedAmount,
                    'available' => $user->wallet_balance
                ], 400);
            }

            $user->wallet_balance -= $discountedAmount;
            $user->save();

            $payment = Payment::create([
                'booking_id' => $request->booking_id,
                'user_id' => auth()->id(),
                'amount' => $discountedAmount,
                'currency' => 'USD',
                'payment_method' => 'wallet',
                'status' => 'paid',
                'transaction_id' => 'WALLET_' . time(),
                'payment_details' => json_encode([
                    'original_amount' => $originalAmount,
                    'coupon_code' => $coupon ? $coupon->code : null,
                ])
            ]);

            DB::table('event_service')->where('id', $request->booking_id)->update([
                'payment_status' => 'paid',
                'status' => 'confirmed'
            ]);

            return response()->json([
                'payment_id' => $payment->id,
                'status' => 'paid',
                'original_amount' => $originalAmount,
                'discounted_amount' => $discountedAmount,
                'payment_method' => 'wallet',
                'message' => 'Payment completed successfully via wallet'
            ]);
        }

        // CASH
        if ($paymentMethod === 'cash') {
            $payment = Payment::create([
                'booking_id' => $request->booking_id,
                'user_id' => auth()->id(),
                'amount' => $discountedAmount,
                'currency' => 'USD',
                'payment_method' => 'cash',
                'status' => 'pending',
                'transaction_id' => 'CASH_' . time(),
                'payment_details' => json_encode([
                    'original_amount' => $originalAmount,
                    'coupon_code' => $coupon ? $coupon->code : null,
                ])
            ]);

            DB::table('event_service')->where('id', $request->booking_id)->update([
                'payment_status' => 'pending',
                'status' => 'confirmed'
            ]);

            return response()->json([
                'payment_id' => $payment->id,
                'status' => 'pending',
                'original_amount' => $originalAmount,
                'discounted_amount' => $discountedAmount,
                'payment_method' => 'cash',
                'message' => 'Cash payment recorded. Please pay at the venue.'
            ]);
        }

        // STRIPE
        if ($paymentMethod === 'stripe') {
            try {
                $stripeKey = env('STRIPE_SECRET');
                if (empty($stripeKey) || $stripeKey === 'sk_test_xxxx') {
                    return response()->json([
                        'message' => 'Stripe not configured. Please use wallet or cash.',
                        'available_methods' => ['wallet', 'cash']
                    ], 400);
                }

                Stripe::setApiKey($stripeKey);

                $paymentIntent = PaymentIntent::create([
                    'amount' => $discountedAmount * 100,
                    'currency' => 'usd',
                    'metadata' => [
                        'booking_id' => $request->booking_id,
                        'event_id' => $event->id,
                        'service_id' => $service->id,
                        'user_id' => auth()->id(),
                        'coupon_code' => $coupon ? $coupon->code : null
                    ],
                ]);

                $payment = Payment::create([
                    'booking_id' => $request->booking_id,
                    'user_id' => auth()->id(),
                    'amount' => $discountedAmount,
                    'currency' => 'USD',
                    'payment_method' => 'stripe',
                    'status' => 'pending',
                    'transaction_id' => $paymentIntent->id,
                    'payment_details' => json_encode([
                        'client_secret' => $paymentIntent->client_secret,
                        'original_amount' => $originalAmount,
                        'coupon_code' => $coupon ? $coupon->code : null,
                    ])
                ]);

                return response()->json([
                    'client_secret' => $paymentIntent->client_secret,
                    'payment_id' => $payment->id,
                    'original_amount' => $originalAmount,
                    'discounted_amount' => $discountedAmount,
                    'requires_action' => $paymentIntent->status === 'requires_action',
                    'coupon_applied' => $coupon ? $coupon->code : null
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'message' => 'Stripe payment failed. Please use wallet or cash.',
                    'error' => $e->getMessage()
                ], 400);
            }
        }

        return response()->json(['message' => 'Invalid payment method'], 400);
    }

    public function confirmPayment(Request $request)
    {
        $request->validate([
            'payment_id' => 'required|exists:payments,id',
            'transaction_id' => 'nullable|string'
        ]);

        $payment = Payment::find($request->payment_id);
        if ($payment->status === 'paid') {
            return response()->json(['message' => 'Payment already confirmed'], 400);
        }

        $payment->status = 'paid';
        if ($request->transaction_id) {
            $payment->transaction_id = $request->transaction_id;
        }
        $payment->save();

        DB::table('event_service')->where('id', $payment->booking_id)->update([
            'payment_status' => 'paid'
        ]);

        return response()->json(['message' => 'Payment confirmed successfully']);
    }
}