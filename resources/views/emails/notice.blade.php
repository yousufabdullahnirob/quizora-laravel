<div style="font-family:Segoe UI,Arial,sans-serif;background:#f1ece0;padding:32px">
    <div style="max-width:520px;margin:auto;background:#fff;border-radius:16px;overflow:hidden">
        <div style="background:#1b1813;padding:22px 28px;color:#fff;font-size:20px;font-weight:700">{{ config('app.name') }}</div>
        <div style="padding:28px">
            <h2 style="margin:0 0 10px;color:#1b1813;font-size:18px">{{ $title }}</h2>
            <p style="color:#4b5563;line-height:1.6;margin:0 0 22px">{{ $body }}</p>
            @if ($link)
                <a href="{{ $link }}" style="display:inline-block;background:#1b1813;color:#fff;text-decoration:none;padding:11px 20px;border-radius:10px;font-weight:600">Open {{ config('app.name') }}</a>
            @endif
        </div>
    </div>
</div>
