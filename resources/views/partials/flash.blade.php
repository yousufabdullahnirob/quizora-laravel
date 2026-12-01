@php
    $toasts = collect(['success', 'error', 'info'])
        ->filter(fn (string $type): bool => session()->has($type))
        ->map(fn (string $type): array => ['type' => $type, 'msg' => session($type)])
        ->values();
@endphp
<div class="toasts" id="toasts"></div>
<script type="application/json" id="flash-data">@json($toasts)</script>
