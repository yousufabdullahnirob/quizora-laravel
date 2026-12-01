<!DOCTYPE html>
<html lang="en">
<head>
@include('partials.head')
</head>
<body>
<button class="icon-btn auth-theme auth-motion" type="button" data-motion-toggle aria-label="Turn animations on or off" title="Animations on/off"><i class="ri-play-circle-line" data-motion-icon></i></button>
<button class="icon-btn auth-theme" type="button" data-theme-toggle aria-label="Toggle dark mode"><i class="ri-moon-clear-line"></i></button>
<div class="auth">
    <section class="auth-art">
        <a class="brand" href="/">
            <x-logo-mark />
            <span class="brand-name">{{ config('app.name') }}</span>
        </a>
        <div>
            <h2>@hasSection('artTitle') @yield('artTitle') @else Exams that start<br>and end <em>on time.</em> @endif</h2>
            <p>@hasSection('artText') @yield('artText') @else The teacher sets the clock, students join with a class code, and every student gets exactly the time given. @endif</p>
            {{-- Decoration: an answer sheet being filled in. --}}
            <div class="answer-sheet" aria-hidden="true">
                <div class="as-head"><span>Answer sheet</span><span>Fill one circle</span></div>
                @foreach ([1, 3, 0, 2, 1, 3] as $row => $marked)
                    <div class="as-row">
                        <span>{{ sprintf('%02d', $row + 1) }}</span>
                        @foreach (['A', 'B', 'C', 'D'] as $i => $letter)
                            <span @class(['bub', 'on' => $i === $marked]) @if ($i === $marked) style="--d: {{ 1 + $row * 0.32 }}s" @endif>{{ $letter }}</span>
                        @endforeach
                    </div>
                @endforeach
                <svg class="as-tick" viewBox="0 0 90 90"><path d="M14 48l20 24 44-56"/></svg>
            </div>
        </div>
        <div class="art-foot">© {{ date('Y') }} {{ config('app.name') }}</div>
    </section>
    <section class="auth-form">
        <div class="auth-box">
            @yield('content')
        </div>
    </section>
</div>
@include('partials.flash')
<script src="/js/app.js?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
<script src="/js/motion.js?v={{ filemtime(public_path('js/motion.js')) }}"></script>
</body>
</html>
