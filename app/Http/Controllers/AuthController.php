<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Notifier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function home(Request $request): RedirectResponse
    {
        return redirect($request->user()?->homeUrl() ?? route('login'));
    }

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $credentials['email'] = mb_strtolower($credentials['email']);

        if (! Auth::validate($credentials)) {
            throw ValidationException::withMessages(['email' => 'Incorrect email or password.']);
        }
        $user = User::query()->where('email', $credentials['email'])->firstOrFail();
        if ($user->is_blocked) {
            throw ValidationException::withMessages(['email' => 'Your account has been blocked. Contact your administrator.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->update(['last_login' => now()]);

        return redirect($user->homeUrl())->with('success', 'Welcome back, '.strtok($user->name, ' ').'!');
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    /**
     * Public sign-up creates students and teachers only; admins are created from the command line.
     */
    public function register(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'role' => ['required', Rule::in([User::ROLE_STUDENT, User::ROLE_TEACHER])],
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'same:confirm'],
            'institution' => ['nullable', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:100'],
            'roll_no' => ['nullable', 'string', 'max:50'],
        ], ['password.same' => 'Passwords do not match.']);

        if ($data['role'] === User::ROLE_TEACHER) {
            $data['roll_no'] = null;
        }

        $user = User::query()->create([...$data, 'last_login' => now()]);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect($user->homeUrl())->with('success', 'Account created. Welcome to '.config('app.name').', '.strtok($user->name, ' ').'!');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function showForgot(): View
    {
        return view('auth.forgot');
    }

    public function sendCode(Request $request, Notifier $notifier): RedirectResponse
    {
        $email = mb_strtolower($request->validate(['email' => ['required', 'email', 'max:150']])['email']);
        $user = User::query()->where('email', $email)->first();
        if ($user) {
            $code = (string) random_int(100000, 999999);
            $user->update(['reset_otp' => Hash::make($code), 'reset_expires' => now()->addMinutes(10)]);
            $notifier->mail($user->email, "Your reset code: {$code}", "Hi {$user->name}, use this code to reset your password. It expires in 10 minutes. If you didn't ask for this, you can ignore this email.");
        }

        // Same response either way, so the form can't be used to discover which emails exist.
        return redirect()->route('password.reset', ['email' => $email])
            ->with('info', 'If that email is registered, a 6-digit code has been sent. It expires in 10 minutes.');
    }

    public function showReset(Request $request): View
    {
        return view('auth.reset', ['email' => (string) $request->query('email', '')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:6', 'same:confirm'],
        ], ['password.same' => 'Passwords do not match.']);

        $user = User::query()->where('email', mb_strtolower($data['email']))->first();
        if (! $user || ! $user->reset_otp || ! $user->reset_expires?->isFuture() || ! Hash::check($data['otp'], $user->reset_otp)) {
            throw ValidationException::withMessages(['otp' => 'That code is invalid or has expired.']);
        }
        $user->update(['password' => $data['password'], 'reset_otp' => null, 'reset_expires' => null]);

        return redirect()->route('login')->with('success', 'Password updated. You can log in now.');
    }
}
