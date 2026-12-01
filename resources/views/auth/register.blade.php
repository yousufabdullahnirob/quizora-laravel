@extends('layouts.auth', ['title' => 'Create account'])

@section('artTitle') One code.<br>Your <em>whole class.</em> @endsection
@section('artText', 'Students join with a class code. Teachers create classes and schedule timed quizzes.')

@section('content')
<h1>Create your account</h1>
<p class="sub">Choose your role to get started.</p>

@if ($errors->any())<div class="alert alert-error"><i class="ri-error-warning-line"></i><span>{{ $errors->first() }}</span></div>@endif

<form method="post" action="{{ route('register') }}" id="regForm">
    @csrf
    <div class="segmented mb-2">
        <input type="radio" name="role" id="r-student" value="student" @checked(old('role') !== 'teacher')>
        <label for="r-student"><i class="ri-graduation-cap-line"></i> Student</label>
        <input type="radio" name="role" id="r-teacher" value="teacher" @checked(old('role') === 'teacher')>
        <label for="r-teacher"><i class="ri-presentation-line"></i> Teacher</label>
    </div>

    <div class="field">
        <label for="name">Full name</label>
        <div class="input-icon"><i class="ri-user-3-line"></i><input id="name" name="name" value="{{ old('name') }}" placeholder="e.g. Abir Hasan" required autocomplete="name"></div>
    </div>
    <div class="field">
        <label for="email">Email</label>
        <div class="input-icon"><i class="ri-mail-line"></i><input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="you@example.com" required autocomplete="email"></div>
    </div>

    <div class="grid grid-2" style="gap:.75rem">
        <div class="field" data-only="student">
            <label for="roll_no">Roll / ID <span class="muted">(optional)</span></label>
            <input id="roll_no" name="roll_no" value="{{ old('roll_no') }}" placeholder="e.g. 2101045">
        </div>
        <div class="field" data-only="teacher">
            <label for="department">Subject / Dept.</label>
            <input id="department" name="department" value="{{ old('department') }}" placeholder="e.g. Physics">
        </div>
        <div class="field">
            <label for="institution">Institution <span class="muted">(optional)</span></label>
            <input id="institution" name="institution" value="{{ old('institution') }}" placeholder="School / University">
        </div>
    </div>

    <div class="grid grid-2" style="gap:.75rem">
        <div class="field">
            <label for="password">Password</label>
            <div class="input-icon"><i class="ri-lock-2-line"></i><input id="password" type="password" name="password" placeholder="Min. 6 characters" minlength="6" required autocomplete="new-password"><button type="button" class="reveal" data-reveal="password"><i class="ri-eye-line"></i></button></div>
        </div>
        <div class="field">
            <label for="confirm">Confirm</label>
            <div class="input-icon"><i class="ri-lock-2-line"></i><input id="confirm" type="password" name="confirm" placeholder="Repeat password" minlength="6" required autocomplete="new-password"></div>
        </div>
    </div>
    <div class="progress mb-2" title="Password strength"><span id="pwStrength" style="width:0"></span></div>

    <button class="btn btn-primary btn-lg btn-block" type="submit">Create account <i class="ri-arrow-right-line"></i></button>
</form>
<p class="auth-foot">Already have an account? <a href="{{ route('login') }}" class="bold">Log in</a></p>
@endsection

@push('scripts')
<script>
  (function () {
    var form = document.getElementById('regForm');
    function sync() {
      var role = form.querySelector('input[name=role]:checked').value;
      form.querySelectorAll('[data-only]').forEach(function (el) {
        var show = el.getAttribute('data-only') === role;
        el.classList.toggle('hidden', !show);
      });
    }
    form.querySelectorAll('input[name=role]').forEach(function (r) { r.addEventListener('change', sync); });
    sync();
    var pw = document.getElementById('password'), bar = document.getElementById('pwStrength');
    pw.addEventListener('input', function () {
      var v = pw.value, s = 0;
      if (v.length >= 6) s++; if (v.length >= 10) s++; if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++; if (/\d/.test(v)) s++; if (/[^\w]/.test(v)) s++;
      bar.style.width = (s * 20) + '%';
      bar.parentElement.className = 'progress mb-2 ' + (s >= 4 ? 'good' : s >= 2 ? 'mid' : 'bad');
    });
  })();
</script>
@endpush
