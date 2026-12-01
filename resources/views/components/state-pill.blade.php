@props(['state'])
@php
    [$icon, $name] = [
        'draft' => ['ri-draft-line', 'Draft'], 'upcoming' => ['ri-calendar-event-line', 'Upcoming'], 'live' => ['', 'Live'],
        'late' => ['ri-time-line', 'Late window'], 'ended' => ['ri-lock-line', 'Ended'], 'closed' => ['ri-lock-line', 'Closed'],
    ][$state['key']];
@endphp
<span class="pill pill-{{ $state['key'] }}">@if ($icon)<i class="{{ $icon }}"></i>@endif{{ $name }}</span>
