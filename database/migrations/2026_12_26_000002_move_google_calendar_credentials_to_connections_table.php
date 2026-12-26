<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_calendar_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        DB::table('users')
            ->select(['id', 'google_calendar_access_token', 'google_calendar_refresh_token', 'google_calendar_expires_at'])
            ->whereNotNull('google_calendar_access_token')
            ->orderBy('id')
            ->chunkById(100, function ($users) {
                $now = now();
                DB::table('google_calendar_connections')->insert($users->map(fn ($user) => [
                    'user_id' => $user->id,
                    'access_token' => $user->google_calendar_access_token,
                    'refresh_token' => $user->google_calendar_refresh_token,
                    'expires_at' => $user->google_calendar_expires_at,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'google_calendar_access_token',
                'google_calendar_refresh_token',
                'google_calendar_expires_at',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('google_calendar_access_token')->nullable();
            $table->text('google_calendar_refresh_token')->nullable();
            $table->timestamp('google_calendar_expires_at')->nullable();
        });

        DB::table('google_calendar_connections')
            ->orderBy('id')
            ->chunkById(100, function ($connections) {
                foreach ($connections as $connection) {
                    DB::table('users')->where('id', $connection->user_id)->update([
                        'google_calendar_access_token' => $connection->access_token,
                        'google_calendar_refresh_token' => $connection->refresh_token,
                        'google_calendar_expires_at' => $connection->expires_at,
                    ]);
                }
            });

        Schema::dropIfExists('google_calendar_connections');
    }
};
