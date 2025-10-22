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
         Schema::create('transactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')

                ->constrained()
                ->cascadeOnDelete();

            // e.g. 'credit' | 'debit' | 'transfer' etc. (string so you stay flexible)
            $table->string('transaction_type', 50)->index();
             $table->string('stockist_id')->nullable();
            $table->decimal('amount', 15, 2);

            $table->string('ref_no')->unique();
            $table->string('proof_of_payment')->nullable
            ();
            $table->enum('status', ['pending', 'success', 'failed','pending_manual','declined'])
                ->default('pending')
                ->index();

            $table->timestamps();
        });
    }
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};