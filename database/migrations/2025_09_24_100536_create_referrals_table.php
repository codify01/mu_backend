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
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id'); // The referred user
            $table->unsignedBigInteger('sponsor_id'); // The sponsor (who referred)
            $table->unsignedBigInteger('placement_id'); // The placement parent
            $table->enum('leg', ['left', 'right'])->nullable(); // Binary tree leg
            $table->integer('level')->default(1); // Level in the tree
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('sponsor_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('placement_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['sponsor_id']);
            $table->index(['placement_id']);
            $table->index(['placement_id', 'leg']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
