<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.head')
</head>
<body class="role-{{ $currentUser->role }}">
@php
    $item = fn (string $route, string $icon, string $label, ?string $short = null, int $count = 0, ?string $section = null): array
        => compact('route', 'icon', 'label', 'short', 'count', 'section');
    $nav = match ($currentUser->role) {
        'admin' => [
            $item('admin.dashboard', 'ri-dashboard-3-line', 'Overview', 'Overview'),
            $item('admin.users', 'ri-shield-user-line', 'Users', 'Users'),
            $item('admin.classes', 'ri-team-line', 'Classes', 'Classes'),
            $item('admin.quizzes', 'ri-file-list-3-line', 'Quizzes', 'Quizzes'),
            $item('admin.attempts', 'ri-timer-flash-line', 'Exam attempts', 'Exams'),
            $item('schedule', 'ri-calendar-2-line', 'Schedule'),
        ],
        'teacher' => [
            $item('teacher.dashboard', 'ri-dashboard-3-line', 'Dashboard', 'Home'),
            $item('teacher.classes', 'ri-team-line', 'Classes', 'Classes'),
            $item('teacher.quizzes', 'ri-file-list-3-line', 'Quizzes', 'Quizzes'),
            $item('teacher.grading', 'ri-checkbox-multiple-line', 'Grading', 'Grading', $pendingGrading),
            $item('schedule', 'ri-calendar-2-line', 'Schedule'),
        ],
        default => [
            $item('student.dashboard', 'ri-home-5-line', 'Dashboard', 'Home'),
            $item('student.quizzes', 'ri-file-list-3-line', 'Quizzes', 'Quizzes'),
            $item('student.results', 'ri-bar-chart-box-line', 'Results', 'Results'),
            $item('student.leaderboard', 'ri-trophy-line', 'Leaderboard', 'Ranks'),
            $item('student.classes', 'ri-team-line', 'Classes'),
            $item('schedule', 'ri-calendar-2-line', 'Schedule'),
        ],
    };
    $nav = array_values(array_filter($nav, fn (array $n): bool => Route::has($n['route'])));
    $isActive = fn (string $route): bool => request()->routeIs($route, $route.'.*');
    $brandSub = ['admin' => 'Admin portal', 'teacher' => 'Teacher', 'student' => 'Student'][$currentUser->role];
    $bottom = array_slice(array_values(array_filter($nav, fn (array $n): bool => $n['short'] !== null)), 0, 4);
    if (Route::has('profile')) {
        $bottom[] = $item('profile', 'ri-user-3-line', 'Profile', 'Profile');
    }
@endphp
<aside class="sidebar" id="sidebar">
    <a class="brand" href="/">
        <x-logo-mark />
        <span><span class="brand-name">{{ config('app.name') }}</span><br><span class="brand-sub">{{ $brandSub }}</span></span>
    </a>
    <nav class="nav">
        <div class="nav-label">Menu</div>
        @foreach ($nav as $n)
            <a href="{{ route($n['route']) }}" @class(['active' => $isActive($n['route'])])>
                <i class="{{ $n['icon'] }}"></i><span>{{ $n['label'] }}</span>
                @if ($n['count'])<span class="count">{{ $n['count'] }}</span>@endif
            </a>
        @endforeach
        <div class="nav-label">Account</div>
        @if (Route::has('profile'))
            <a href="{{ route('profile') }}" @class(['active' => $isActive('profile')])><i class="ri-user-3-line"></i><span>My profile</span></a>
        @endif
        @if (Route::has('notifications'))
            <a href="{{ route('notifications') }}" @class(['active' => $isActive('notifications')])><i class="ri-notification-3-line"></i><span>Notifications</span><span @class(['count', 'hidden' => ! $unreadCount]) data-unread-count>{{ $unreadCount }}</span></a>
        @endif
        @if (Route::has('settings'))
            <a href="{{ route('settings') }}" @class(['active' => $isActive('settings')])><i class="ri-settings-3-line"></i><span>Settings</span></a>
        @endif
    </nav>
    <div class="sidebar-foot">
        <button class="btn btn-ghost btn-sm btn-block hidden" id="installBtn" type="button"><i class="ri-download-cloud-2-line"></i> Install app</button>
        <div class="user-chip">
            <x-avatar :user="$currentUser" size="sm" />
            <span class="meta grow"><span class="name truncate" style="display:block">{{ $currentUser->name }}</span><span class="role-tag">{{ $currentUser->role }}</span></span>
        </div>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-ghost btn-sm btn-block" type="submit"><i class="ri-logout-box-r-line"></i> Log out</button></form>
    </div>
</aside>
<div class="scrim" data-close-nav></div>

<div class="main">
    <header class="topbar">
        <button class="icon-btn menu-btn" type="button" data-open-nav aria-label="Open menu"><i class="ri-menu-2-line"></i></button>
        <div class="topbar-title">{{ $title ?? '' }}</div>
        <span class="clock-chip" data-clock></span>
        <button class="icon-btn" type="button" data-motion-toggle aria-label="Turn animations on or off" title="Animations on/off"><i class="ri-play-circle-line" data-motion-icon></i></button>
        <button class="icon-btn" type="button" data-theme-toggle aria-label="Toggle dark mode"><i class="ri-moon-clear-line"></i></button>
        @if (Route::has('notifications'))
        <div class="dropdown" id="notifDropdown">
            <button class="icon-btn" type="button" data-notif-toggle aria-label="Notifications">
                <i class="ri-notification-3-line"></i>
                <span @class(['dot', 'hidden' => ! $unreadCount]) data-unread-dot>{{ $unreadCount }}</span>
            </button>
            <div class="dropdown-panel">
                <div class="dropdown-head">
                    <b>Notifications</b>
                    <button class="btn btn-ghost btn-sm" type="button" data-read-all><i class="ri-check-double-line"></i> Mark all read</button>
                </div>
                <div data-notif-list><div class="empty small">Loading…</div></div>
                <a class="btn btn-ghost btn-block" style="border-radius:0;border-width:1px 0 0" href="{{ route('notifications') }}">See all</a>
            </div>
        </div>
        @endif
        <div class="dropdown" id="userDropdown">
            <button class="icon-btn" type="button" data-user-toggle aria-label="Account menu" style="padding:0;overflow:hidden">
                <x-avatar :user="$currentUser" size="sm" />
            </button>
            <div class="dropdown-panel" style="width:240px">
                <div class="dropdown-head"><div><b>{{ $currentUser->name }}</b><div class="tiny muted">{{ $currentUser->email }}</div></div></div>
                <div class="menu-list">
                    @if (Route::has('profile'))<a href="{{ route('profile') }}"><i class="ri-user-3-line"></i> My profile</a>@endif
                    @if (Route::has('settings'))<a href="{{ route('settings') }}"><i class="ri-settings-3-line"></i> Settings</a>@endif
                    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit"><i class="ri-logout-box-r-line"></i> Log out</button></form>
                </div>
            </div>
        </div>
    </header>

    <main class="content">
        @include('partials.errors')
        @yield('content')
    </main>
</div>

<nav class="bottom-nav">
    @foreach ($bottom as $n)
        <a href="{{ route($n['route']) }}" @class(['active' => $isActive($n['route'])])><i class="{{ $n['icon'] }}"></i><span>{{ $n['short'] }}</span>@if ($n['count'])<span class="count">{{ $n['count'] }}</span>@endif</a>
    @endforeach
</nav>

@include('partials.flash')
@stack('vendor-scripts')
<script src="/js/app.js?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
<script src="/js/motion.js?v={{ filemtime(public_path('js/motion.js')) }}"></script>
</body>
</html>
