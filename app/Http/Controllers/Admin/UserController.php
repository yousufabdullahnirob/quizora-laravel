<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ROLES = [User::ROLE_ADMIN, User::ROLE_TEACHER, User::ROLE_STUDENT];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $role = in_array($request->query('role'), self::ROLES, true) ? $request->query('role') : '';

        return view('admin.users.index', [
            'q' => $search,
            'role' => $role,
            'users' => User::query()
                ->when($role, fn (Builder $query) => $query->where('role', $role))
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w
                    ->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")->orWhereLike('roll_no', "%{$search}%")))
                ->withCount(['joinedClasses', 'taughtClasses', 'attempts as submissions_count' => fn ($a) => $a->where('status', 'submitted')])
                ->latest()->latest('id')->paginate(25)->withQueryString(),
            'counts' => User::query()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role'),
            'blocked' => User::query()->where('is_blocked', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $user = User::query()->create($request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => ['required', 'string', 'min:6'],
        ]));

        return redirect()->route('admin.users')->with('success', "Created the {$user->role} account for {$user->name}.");
    }

    public function toggleBlock(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', "You can't block your own account.");
        }
        $user->update(['is_blocked' => ! $user->is_blocked]);

        return back()->with('success', $user->is_blocked ? "{$user->name} blocked — they can no longer log in." : "{$user->name} unblocked.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'Change your own password in Settings.');
        }
        $temporary = Str::password(10, symbols: false);
        $user->forceFill(['password' => $temporary, 'remember_token' => null])->save();
        // Sign the person out everywhere.
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return back()->with('success', "Temporary password for {$user->name}: {$temporary} — ask them to change it in Settings.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', "You can't delete your own account.");
        }
        $user->delete();

        return redirect()->route('admin.users')->with('success', "Deleted {$user->name}'s account.");
    }
}
