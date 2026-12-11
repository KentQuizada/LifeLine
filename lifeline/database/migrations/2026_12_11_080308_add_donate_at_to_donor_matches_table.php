<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When an accepted donor will go to the hospital, so the requester knows when blood is coming
        // (DEC-028). Null for declined, withdrawn-before-schedule and older accepted matches.
        Schema::table('donor_matches', function (Blueprint $table) {
            $table->dateTime('donate_at')->nullable()->after('responded_at');
        });
    }

    public function down(): void
    {
        Schema::table('donor_matches', function (Blueprint $table) {
            $table->dropColumn('donate_at');
        });
    }
};
