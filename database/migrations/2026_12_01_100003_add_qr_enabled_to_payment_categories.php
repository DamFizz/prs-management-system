<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The uploaded payment QR (pay by QR, then upload the receipt) can be switched off per category,
 * e.g. when only online payment should be used. The image is kept so it can be switched back on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_categories', function (Blueprint $table) {
            $table->boolean('qr_enabled')->default(true)->after('qr_file_id');
        });
    }

    public function down(): void
    {
        Schema::table('payment_categories', fn (Blueprint $table) => $table->dropColumn('qr_enabled'));
    }
};
