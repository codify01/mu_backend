<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')
            ->constrained('transactions')
            ->cascadeOnDelete();
            $table->foreignId('referral_id')
                ->constrained('referrals')
                ->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('delivery_status')->default('pending');
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('registrations');
    }
};