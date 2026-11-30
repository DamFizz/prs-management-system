<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each person chooses which kinds of notification reach their Telegram.
        Schema::table('telegram_links', function (Blueprint $table) {
            $table->json('muted_topics')->nullable()->after('telegram_username');
        });

        // Shopee-style options (e.g. sleeve type + size with add-on prices) and quantity.
        Schema::table('payment_categories', function (Blueprint $table) {
            $table->json('options')->nullable()->after('amount');
            $table->boolean('allow_quantity')->default(false)->after('options');
        });

        Schema::table('payment_submissions', function (Blueprint $table) {
            $table->json('items')->nullable()->after('amount');
        });

        // Telegram now reaches everyone who connects it, so send people their own updates there.
        DB::table('notification_settings')
            ->where('channel', 'telegram')
            ->whereIn('event_key', ['payment.status_for_payer', 'attendance.ponteng', 'attendance.session_started', 'attendance.roll_call'])
            ->update(['enabled' => true]);

        // Indoors many phones report ±60–90 m, which a ±50 m limit refused outright. Raise the
        // accepted GPS error to 100 m for existing locations and the running session.
        DB::table('attendance_locations')->where('max_accuracy_m', '<', 100)->update(['max_accuracy_m' => 100]);
        DB::table('attendance_sessions')->where('status', 'active')->where('max_accuracy_m', '<', 100)->update(['max_accuracy_m' => 100]);
        $saved = DB::table('settings')->where('key', 'attendance.max_accuracy_m')->value('value');
        if ($saved !== null && (int) $saved < 100) {
            DB::table('settings')->where('key', 'attendance.max_accuracy_m')->update(['value' => '100']);
        }

        Cache::forget('prs.notification-settings');
        Cache::forget('prs.settings');
    }

    public function down(): void
    {
        Schema::table('payment_submissions', fn (Blueprint $table) => $table->dropColumn('items'));
        Schema::table('payment_categories', fn (Blueprint $table) => $table->dropColumn(['options', 'allow_quantity']));
        Schema::table('telegram_links', fn (Blueprint $table) => $table->dropColumn('muted_topics'));
    }
};
