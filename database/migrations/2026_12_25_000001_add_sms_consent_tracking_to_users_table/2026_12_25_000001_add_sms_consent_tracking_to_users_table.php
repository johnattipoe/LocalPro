<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'sms_consent_at')) {
                $table->timestamp('sms_consent_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'sms_consent_source')) {
                $table->string('sms_consent_source', 32)->nullable();
            }
            if (! Schema::hasColumn('users', 'sms_notifications_enabled')) {
                $table->boolean('sms_notifications_enabled')->default(false);
            } else {
                $table->boolean('sms_notifications_enabled')->default(false)->change();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (Schema::hasColumn('users', 'sms_notifications_enabled')) {
            DB::table('users')->update(['sms_notifications_enabled' => false]);
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('sms_notifications_enabled')->default(false)->change();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            foreach (['sms_consent_at', 'sms_consent_source'] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
