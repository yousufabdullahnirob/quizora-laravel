@extends('layouts.auth', ['title' => 'Reset password'])

@section('artTitle') Choose a new<br><em>password.</em> @endsection
@section('artText', 'Enter the code from your email and choose a new password.')

@php($email = old('email', $email))

@section('content')
<h1>Enter your code</h1>
<p class="sub">We sent a 6-digit code to <b>{{ $email ?: 'your email' }}</b>.</p>
@if ($errors->any())<div class="alert alert-error"><i class="ri-error-warning-line"></i><span>{{ $errors->first() }}</span></div>@endif
<form method="post" action="{{ route('password.update') }}">
    @csrf
    @if ($email)
        <input type="hidden" name="email" value="{{ $email }}">
    @else
        <div class="field"><label for="em">Email</label><input id="em" type="email" name="email" required></div>
    @endif
    <div class="field">
        <label for="otp">6-digit code</label>
        <input id="otp" class="otp-input" name="otp" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="••••••" required autofocus autocomplete="one-time-code">
    </div>
    <div class="field">
        <label for="password">New password</label>
        <div class="input-icon"><i class="ri-lock-2-line"></i><input id="password" type="password" name="password" minlength="6" required autocomplete="new-password"><button type="button" class="reveal" data-reveal="password"><i class="ri-eye-line"></i></button></div>
    </div>
    <div class="field">
        <label for="confirm">Confirm new password</label>
        <div class="input-icon"><i class="ri-lock-2-line"></i><input id="confirm" type="password" name="confirm" minlength="6" required autocomplete="new-password"></div>
    </div>
    <button class="btn btn-primary btn-lg btn-block" type="submit"><i class="ri-shield-check-line"></i> Update password</button>
</form>
<p class="auth-foot"><a href="{{ route('password.forgot') }}">Didn't get a code? Send again</a></p>
@endsection
