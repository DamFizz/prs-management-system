<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An online (Billplz) payment that has been started but maybe not finished yet.
        Schema::create('payment_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('payment_categories')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->json('items')->nullable();
            $table->string('gateway', 20)->default('billplz');
            $table->string('bill_id', 40)->nullable()->unique();
            $table->string('bill_url')->nullable();
            $table->string('status', 20)->default('open'); // open, paid
            $table->foreignId('submission_id')->nullable()->constrained('payment_submissions')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'category_id', 'status']);
        });

        Schema::table('payment_submissions', function (Blueprint $table) {
            $table->string('method', 20)->default('receipt')->after('reference');
            $table->foreignId('receipt_file_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('payment_submissions', fn (Blueprint $table) => $table->dropColumn('method'));
        Schema::dropIfExists('payment_checkouts');
    }
};
