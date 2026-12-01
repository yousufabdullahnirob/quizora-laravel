@props(['user' => null, 'size' => ''])
@php($url = H::avatarUrl($user))
<span {{ $attributes->class(['avatar', $size]) }}>{{ H::initials($user?->name) }}@if ($url)<img src="{{ $url }}" alt="" loading="lazy" onerror="this.remove()">@endif</span>
