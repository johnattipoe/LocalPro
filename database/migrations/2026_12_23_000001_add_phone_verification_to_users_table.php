<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'phone_verification_required')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('phone_verification_required')->default(false);
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('phone', 'users_phone_unique');
            });
        }

        if (! Schema::hasTable('phone_verification_challenges')) {
            Schema::create('phone_verification_challenges', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('purpose', 24);
                $table->string('phone', 20);
                $table->string('code_hash');
                $table->string('token_hash');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->unsignedSmallInteger('sends')->default(1);
                $table->timestamp('expires_at');
                $table->timestamp('last_sent_at');
                $table->timestamps();
                $table->index(['user_id', 'purpose']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_verification_challenges');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'phone')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_phone_unique');
            });
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'phone_verification_required')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('phone_verification_required');
            });
        }
    }
};
