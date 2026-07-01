<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Coupon extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'discount_type',
        'discount_value',
        'min_order_amount',
        'expires_at',
        'usage_limit',
        'used_count',
        'is_active'
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'discount_value' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
    ];

    /**
     * التحقق إذا الكوبون صالح
     */
    public function isValid(float $orderAmount = 0): bool
    {
        // إذا مش فعال
        if (!$this->is_active) {
            return false;
        }

        // إذا منتهي
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        // إذا تجاوز limit الاستخدام
        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return false;
        }

        // إذا المبلغ أقل من الحد الأدنى
        if ($this->min_order_amount > 0 && $orderAmount < $this->min_order_amount) {
            return false;
        }

        return true;
    }

    /**
     * تطبيق الخصم
     */
    public function applyDiscount(float $amount): float
    {
        $discount = 0;

        if ($this->discount_type === 'percentage') {
            $discount = $amount * ($this->discount_value / 100);
        } elseif ($this->discount_type === 'fixed') {
            $discount = $this->discount_value;
        }

        // ما يتجاوز المبلغ الأصلي
        $discount = min($discount, $amount);

        return round($amount - $discount, 2);
    }

    /**
     * خصائص مفيدة
     */
    public function getDiscountAmountAttribute(): float
    {
        return $this->discount_value ?? 0;
    }

    public function getDiscountPercentageAttribute(): ?float
    {
        return $this->discount_type === 'percentage' ? $this->discount_value : null;
    }
}