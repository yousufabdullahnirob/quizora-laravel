@extends('layouts.auth', ['title' => 'Log in'])

@section('content')
<h1>Log in</h1>
<p class="sub">Log in to continue to your dashboard.</p>

@if ($errors->any())<div class="alert alert-error"><i class="ri-error-warning-line"></i><span>{{ $errors->first() }}</span></div>@endif

<form method="post" action="{{ route('login') }}" autocomplete="on">
    @csrf
    <div class="field">
        <label for="email">Email</label>
        <div class="input-icon"><i class="ri-mail-line"></i><input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="you@example.com" required autofocus autocomplete="email"></div>
    </div>
    <div class="field">
        <div class="row-between"><label for="password" class="label">Password</label><a href="{{ route('password.forgot') }}" class="small bold">Forgot password?</a></div>
        <div class="input-icon"><i class="ri-lock-2-line"></i><input id="password" type="password" name="password" placeholder="••••••••" required autocomplete="current-password"><button type="button" class="reveal" data-reveal="password" aria-label="Show password"><i class="ri-eye-line"></i></button></div>
    </div>
    <label class="check mb-2"><input type="checkbox" name="remember" value="1" checked> Keep me logged in</label>
    <button class="btn btn-primary btn-lg btn-block" type="submit">Log in <i class="ri-arrow-right-line"></i></button>
</form>

<p class="auth-foot">New here? <a href="{{ route('register') }}" class="bold">Create an account</a></p>
@endsection
