@extends('layouts.app', ['title' => 'Notifications'])

@section('content')
@php
    $icons = [
        'quiz' => ['ri-file-list-3-line', '#5d4a8f'], 'reminder' => ['ri-alarm-line', '#2450a8'], 'deadline' => ['ri-alarm-warning-line', '#9a5f0a'],
        'result' => ['ri-bar-chart-box-line', '#1c7a4b'], 'submission' => ['ri-inbox-archive-line', '#2450a8'], 'grading' => ['ri-quill-pen-line', '#9a5f0a'],
        'announcement' => ['ri-megaphone-line', '#a82d5c'], 'class' => ['ri-team-line', '#0f6b66'], 'info' => ['ri-information-line', '#5d4a8f'],
    ];
@endphp
<div class="page-head">
    <div><h1>Notifications</h1><p>Reminders, deadlines, results and announcements.</p></div>
    <div class="row wrap">
        <form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn btn-ghost"><i class="ri-check-double-line"></i> Mark all read</button></form>
        <form method="post" action="{{ route('notifications.clear') }}" data-confirm="Delete all read notifications?">@csrf<button class="btn btn-ghost"><i class="ri-delete-bin-line"></i> Clear read</button></form>
    </div>
</div>
<div class="card flush">
    @if ($items->isEmpty())
        <div class="empty"><div class="ei"><i class="ri-notification-off-line"></i></div><h3>You're all caught up</h3><p>New alerts will appear here.</p></div>
    @endif
    @foreach ($items as $item)
        @php([$icon, $tone] = $icons[$item->type] ?? $icons['info'])
        <a @class(['notif', 'unread' => ! $item->is_read]) href="{{ $item->link ?: '#' }}" data-notif-id="{{ $item->id }}">
            <span class="notif-icon" style="--tone:{{ $tone }}"><i class="{{ $icon }}"></i></span>
            <span class="grow"><span class="nt" style="display:block">{{ $item->title }}</span>@if ($item->body)<span class="nb" style="display:block">{{ $item->body }}</span>@endif<span class="nw" style="display:block">{{ H::ago($item->created_at) }}</span></span>
        </a>
    @endforeach
</div>
@endsection
