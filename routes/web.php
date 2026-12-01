<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\Student;
use App\Http\Controllers\Teacher;
use App\Http\Middleware\ExamLock;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'home'])->name('home');

Route::middleware('guest')->controller(AuthController::class)->group(function (): void {
    Route::get('login', 'showLogin')->name('login');
    Route::post('login', 'login')->middleware('throttle:10,1');
    Route::get('register', 'showRegister')->name('register');
    Route::post('register', 'register')->middleware('throttle:10,1');
    Route::get('forgot', 'showForgot')->name('password.forgot');
    Route::post('forgot', 'sendCode')->middleware('throttle:5,1');
    Route::get('reset', 'showReset')->name('password.reset');
    Route::post('reset', 'reset')->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth', ExamLock::class])->group(function (): void {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::get('profile/{user}', [ProfileController::class, 'show'])->whereNumber('user')->name('profile.show');
    Route::get('settings', [ProfileController::class, 'settings'])->name('settings');
    Route::post('settings/profile', [ProfileController::class, 'update'])->name('settings.profile');
    Route::post('settings/password', [ProfileController::class, 'password'])->name('settings.password');
    Route::get('schedule', ScheduleController::class)->name('schedule');

    Route::controller(NotificationController::class)->group(function (): void {
        Route::get('notifications', 'index')->name('notifications');
        Route::post('notifications/clear', 'clear')->name('notifications.clear');
        Route::get('api/notifications', 'feed')->name('notifications.feed');
        Route::post('api/notifications/read-all', 'readAll')->name('notifications.read-all');
        Route::post('api/notifications/{notification}/read', 'read')->whereNumber('notification')->name('notifications.read');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('dashboard', Admin\DashboardController::class)->name('dashboard');

        Route::controller(Admin\UserController::class)->group(function (): void {
            Route::get('users', 'index')->name('users');
            Route::post('users', 'store')->name('users.store');
            Route::post('users/{user}/block', 'toggleBlock')->name('users.block');
            Route::post('users/{user}/reset-password', 'resetPassword')->name('users.password');
            Route::post('users/{user}/delete', 'destroy')->name('users.destroy');
        });

        Route::get('classes', [Admin\ClassController::class, 'index'])->name('classes');
        Route::get('classes/{class}', [Admin\ClassController::class, 'show'])->name('classes.show');
        Route::get('quizzes', [Admin\QuizController::class, 'index'])->name('quizzes');
        Route::get('quizzes/{quiz}', [Admin\QuizController::class, 'show'])->name('quizzes.show');
        Route::post('quizzes/{quiz}/retake-all', [Admin\QuizController::class, 'retakeAll'])->name('quizzes.retake-all');
        Route::get('attempts', [Admin\AttemptController::class, 'index'])->name('attempts');
        Route::get('attempts/{attempt}', [Admin\AttemptController::class, 'show'])->name('attempts.show');
        Route::post('attempts/{attempt}/restore', [Admin\AttemptController::class, 'restore'])->name('attempts.restore');
        Route::post('attempts/{attempt}/retake', [Admin\AttemptController::class, 'retake'])->name('attempts.retake');
    });

    Route::middleware('role:teacher')->prefix('teacher')->name('teacher.')->group(function (): void {
        Route::get('dashboard', Teacher\DashboardController::class)->name('dashboard');

        Route::controller(Teacher\ClassController::class)->group(function (): void {
            Route::get('classes', 'index')->name('classes');
            Route::post('classes', 'store')->name('classes.store');
            Route::get('classes/{class}', 'show')->name('classes.show');
            Route::post('classes/{class}/edit', 'update')->name('classes.update');
            Route::post('classes/{class}/code', 'regenerateCode')->name('classes.code');
            Route::post('classes/{class}/members/add', 'addMembers')->name('classes.members.add');
            Route::post('classes/{class}/members/{student}/remove', 'removeMember')->name('classes.members.remove');
            Route::post('classes/{class}/announce', 'announce')->name('classes.announce');
            Route::post('classes/{class}/announcements/{announcement}/delete', 'destroyAnnouncement')->name('classes.announcements.destroy');
            Route::post('classes/{class}/delete', 'destroy')->name('classes.destroy');
        });

        Route::controller(Teacher\QuizController::class)->group(function (): void {
            Route::get('quizzes', 'index')->name('quizzes');
            Route::get('quizzes/new', 'create')->name('quizzes.create');
            Route::post('quizzes', 'store')->name('quizzes.store');
            Route::get('quizzes/{quiz}/edit', 'edit')->name('quizzes.edit');
            Route::post('quizzes/{quiz}/edit', 'update')->name('quizzes.update');
            Route::post('quizzes/{quiz}/status', 'status')->name('quizzes.status');
            Route::post('quizzes/{quiz}/publish-results', 'publishResults')->name('quizzes.publish-results');
            Route::post('quizzes/{quiz}/duplicate', 'duplicate')->name('quizzes.duplicate');
            Route::post('quizzes/{quiz}/delete', 'destroy')->name('quizzes.destroy');
        });

        Route::controller(Teacher\QuestionController::class)->group(function (): void {
            Route::get('quizzes/{quiz}/questions', 'index')->name('quizzes.questions');
            Route::post('quizzes/{quiz}/questions', 'store')->name('quizzes.questions.store');
            Route::post('quizzes/{quiz}/import', 'import')->name('quizzes.import');
            Route::post('questions/{question}/edit', 'update')->name('questions.update');
            Route::post('questions/{question}/delete', 'destroy')->name('questions.destroy');
            Route::post('questions/{question}/move', 'move')->name('questions.move');
        });

        Route::controller(Teacher\AiQuestionController::class)->group(function (): void {
            Route::get('quizzes/{quiz}/ai', 'index')->name('quizzes.ai');
            Route::post('quizzes/{quiz}/ai', 'generate')->middleware('throttle:10,1')->name('quizzes.ai.generate');
            Route::get('quizzes/{quiz}/ai/status', 'status')->name('quizzes.ai.status');
            Route::post('suggestions/{suggestion}/accept', 'accept')->name('suggestions.accept');
            Route::post('suggestions/{suggestion}/reject', 'reject')->name('suggestions.reject');
        });

        Route::get('quizzes/{quiz}/results', [Teacher\ResultController::class, 'show'])->name('quizzes.results');
        Route::get('quizzes/{quiz}/export.csv', [Teacher\ResultController::class, 'export'])->name('quizzes.export');
        Route::post('quizzes/{quiz}/retake-all', [Teacher\ResultController::class, 'retakeAll'])->name('quizzes.retake-all');

        Route::controller(Teacher\ResultsQuestionController::class)->group(function (): void {
            Route::post('quizzes/{quiz}/ask', 'ask')->middleware('throttle:10,1')->name('quizzes.ask');
            Route::get('quizzes/{quiz}/ask/status', 'status')->name('quizzes.ask.status');
            Route::post('quizzes/{quiz}/ask/clear', 'clear')->name('quizzes.ask.clear');
        });

        Route::controller(Teacher\GradingController::class)->group(function (): void {
            Route::get('grading', 'index')->name('grading');
            Route::get('attempts/{attempt}', 'show')->name('attempts.show');
            Route::post('attempts/{attempt}/grade', 'grade')->name('attempts.grade');
            Route::post('attempts/{attempt}/restore', 'restore')->name('attempts.restore');
            Route::post('attempts/{attempt}/retake', 'retake')->name('attempts.retake');
        });
    });

    Route::middleware('role:student')->prefix('student')->name('student.')->group(function (): void {
        Route::get('dashboard', Student\DashboardController::class)->name('dashboard');

        Route::controller(Student\ClassController::class)->group(function (): void {
            Route::get('classes', 'index')->name('classes');
            Route::post('classes/join', 'join')->middleware('throttle:20,1')->name('classes.join');
            Route::post('classes/{class}/leave', 'leave')->name('classes.leave');
            Route::get('classes/{class}', 'show')->name('classes.show');
        });

        Route::controller(Student\QuizController::class)->group(function (): void {
            Route::get('quizzes', 'index')->name('quizzes');
            Route::get('quizzes/{quiz}', 'show')->name('quizzes.show');
            Route::post('quizzes/{quiz}/start', 'start')->name('quizzes.start');
        });

        Route::controller(Student\AttemptController::class)->group(function (): void {
            Route::get('attempts/{attempt}/take', 'take')->name('attempts.take');
            Route::get('attempts/{attempt}', 'show')->name('attempts.show');
            Route::post('attempts/{attempt}/submit', 'submit')->name('attempts.submit');
            Route::post('api/attempts/{attempt}/begin', 'begin')->name('attempts.begin');
            Route::post('api/attempts/{attempt}/answer', 'answer')->name('attempts.answer');
            Route::post('api/attempts/{attempt}/violation', 'violation')->name('attempts.violation');
            Route::post('api/attempts/{attempt}/ping', 'ping')->name('attempts.ping');
            Route::post('attempts/{attempt}/request-retake', 'requestRetake')->name('attempts.request-retake');
        });

        Route::get('results', [Student\ResultController::class, 'index'])->name('results');
        Route::get('leaderboard', [Student\ResultController::class, 'leaderboard'])->name('leaderboard');
    });
});
