<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_deliveries')) {
            return;
        }

        Schema::create('sms_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('provider', 32)->default('sailup');
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('status', 32)->index();
            $table->string('error_code', 64)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('delivery_updated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_deliveries');
    }
};
