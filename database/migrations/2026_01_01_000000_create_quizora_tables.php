<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('subject', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('join_code', 12)->unique();
            $table->string('color', 20)->default('violet');
            $table->timestamps();
        });

        Schema::create('class_members', function (Blueprint $table) {
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('joined_at')->useCurrent();
            $table->primary(['class_id', 'student_id']);
        });

        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->unsignedInteger('time_limit_minutes')->nullable();
            $table->dateTime('start_time')->nullable()->index();
            $table->dateTime('end_time')->nullable()->index();
            $table->boolean('allow_late')->default(false);
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
            $table->unsignedInteger('max_attempts')->default(1); // 0 = unlimited
            $table->decimal('negative_marking', 4, 2)->default(0);
            $table->unsignedInteger('pass_percent')->default(40);
            $table->string('show_results', 20)->default('immediately');
            $table->boolean('results_published')->default(false);
            $table->boolean('results_notified')->default(false);
            $table->string('status', 10)->default('draft')->index(); // draft | published | closed
            $table->boolean('live_notified')->default(false);
            $table->boolean('reminder_60_sent')->default(false);
            $table->boolean('reminder_10_sent')->default(false);
            $table->boolean('deadline_reminder_sent')->default(false);
            $table->timestamps();
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // mcq | multi | truefalse | short
            $table->text('question_text');
            $table->decimal('points', 6, 2)->default(1);
            $table->integer('order_index')->default(0);
            $table->text('model_answer')->nullable();
            $table->text('explanation')->nullable();
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('option_text', 500);
            $table->boolean('is_correct')->default(false);
            $table->integer('order_index')->default(0);
        });

        Schema::create('attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->text('question_order')->nullable();
            $table->text('option_order')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('deadline_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->decimal('score', 7, 2)->nullable();
            $table->decimal('max_score', 7, 2)->nullable();
            $table->boolean('needs_grading')->default(false);
            $table->string('status', 12)->default('in_progress')->index(); // in_progress | submitted | cancelled
            $table->string('cancel_reason', 30)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('exam_token', 40)->nullable();
            $table->boolean('is_late')->default(false);
            $table->boolean('auto_submitted')->default(false);
            $table->unsignedInteger('tab_switches')->default(0);
            // One row per attempt number, so a double click can never create two attempts.
            $table->unique(['quiz_id', 'student_id', 'attempt_number']);
        });

        Schema::create('answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('selected_options')->nullable();
            $table->text('answer_text')->nullable();
            $table->boolean('flagged')->default(false);
            $table->boolean('is_correct')->nullable();
            $table->decimal('points_awarded', 6, 2)->nullable();
            $table->string('feedback', 500)->nullable();
            $table->unsignedBigInteger('graded_by')->nullable();
            $table->dateTime('graded_at')->nullable();
            $table->unique(['attempt_id', 'question_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30)->default('info');
            $table->string('title', 200);
            $table->string('body', 500)->nullable();
            $table->string('link')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'is_read']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['announcements', 'notifications', 'answers', 'attempts', 'question_options', 'questions', 'quizzes', 'class_members', 'classes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
