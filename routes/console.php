<?php

use App\Models\User;
use App\Services\Reminders;
use App\Services\ServerUptime;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('quizora:tick', function (Reminders $reminders): void {
    $reminders->run();
})->purpose('Send quiz reminders and auto-submit expired exams');

Artisan::command('quizora:make-admin {email} {--name=Administrator}', function (): int {
    $email = mb_strtolower(trim((string) $this->argument('email')));
    $user = User::query()->where('email', $email)->first();
    if ($user) {
        if (! $this->confirm("{$email} already exists as a {$user->role}. Make this account an admin?")) {
            return 1;
        }
        $user->update(['role' => User::ROLE_ADMIN, 'is_blocked' => false]);
        $this->info("{$email} is now an admin.");

        return 0;
    }

    $password = (string) $this->secret('Password for the new admin (min. 8 characters)');
    $validator = Validator::make(compact('email', 'password'), ['email' => ['required', 'email'], 'password' => ['required', 'min:8']]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    User::query()->create(['name' => $this->option('name'), 'email' => $email, 'password' => $password, 'role' => User::ROLE_ADMIN]);
    $this->info("Admin {$email} created.");

    return 0;
})->purpose('Create an admin account, or promote an existing one');

Schedule::command('quizora:tick')->everyMinute()->withoutOverlapping(5);
/**
 * A probe that finds the site down has done its job; returning false here would make the scheduler log an error every two seconds.
 */
Schedule::call(function (ServerUptime $uptime): void {
    $uptime->probe();
})->name('quizora:probe')->everyTwoSeconds();
