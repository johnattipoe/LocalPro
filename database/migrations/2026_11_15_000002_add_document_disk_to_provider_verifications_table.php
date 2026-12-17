<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('provider_verifications') && ! Schema::hasColumn('provider_verifications', 'document_disk')) {
            Schema::table('provider_verifications', function (Blueprint $table) {
                $table->string('document_disk')->nullable()->after('document_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('provider_verifications') && Schema::hasColumn('provider_verifications', 'document_disk')) {
            Schema::table('provider_verifications', fn (Blueprint $table) => $table->dropColumn('document_disk'));
        }
    }
};
