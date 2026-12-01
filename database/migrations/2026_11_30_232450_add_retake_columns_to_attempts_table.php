<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attempts', function (Blueprint $table): void {
            // On a cancelled attempt: when the student asked for a new chance, and until when a granted one is open.
            $table->dateTime('retake_requested_at')->nullable();
            $table->dateTime('retake_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attempts', function (Blueprint $table): void {
            $table->dropColumn(['retake_requested_at', 'retake_until']);
        });
    }
};
