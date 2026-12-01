@extends('layouts.auth', ['title' => 'Forgot password'])

@section('artTitle') Forgot your<br><em>password?</em> @endsection
@section('artText', "We'll send a 6-digit code to your email so you can set a new one.")

@section('content')
<h1>Reset password</h1>
<p class="sub">Enter your account email and we'll send you a reset code.</p>
@if ($errors->any())<div class="alert alert-error"><i class="ri-error-warning-line"></i><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="{{ route('password.forgot') }}">
    @csrf
    <div class="field">
        <label for="email">Email</label>
        <div class="input-icon"><i class="ri-mail-line"></i><input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="you@example.com" required autofocus></div>
    </div>
    <button class="btn btn-primary btn-lg btn-block" type="submit"><i class="ri-send-plane-line"></i> Send code</button>
</form>
<p class="auth-foot"><a href="{{ route('login') }}" class="bold"><i class="ri-arrow-left-line"></i> Back to log in</a></p>
<p class="hint" style="text-align:center">Can't receive email? Ask your administrator to reset your password.</p>
@endsection
