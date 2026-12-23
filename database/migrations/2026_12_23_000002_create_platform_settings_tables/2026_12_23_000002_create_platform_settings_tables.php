<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('platform_settings')) {
            Schema::create('platform_settings', function (Blueprint $table) {
                $table->string('key', 100)->primary();
                $table->text('value');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('admin_setting_changes')) {
            Schema::create('admin_setting_changes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('setting_key', 100);
                $table->text('old_value')->nullable();
                $table->text('new_value');
                $table->timestamps();
                $table->index(['setting_key', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_setting_changes');
        Schema::dropIfExists('platform_settings');
    }
};
