<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 6-digit email verification code (kept as a hash). It lives in the database, not the cache, because
        // online several copies of the app run at once and each has its own cache. The attempt counter is
        // what stops someone guessing all million codes.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email_code')->nullable()->after('email_verified_at');
            $table->timestamp('email_code_expires_at')->nullable()->after('email_code');
            $table->unsignedTinyInteger('email_code_attempts')->default(0)->after('email_code_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_code', 'email_code_expires_at', 'email_code_attempts']);
        });
    }
};
