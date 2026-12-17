<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('provider_profiles')) {
            return;
        }

        Schema::table('provider_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('provider_profiles', 'availability')) {
                $table->json('availability')->nullable();
            }
            if (! Schema::hasColumn('provider_profiles', 'profile_photo_path')) {
                $table->string('profile_photo_path')->nullable();
            }
            if (! Schema::hasColumn('provider_profiles', 'profile_photo_disk')) {
                $table->string('profile_photo_disk')->nullable();
            }
            if (! Schema::hasColumn('provider_profiles', 'accepting_requests')) {
                $table->boolean('accepting_requests')->default(true);
            }
            if (! Schema::hasColumn('provider_profiles', 'location_address')) {
                $table->string('location_address')->nullable();
            }
            if (! Schema::hasColumn('provider_profiles', 'location_latitude')) {
                $table->decimal('location_latitude', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('provider_profiles', 'location_longitude')) {
                $table->decimal('location_longitude', 10, 7)->nullable();
            }
            if (! Schema::hasColumn('provider_profiles', 'service_mode')) {
                $table->string('service_mode', 32)->default('both');
            }
            if (! Schema::hasColumn('provider_profiles', 'response_time_hours')) {
                $table->unsignedSmallInteger('response_time_hours')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Keep these compatibility columns in place to avoid removing provider data.
    }
};