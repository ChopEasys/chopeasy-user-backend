<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_discovery_locations', function (Blueprint $table) {
            $table->id();
            $table->string('state')->default('Lagos');
            $table->string('lga')->index();
            $table->string('ward')->nullable()->index();
            $table->string('name');
            $table->string('type')->default('neighbourhood');
            $table->text('aliases')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['state', 'lga', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_discovery_locations');
    }
};
