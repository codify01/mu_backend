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
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('password');

            // Wallet fields
            $table->decimal('e_wallet', 15, 2)->default(0.00);
            $table->decimal('purchased_wallet', 15, 2)->default(0.00);
            $table->decimal('earning_wallet', 15, 2)->default(0.00);
            $table->decimal('incentive_wallet', 15, 2)->default(0.00);
            $table->decimal('uniLevel_wallet', 15, 2)->default(0.00);
            $table->decimal('personal_pv', 20, 2)->default(0.00);
            $table->decimal('total_pv', 20, 2)->default(0.00);
            $table->decimal('last_paid_binary_pv', 20, 2)->default(0.00);
            $table->decimal('repurchase_pv', 20, 2)->default(0.00);


            // Contact details
            $table->string('mobile');
            $table->string('address1')->nullable();
            $table->string('address2')->nullable();
            $table->string('city');
            $table->string('state');
            $table->string('country');

            // Personal details
            $table->enum('gender', ['male', 'female']);
            $table->date('date_of_birth');

            // Plan and stockist
            $table->unsignedBigInteger('plan')->nullable();
            $table->integer('UniLevel')->min(0)->max(5)->default(0);
            $table->string('rank')->nullable();
              $table->unsignedInteger('left_pv_checkpoint')->default(0);
             $table->unsignedInteger('right_pv_checkpoint')->default(0);
            $table->unsignedBigInteger('stockist')->nullable();
            $table->string('stockist_plan')->nullable();
            // Security & transactions
            $table->string('pin')->default(1234);
            $table->decimal('total_credit', 20, 2)->default(0.00);
            $table->decimal('total_debit', 20, 2)->default(0.00);

            // Bank details
            $table->string('bank_name')->nullable();
            $table->string('account_name')->nullable();
            $table->string('account_number')->nullable();

            // Reset token
            $table->string('reset_token')->nullable();
            $table->dateTime('reset_expires_at')->nullable();

            // Roles and permissions
            $table->enum('role', ['user', 'admin'])->default('user');
            $table->boolean('is_admin')->default(false);
            // Status
            $table->boolean('enabled')->default(false);
            $table->boolean('stockist_enabled')->default(false);
            $table->decimal('stockist_balance', 20, 2)->default(0.00);
            $table->string('stockist_location')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
