<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // إزالة الـ foreign key
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['booking_id']);
        });

        // تعديل العمود لـ nullable
        DB::statement('ALTER TABLE `payments` MODIFY `booking_id` BIGINT UNSIGNED NULL');

        // إعادة إضافة الـ foreign key
        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('booking_id')->references('id')->on('event_service')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['booking_id']);
        });

        DB::statement('ALTER TABLE `payments` MODIFY `booking_id` BIGINT UNSIGNED NOT NULL');

        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('booking_id')->references('id')->on('event_service')->onDelete('cascade');
        });
    }
};