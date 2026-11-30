<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who should pay a category and how much they have paid — imported from the finance team's
     * own lists (e.g. a WhatsApp list), including people who don't have a PRS account.
     */
    public function up(): void
    {
        Schema::create('payment_roster', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('payment_categories')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('name_key');
            $table->string('group_name')->nullable();
            $table->decimal('amount_paid', 10, 2)->default(0);
            $table->string('status', 20)->default('unpaid');
            $table->string('note')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['category_id', 'name_key']);
            $table->index(['category_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_roster');
    }
};
