<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('email', 150)->unique();
            $table->string('password');
            $table->string('role', 10)->default('student')->index(); // admin | teacher | student
            $table->string('avatar')->nullable();
            $table->string('bio', 500)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('institution', 150)->nullable();
            $table->string('department', 100)->nullable();
            $table->string('roll_no', 50)->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->string('reset_otp')->nullable(); // hashed
            $table->dateTime('reset_expires')->nullable();
            $table->dateTime('last_login')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
