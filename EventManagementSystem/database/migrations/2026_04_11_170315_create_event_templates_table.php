<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('event_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->string('title_prefix');
            $table->decimal('suggested_budget', 10, 2);
            $table->string('suggested_location');
            $table->integer('suggested_guests');
            $table->json('suggested_services');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('event_templates');
    }
};
