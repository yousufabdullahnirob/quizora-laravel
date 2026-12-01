@extends('layouts.app', ['title' => 'Users'])

@section('content')
<div class="page-head">
    <div><h1>Users</h1><p>Every account: add, block, reset passwords or delete.</p></div>
    <button class="btn btn-primary" type="button" data-toggle-target="#newUser"><i class="ri-user-add-line"></i> New user</button>
</div>

<div @class(['card mb-3', 'hidden' => ! $errors->any()]) id="newUser">
    <div class="card-head"><h3><i class="ri-user-add-line"></i> Create an account</h3></div>
    <form method="post" action="{{ route('admin.users.store') }}">
        @csrf
        <div class="grid grid-2" style="gap:0 1rem">
            <div class="field"><label>Full name</label><input name="name" value="{{ old('name') }}" required maxlength="100"></div>
            <div class="field"><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required maxlength="150"></div>
            <div class="field"><label>Role</label><select name="role">@foreach (['student', 'teacher', 'admin'] as $r)<option value="{{ $r }}" @selected(old('role') === $r)>{{ ucfirst($r) }}</option>@endforeach</select></div>
            <div class="field"><label>Password</label><input type="password" name="password" minlength="6" required autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary" type="submit"><i class="ri-check-line"></i> Create account</button>
    </form>
</div>

<div class="grid grid-4 mb-3">
    <div class="card stat"><div><div class="stat-value">{{ $counts['student'] ?? 0 }}</div><div class="stat-label">Students</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $counts['teacher'] ?? 0 }}</div><div class="stat-label">Teachers</div></div></div>
    <div class="card stat"><div><div class="stat-value">{{ $counts['admin'] ?? 0 }}</div><div class="stat-label">Admins</div></div></div>
    <div class="card stat stat-alert"><div><div class="stat-value">{{ $blocked }}</div><div class="stat-label">Blocked</div></div></div>
</div>

<form class="card row wrap mb-3" method="get" action="{{ route('admin.users') }}" style="padding:1rem">
    <div class="input-icon grow" style="min-width:220px"><i class="ri-search-line"></i><input type="search" name="q" value="{{ $q }}" placeholder="Search name, email or roll…"></div>
    <select name="role" style="width:auto"><option value="">All roles</option>@foreach (['student' => 'Students', 'teacher' => 'Teachers', 'admin' => 'Admins'] as $value => $label)<option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>@endforeach</select>
    <button class="btn btn-primary"><i class="ri-search-line"></i> Search</button>
</form>

<div class="card flush">
    @if ($users->isEmpty())
        <div class="empty"><div class="ei"><i class="ri-user-search-line"></i></div><h3>No users found</h3></div>
    @else
    <div class="table-wrap"><table class="table responsive">
        <thead><tr><th>User</th><th>Role</th><th>Activity</th><th>Joined</th><th></th></tr></thead>
        <tbody>
        @foreach ($users as $user)
            <tr>
                <td class="main-cell"><a class="row" href="{{ Route::has('profile.show') ? route('profile.show', $user->id) : '#' }}" style="color:inherit"><x-avatar :user="$user" size="sm" /><span><b style="display:block">{{ $user->name }}{{ $user->id === auth()->id() ? ' (you)' : '' }}</b><span class="tiny muted">{{ $user->email }}{{ $user->roll_no ? ' · Roll '.$user->roll_no : '' }}</span></span></a></td>
                <td data-label="Role"><span @class(['pill', 'pill-primary' => ! $user->isStudent()])>{{ $user->role }}</span>@if ($user->is_blocked) <span class="pill pill-danger">Blocked</span>@endif</td>
                <td data-label="Activity" class="small">
                    @if ($user->isTeacher()){{ $user->taught_classes_count }} classes @elseif ($user->isStudent()){{ $user->joined_classes_count }} classes · {{ $user->submissions_count }} submissions @else Administrator @endif
                    <div class="tiny muted">{{ $user->last_login ? 'Last seen '.H::ago($user->last_login) : 'Never logged in' }}</div>
                </td>
                <td data-label="Joined" class="small">{{ H::day($user->created_at) }}</td>
                <td data-label="">
                    @if ($user->id !== auth()->id())
                    <div class="dropdown" data-dropdown style="display:inline-block">
                        <button class="btn btn-ghost btn-sm btn-icon" type="button" data-dropdown-toggle><i class="ri-more-2-fill"></i></button>
                        <div class="dropdown-panel" style="width:220px"><div class="menu-list">
                            <form method="post" action="{{ route('admin.users.password', $user->id) }}" data-confirm="Set a new temporary password for {{ $user->name }}?">@csrf<button><i class="ri-key-2-line"></i> Reset password</button></form>
                            <form method="post" action="{{ route('admin.users.block', $user->id) }}">@csrf<button><i class="ri-{{ $user->is_blocked ? 'checkbox-circle' : 'forbid' }}-line"></i> {{ $user->is_blocked ? 'Unblock' : 'Block' }}</button></form>
                            <form method="post" action="{{ route('admin.users.destroy', $user->id) }}" data-confirm="Delete {{ $user->name }}'s account?{{ $user->isTeacher() ? ' All their classes, quizzes and results will be deleted too.' : ' Their results will be deleted too.' }} This cannot be undone.">@csrf<button style="color:var(--danger)"><i class="ri-delete-bin-line"></i> Delete account</button></form>
                        </div></div>
                    </div>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @include('partials.pagination', ['paginator' => $users])
    @endif
</div>
@endsection
