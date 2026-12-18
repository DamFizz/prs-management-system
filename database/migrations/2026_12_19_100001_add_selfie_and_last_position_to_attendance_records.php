<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clock-in selfie, and the last known position of each clocked-in person for the live map. Only
 * recorded while someone is clocked in to a running session — nothing before or after.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->foreignId('selfie_file_id')->nullable()->after('device_hash')->constrained('stored_files')->nullOnDelete();
            $table->decimal('last_lat', 10, 7)->nullable()->after('last_accuracy_m');
            $table->decimal('last_lng', 10, 7)->nullable()->after('last_lat');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('selfie_file_id');
            $table->dropColumn(['last_lat', 'last_lng']);
        });
    }
};
