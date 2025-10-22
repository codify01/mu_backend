<?php


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRegistrationSessionsTable extends Migration
{
    public function up()
    {
        Schema::create('registration_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_id')->unique();
            $table->json('data');
            $table->integer('current_step')->default(1);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('registration_sessions');
    }
}
