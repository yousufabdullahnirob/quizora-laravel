<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Stats;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function show(Request $request, Stats $stats, ?User $user = null): View
    {
        $viewer = $request->user();
        $profile = $user ?? $viewer;
        $this->ensureMayView($viewer, $profile);

        $data = ['viewer' => $viewer, 'profile' => $profile, 'isSelf' => $viewer->is($profile), 'stats' => null, 'classes' => collect(), 'recentQuizzes' => collect()];
        if ($profile->isStudent()) {
            $data['stats'] = $stats->student($profile);
            $data['classes'] = $profile->joinedClasses()->with('teacher')->orderBy('name')->get();
            // A teacher looking at a student only sees attempts from their own classes.
            if ($viewer->isTeacher()) {
                $data['classes'] = $data['classes']->where('teacher_id', $viewer->id)->values();
                $data['stats']['attempts'] = $data['stats']['attempts']->filter(fn ($a): bool => $a->quiz->teacher_id === $viewer->id)->values();
            }
        } elseif ($profile->isTeacher()) {
            $data['stats'] = $stats->teacher($profile);
            $data['classes'] = $profile->taughtClasses()->withCount('students')->latest()->get();
            $data['recentQuizzes'] = $profile->quizzes()->with('schoolClass')->where('status', '!=', 'draft')->latest()->limit(6)->get();
        }

        return view('shared.profile', $data);
    }

    public function settings(Request $request): View
    {
        return view('shared.settings', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'bio' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            'institution' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:100'],
            'roll_no' => ['nullable', 'string', 'max:50'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
        ], ['avatar.max' => 'Image must be under 2 MB.']);
        unset($data['avatar']);
        if (! $user->isStudent()) {
            unset($data['roll_no']);
        }

        $old = $user->avatar;
        if ($file = $request->file('avatar')) {
            $data['avatar'] = "u{$user->id}-".Str::lower(Str::random(12)).'.'.$file->extension();
            $file->move(public_path('uploads/avatars'), $data['avatar']);
        } elseif ($request->boolean('remove_avatar')) {
            $data['avatar'] = null;
        }
        $user->update($data);
        if ($old && $old !== $user->avatar) {
            File::delete(public_path('uploads/avatars/'.basename($old)));
        }

        return redirect()->route('settings')->with('success', 'Profile updated');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'new_password' => ['required', 'string', 'min:6', 'same:confirm'],
        ], [
            'current_password.current_password' => 'Current password is incorrect.',
            'new_password.same' => 'New passwords do not match.',
        ]);
        $request->user()->update(['password' => $data['new_password']]);

        return redirect()->to(route('settings').'#password')->with('success', 'Password changed');
    }

    /**
     * Admins see everyone. Teachers see other teachers and the students in their classes.
     * Students see themselves and teachers.
     */
    private function ensureMayView(User $viewer, User $profile): void
    {
        $allowed = $viewer->is($profile)
            || $viewer->isAdmin()
            || $profile->isTeacher()
            || ($viewer->isTeacher() && $profile->isStudent()
                && $profile->joinedClasses()->where('teacher_id', $viewer->id)->exists());
        abort_unless($allowed, 403);
    }
}
