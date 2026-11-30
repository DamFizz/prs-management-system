<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_m')->default(50);
            $table->unsignedInteger('max_accuracy_m')->default(50);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('venue')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('location_id')->constrained('attendance_locations');
            $table->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('active')->index();
            // Snapshot of the location + rules when the session started, so later edits don't rewrite history.
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_m');
            $table->unsignedInteger('max_accuracy_m');
            $table->unsignedInteger('absence_threshold_min');
            $table->unsignedInteger('heartbeat_interval_s');
            $table->unsignedInteger('signal_grace_min');
            $table->unsignedInteger('long_signal_loss_min');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('last_swept_at')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('state', 30)->default('present')->index();
            $table->timestamp('clock_in_at');
            $table->decimal('clock_in_lat', 10, 7);
            $table->decimal('clock_in_lng', 10, 7);
            $table->unsignedInteger('clock_in_accuracy_m');
            $table->unsignedInteger('clock_in_distance_m');
            $table->timestamp('clock_out_at')->nullable();
            $table->decimal('clock_out_lat', 10, 7)->nullable();
            $table->decimal('clock_out_lng', 10, 7)->nullable();
            $table->unsignedInteger('clock_out_accuracy_m')->nullable();
            $table->unsignedInteger('clock_out_distance_m')->nullable();
            $table->boolean('auto_clocked_out')->default(false);
            $table->timestamp('last_ping_at')->nullable();
            $table->timestamp('last_inside_at')->nullable();
            $table->unsignedInteger('last_distance_m')->nullable();
            $table->unsignedInteger('last_accuracy_m')->nullable();
            $table->timestamp('pending_outside_since')->nullable();
            $table->unsignedInteger('outside_seconds')->default(0);
            $table->unsignedInteger('unverified_seconds')->default(0);
            $table->timestamp('ponteng_flagged_at')->nullable();
            $table->string('device_hash', 64)->nullable()->index();
            $table->boolean('location_permission_lost')->default(false);
            $table->boolean('is_flagged')->default(false);
            $table->json('flag_reasons')->nullable();
            $table->timestamps();

            $table->unique(['session_id', 'user_id']);
        });

        Schema::create('location_pings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->timestamp('recorded_at')->index();
            $table->timestamp('received_at');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->string('zone', 20);
            $table->string('source', 20);
            $table->json('flags')->nullable();
        });

        Schema::create('absence_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('seconds')->default(0);
            $table->timestamps();

            $table->index(['record_id', 'ended_at']);
        });

        Schema::create('attendance_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->text('details')->nullable();
            $table->timestamp('detected_at');
            $table->unsignedInteger('absence_seconds')->default(0);
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('reviewer_level')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->unique(['record_id', 'type']);
        });

        Schema::create('roll_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->timestamp('deadline_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('roll_call_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roll_call_id')->constrained()->cascadeOnDelete();
            $table->foreignId('record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->string('result', 20)->default('no_response');
            $table->unsignedInteger('distance_m')->nullable();
            $table->timestamps();

            $table->unique(['roll_call_id', 'record_id']);
        });

        Schema::create('program_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('venue')->nullable();
            $table->string('person_in_charge')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['program_id', 'date', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_activities');
        Schema::dropIfExists('roll_call_responses');
        Schema::dropIfExists('roll_calls');
        Schema::dropIfExists('attendance_incidents');
        Schema::dropIfExists('absence_periods');
        Schema::dropIfExists('location_pings');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('attendance_locations');
    }
};
