<?php

use App\Models\AttendanceLocation;
use App\Models\PaymentCategory;
use App\Models\Program;
use App\Models\User;
use App\Services\DataEraser;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting is now permanent. Anything that was only "soft" deleted before is erased for good,
 * then the deleted_at columns are dropped. A past session whose location is deleted keeps its
 * attendance records, so its location becomes optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->dropForeign(['location_id']);
        });

        Schema::table('attendance_sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('location_id')->nullable()->change();
            $table->foreign('location_id')->references('id')->on('attendance_locations')->nullOnDelete();
        });

        $eraser = app(DataEraser::class);

        foreach (DB::table('users')->whereNotNull('deleted_at')->pluck('id') as $id) {
            $eraser->deleteUser(User::findOrFail($id));
        }

        foreach (DB::table('payment_categories')->whereNotNull('deleted_at')->pluck('id') as $id) {
            $eraser->deleteCategory(PaymentCategory::findOrFail($id));
        }

        foreach (DB::table('programs')->whereNotNull('deleted_at')->pluck('id') as $id) {
            $eraser->deleteProgram(Program::findOrFail($id));
        }

        foreach (DB::table('attendance_locations')->whereNotNull('deleted_at')->pluck('id') as $id) {
            $eraser->deleteLocation(AttendanceLocation::findOrFail($id));
        }

        foreach (['users', 'payment_categories', 'programs', 'attendance_locations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'payment_categories', 'programs', 'attendance_locations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }
};
