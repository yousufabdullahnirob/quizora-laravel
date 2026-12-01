<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->text('question_text');
            $table->float('points')->default(1);
            $table->json('options');
            $table->text('model_answer')->nullable();
            $table->text('explanation')->nullable();
            // What it was written from: the uploaded file name and/or the topic.
            $table->string('source', 200);
            $table->boolean('is_sample')->default(false);
            $table->dateTime('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_suggestions');
    }
};
