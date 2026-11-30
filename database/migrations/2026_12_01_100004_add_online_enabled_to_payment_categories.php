<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online payment (ToyyibPay / Billplz) can be switched off per category, e.g. for cash-only items.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_categories', function (Blueprint $table) {
            $table->boolean('online_enabled')->default(true)->after('qr_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('payment_categories', fn (Blueprint $table) => $table->dropColumn('online_enabled'));
    }
};
