<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_service', function (Blueprint $table) {
            // ✅ تأكد إذا العمود مش موجود قبل إضافته
            if (!Schema::hasColumn('event_service', 'payment_status')) {
                $table->enum('payment_status', ['pending', 'paid', 'failed'])
                      ->default('pending')
                      ->after('price_at_booking');
            }
        });
    }

    public function down(): void
    {
        Schema::table('event_service', function (Blueprint $table) {
            if (Schema::hasColumn('event_service', 'payment_status')) {
                $table->dropColumn('payment_status');
            }
        });
    }
};