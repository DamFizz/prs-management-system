<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A location can be the outline of the hall (its corners) instead of a circle, so a long hall
 * doesn't need a huge circle. radius_m then means the extra margin around the outline.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_locations', function (Blueprint $table) {
            $table->json('boundary')->nullable()->after('radius_m');
        });

        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->json('boundary')->nullable()->after('radius_m');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_locations', fn (Blueprint $table) => $table->dropColumn('boundary'));
        Schema::table('attendance_sessions', fn (Blueprint $table) => $table->dropColumn('boundary'));
    }
};
