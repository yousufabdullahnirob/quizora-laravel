/* Exam screen: navigation, autosave, flags, timer, auto-submit and the exam lock. */
(function () {
  'use strict';
  var form = document.getElementById('quizForm');
  if (!form) return;
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var toast = function (t, a, b) { if (window.QZ && QZ.toast) QZ.toast(t, a, b); };

  var attemptId = form.getAttribute('data-attempt');
  var csrf = document.querySelector('meta[name=csrf-token]').content;
  var deadline = form.getAttribute('data-deadline') ? new Date(form.getAttribute('data-deadline')).getTime() : null;
  var started = new Date(form.getAttribute('data-started')).getTime();
  var skew = Number(form.getAttribute('data-server-now')) - Date.now(); // server clock minus device clock
  var now = function () { return Date.now() + skew; };

  var sections = []; // filled once the server hands over the questions
  var paletteBtns = $$('#palette button');
  var saveState = document.getElementById('saveState');
  var current = 0;
  var submitting = false;
  var armed = false;      // true once the student has entered the exam
  var cancelled = false;
  var blocked = false;    // true while the server has not replied for too long
  var gate = document.getElementById('examGate');
  var shell = document.getElementById('examShell');
  var modal = document.getElementById('submitModal');

  // ------------------------------------------------------------ Navigation
  function show(i) {
    if (i < 0 || i >= sections.length) return;
    sections[current].classList.remove('active');
    current = i;
    sections[current].classList.add('active');
    paletteBtns.forEach(function (b, j) { b.classList.toggle('current', j === current); });
    var prev = form.querySelector('[data-prev]');
    var next = form.querySelector('[data-next]');
    prev.disabled = current === 0;
    var last = current === sections.length - 1;
    next.innerHTML = last ? '<i class="ri-check-double-line"></i> Finish' : 'Next <i class="ri-arrow-right-line"></i>';
    if (window.innerWidth < 960) window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  form.querySelector('[data-prev]').addEventListener('click', function () { show(current - 1); });
  form.querySelector('[data-next]').addEventListener('click', function () {
    if (current === sections.length - 1) document.getElementById('submitBtn').focus();
    if (current === sections.length - 1) { form.requestSubmit ? form.requestSubmit(document.getElementById('submitBtn')) : document.getElementById('submitBtn').click(); return; }
    show(current + 1);
  });
  paletteBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      show(Number(b.getAttribute('data-goto')));
      document.getElementById('paletteCard').classList.remove('show');
    });
  });
  $$('[data-toggle-palette]').forEach(function (b) {
    b.addEventListener('click', function () { document.getElementById('paletteCard').classList.toggle('show'); });
  });

  // ------------------------------------------------------------ Answer state
  function answerOf(sec) {
    var type = sec.getAttribute('data-type');
    if (type === 'short') {
      var ta = sec.querySelector('textarea');
      return { selected: [], text: ta ? ta.value : '' };
    }
    return { selected: $$('input[data-answer]:checked', sec).map(function (i) { return Number(i.value); }), text: '' };
  }
  function isAnswered(sec) {
    var a = answerOf(sec);
    return a.selected.length > 0 || a.text.trim().length > 0;
  }
  function refresh() {
    var answered = 0;
    sections.forEach(function (sec, i) {
      var ok = isAnswered(sec);
      if (ok) answered++;
      var flagged = sec.getAttribute('data-flagged') === '1';
      paletteBtns[i].classList.toggle('answered', ok);
      paletteBtns[i].classList.toggle('flagged', flagged);
      var fb = sec.querySelector('[data-flag]');
      if (fb) {
        fb.classList.toggle('btn-primary', flagged);
        fb.querySelector('i').className = flagged ? 'ri-flag-fill' : 'ri-flag-line';
        fb.querySelector('span').textContent = flagged ? 'Marked for review' : 'Mark for review';
      }
    });
    document.getElementById('answeredCount').textContent = answered;
    document.getElementById('progressBar').style.width = (sections.length ? Math.round(answered / sections.length * 100) : 0) + '%';
    return answered;
  }

  // ------------------------------------------------------------ Autosave
  var pending = {};   // qid -> true while waiting to save
  var timers = {};
  var inFlight = 0;
  function setState(kind) {
    if (!saveState) return;
    var map = {
      saving: '<i class="ri-loader-4-line"></i> Saving…',
      saved: '<i class="ri-cloud-line" style="color:var(--success)"></i> All changes saved',
      offline: '<i class="ri-wifi-off-line" style="color:var(--danger)"></i> Offline — retrying…',
    };
    saveState.innerHTML = map[kind];
  }
  function save(sec, extra) {
    if (cancelled) return;
    var qid = sec.getAttribute('data-qid');
    var a = answerOf(sec);
    var body = { question_id: Number(qid), selected: a.selected, text: a.text };
    if (extra && 'flagged' in extra) body.flagged = extra.flagged;
    pending[qid] = true;
    inFlight++;
    setState('saving');
    return fetch('/student/api/attempts/' + attemptId + '/answer', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(body),
    }).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    }).then(function (d) {
      inFlight--;
      delete pending[qid];
      if (cancelled) return;
      if (d.submitted) { submitting = true; location.href = d.redirect; return; }
      if (!inFlight) setState('saved');
    }).catch(function () {
      inFlight--;
      setState('offline');
      clearTimeout(timers[qid]);
      timers[qid] = setTimeout(function () { save(sec, extra); }, 4000);
    });
  }
  function bindSection(sec) {
    $$('input[data-answer]', sec).forEach(function (inp) {
      inp.addEventListener('change', function () { refresh(); save(sec); });
    });
    var ta = sec.querySelector('textarea[data-answer]');
    if (ta) {
      ta.addEventListener('input', function () {
        refresh();
        var qid = sec.getAttribute('data-qid');
        pending[qid] = true;
        clearTimeout(timers[qid]);
        timers[qid] = setTimeout(function () { save(sec); }, 800);
      });
    }
    var clr = sec.querySelector('[data-clear]');
    if (clr) clr.addEventListener('click', function () { $$('input[data-answer]', sec).forEach(function (i) { i.checked = false; }); refresh(); save(sec); });
    var fl = sec.querySelector('[data-flag]');
    if (fl) fl.addEventListener('click', function () {
      var on = sec.getAttribute('data-flagged') !== '1';
      sec.setAttribute('data-flagged', on ? '1' : '0');
      refresh();
      save(sec, { flagged: on });
    });
  }
  function mount(html) {
    document.getElementById('questionList').innerHTML = html;
    sections = $$('.question', form);
    sections.forEach(bindSection);
    if (!sections.length) return;
    current = 0;
    refresh();
    show(0);
  }
  window.addEventListener('offline', function () { setState('offline'); });

  // ------------------------------------------------------------ Keyboard shortcuts
  document.addEventListener('keydown', function (e) {
    // A refresh would cancel the exam, so block the accidental keyboard way of doing it.
    if (!submitting && (e.key === 'F5' || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'r'))) {
      e.preventDefault();
      toast('error', 'Refresh is blocked', 'Refreshing would cancel your exam.');
      return;
    }
    // Printing (or "save as PDF") is a way to copy the questions out: block it and cancel.
    if (!submitting && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'p') {
      e.preventDefault();
      cancelExam('screenshot');
      return;
    }
    // PrintScreen, and the Windows snip shortcut (Win/Cmd+Shift+S): blank the clipboard and cancel.
    if (!submitting && (e.key === 'PrintScreen' || (e.metaKey && e.shiftKey && e.key.toLowerCase() === 's'))) {
      e.preventDefault();
      wipeClipboard();
      cancelExam('screenshot');
      return;
    }
    if (!armed || cancelled || blocked || !modal.classList.contains('hidden')) return;
    if (e.target.tagName === 'TEXTAREA' || e.target.tagName === 'INPUT' && e.target.type === 'text') return;
    if (e.key === 'ArrowRight') show(current + 1);
    else if (e.key === 'ArrowLeft') show(current - 1);
    else if (/^[a-hA-H]$/.test(e.key) && !e.ctrlKey && !e.metaKey) {
      var inputs = $$('input[data-answer]', sections[current]);
      var idx = e.key.toLowerCase().charCodeAt(0) - 97;
      if (sections[current].getAttribute('data-type') === 'truefalse') idx = e.key.toLowerCase() === 't' ? 0 : e.key.toLowerCase() === 'f' ? 1 : idx;
      if (inputs[idx]) { inputs[idx].checked = inputs[idx].type === 'checkbox' ? !inputs[idx].checked : true; inputs[idx].dispatchEvent(new Event('change')); }
    }
  });

  // ------------------------------------------------------------ Timer
  var timerEl = document.getElementById('timer');
  var timerVal = document.getElementById('timerValue');
  var warned5 = false, warned1 = false;
  function fmt(ms) {
    var s = Math.max(0, Math.floor(ms / 1000));
    var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    var p = function (n) { return String(n).padStart(2, '0'); };
    return (h ? h + ':' + p(m) : p(m)) + ':' + p(sec);
  }
  function autoSubmit() {
    // Without a reply from the server the page cannot be sent; it waits until contact is back.
    if (submitting || blocked) return;
    submitting = true;
    form.querySelector('input[name=auto]').value = '1';
    toast('info', "Time's up!", 'Submitting your answers…');
    setTimeout(function () { HTMLFormElement.prototype.submit.call(form); }, 600);
  }
  function tickTimer() {
    if (deadline) {
      var left = deadline - now();
      timerVal.textContent = fmt(left);
      timerEl.classList.toggle('warn', left <= 5 * 60000 && left > 60000);
      timerEl.classList.toggle('danger', left <= 60000);
      if (!warned5 && left <= 5 * 60000 && left > 60000) { warned5 = true; toast('info', '5 minutes left', 'Check your flagged questions.'); }
      if (!warned1 && left <= 60000 && left > 0) { warned1 = true; toast('error', '1 minute left!', 'The quiz will submit automatically.'); }
      if (left <= 0) autoSubmit();
    } else {
      timerVal.textContent = fmt(now() - started);
    }
  }
  tickTimer();
  setInterval(tickTimer, 500);

  // ------------------------------------------------------------ Exam lock
  var reasons = JSON.parse(form.getAttribute('data-reasons'));
  var api = '/student/api/attempts/' + attemptId + '/';
  var root = document.documentElement;
  var requestFs = root.requestFullscreen || root.webkitRequestFullscreen;
  // iPhone/iPad browsers have no dependable full screen (typing can close it), so it is skipped there.
  var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var useFs = !isIOS && !!requestFs && !!(document.fullscreenEnabled || document.webkitFullscreenEnabled);
  var fsElement = function () { return document.fullscreenElement || document.webkitFullscreenElement; };
  var token = Date.now().toString(36) + Math.random().toString(36).slice(2, 12);

  function postJson(name, body, signal) {
    return fetch(api + name, {
      method: 'POST', credentials: 'same-origin', keepalive: true, signal: signal,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(body),
    }).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    });
  }

  function cancelExam(reason) {
    // Before the exam is entered, focus and full screen are not set up yet; leaving and going offline count.
    if (submitting || (!armed && (reason === 'focus_lost' || reason === 'fullscreen_exit'))) return;
    cancelled = true;
    submitting = true; // stops autosave, auto-submit and further reports
    var at = Date.now();
    document.getElementById('cancelText').textContent = reasons[reason];
    document.getElementById('cancelScreen').classList.remove('hidden');
    modal.classList.add('hidden');
    gate.classList.add('hidden');
    shell.classList.add('hidden');
    // The beacon is delivered even while the page is closing.
    if (navigator.sendBeacon) navigator.sendBeacon(api + 'violation', new URLSearchParams({ reason: reason, _token: csrf }));
    (function confirmCancel() {
      postJson('violation', { reason: reason, ago: Date.now() - at })
        .then(function (d) { location.replace(d.redirect); })
        .catch(function () {
          document.getElementById('cancelStatus').textContent = 'No connection. This will be recorded when you are back online.';
          setTimeout(confirmCancel, 3000);
        });
    })();
  }

  // The page checks in with the server every few seconds. Going offline cancels at once. Silence is warned
  // about first; after the limit the questions are hidden and the server decides whether it was our downtime.
  var seconds = function (name) { return Number(form.getAttribute(name)) * 1000; };
  var lastContact = Date.now();
  var offlineTimer = null;
  var waitingPings = 0;
  var linkWarning = document.getElementById('linkWarning');
  var waitScreen = document.getElementById('waitScreen');
  function contact() {
    lastContact = Date.now();
    blocked = false;
    linkWarning.classList.add('hidden');
    waitScreen.classList.add('hidden');
  }
  function beat() {
    if (submitting || waitingPings >= 3) return;
    waitingPings++;
    var abort = window.AbortController ? new AbortController() : null;
    var giveUp = setTimeout(function () { if (abort) abort.abort(); }, seconds('data-timeout'));
    postJson('ping', {}, abort ? abort.signal : undefined).then(function (d) {
      if (submitting) return;
      if (!d.ok) { submitting = true; location.replace(d.redirect); return; }
      if (d.deadline) { deadline = d.deadline; skew = d.now - Date.now(); }
      contact();
    }).catch(function () { /* the silence check below handles it */ }).then(function () {
      clearTimeout(giveUp);
      waitingPings--;
    });
  }
  beat();
  setInterval(beat, seconds('data-heartbeat'));
  setInterval(function () {
    if (submitting) return;
    var quiet = Date.now() - lastContact;
    var left = seconds('data-timeout') - quiet;
    if (left <= 0) {
      blocked = true;
      modal.classList.add('hidden');
      linkWarning.classList.add('hidden');
      waitScreen.classList.remove('hidden');
    } else if (quiet >= seconds('data-warn')) {
      document.getElementById('linkWarningText').textContent = 'Slow connection. ' + Math.ceil(left / 1000) + ' seconds left before the exam is cancelled.';
      linkWarning.classList.remove('hidden');
    }
  }, 500);
  window.addEventListener('offline', function () {
    clearTimeout(offlineTimer);
    offlineTimer = setTimeout(function () { if (!navigator.onLine) cancelExam('connection_lost'); }, seconds('data-offline-grace'));
  });
  window.addEventListener('online', function () { clearTimeout(offlineTimer); beat(); });

  function keepAwake() {
    if (navigator.wakeLock) navigator.wakeLock.request('screen').catch(function () {});
  }

  var startBtn = document.getElementById('examStart');
  startBtn.addEventListener('click', function () {
    startBtn.disabled = true;
    var fail = function (title, body) { startBtn.disabled = false; toast('error', title, body); };
    var fs;
    try { fs = useFs && !fsElement() ? requestFs.call(root) : null; } catch (e) { fs = Promise.reject(e); }
    Promise.resolve(fs).then(function () {
      return postJson('begin', { token: token }).then(function (d) {
        if (cancelled) return;
        if (!d.ok) { submitting = true; location.replace(d.redirect); return; }
        mount(d.questions);
        armed = true;
        gate.classList.add('hidden');
        shell.classList.remove('hidden');
        history.pushState({ exam: true }, '');
        keepAwake();
        // The student may have left while the server was answering.
        if (document.hidden) cancelExam('tab_hidden');
        else if (useFs && !fsElement()) cancelExam('fullscreen_exit');
      }, function () { fail('Could not start', 'Check your connection and press Enter exam again.'); });
    }, function () { fail('Full screen was blocked', 'Allow full screen, then press Enter exam again.'); });
  });

  document.addEventListener('visibilitychange', function () { if (document.hidden) cancelExam('tab_hidden'); });
  window.addEventListener('blur', function () {
    // A short pause ignores focus flickers; the exam is cancelled only if focus stays away.
    setTimeout(function () { if (!document.hasFocus()) cancelExam('focus_lost'); }, 1000);
  });
  ['fullscreenchange', 'webkitfullscreenchange'].forEach(function (ev) {
    document.addEventListener(ev, function () {
      if (!useFs || fsElement()) return;
      // Switching tab or app, or closing the page, also drops full screen, and the browser reports that first.
      // Wait a moment so the real reason is the one recorded; the exam is cancelled either way.
      setTimeout(function () { cancelExam(document.hidden ? 'tab_hidden' : 'fullscreen_exit'); }, 600);
    });
  });
  window.addEventListener('pagehide', function () { cancelExam('page_left'); });
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
  window.addEventListener('popstate', function () {
    if (!armed || submitting) return;
    history.pushState({ exam: true }, '');
    toast('error', 'Back is disabled', 'Leaving would cancel your exam. Submit when you are done.');
  });

  ['copy', 'cut', 'paste', 'contextmenu'].forEach(function (ev) {
    form.addEventListener(ev, function (e) {
      if (ev === 'paste' && e.target.tagName === 'TEXTAREA') return; // allow typing tools on own answer
      e.preventDefault();
    });
  });

  // ------------------------------------------------------------ Screenshot / print defence
  // A page cannot truly block the OS screenshot, so this is best-effort: overwrite whatever a
  // capture put on the clipboard, so a PrintScreen grab cannot be pasted and used afterwards.
  function wipeClipboard() {
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(' ');
    } catch (err) { /* clipboard not available; the exam is cancelled regardless */ }
  }
  // Most browsers fire PrintScreen only on keyup, not keydown, so catch it here too.
  document.addEventListener('keyup', function (e) {
    if (!submitting && e.key === 'PrintScreen') { wipeClipboard(); cancelExam('screenshot'); }
  });

  window.addEventListener('beforeunload', function (e) {
    if (submitting) return;
    e.preventDefault();
    e.returnValue = '';
  });

  // ------------------------------------------------------------ Submit
  // An in-page dialog is used because browser pop-ups can close full screen and take focus.
  form.addEventListener('submit', function (e) {
    if (submitting) return;
    e.preventDefault();
    if (!armed) return;
    var answered = refresh();
    var flagged = sections.filter(function (s) { return s.getAttribute('data-flagged') === '1'; }).length;
    var missing = sections.length - answered;
    var msg = '';
    if (missing) msg += '• ' + missing + ' question' + (missing > 1 ? 's are' : ' is') + ' unanswered\n';
    if (flagged) msg += '• ' + flagged + ' marked for review\n';
    msg += 'You cannot change your answers after submitting.';
    document.getElementById('submitSummary').textContent = msg;
    modal.classList.remove('hidden');
  });
  document.getElementById('submitCancel').addEventListener('click', function () { modal.classList.add('hidden'); });
  document.getElementById('submitConfirm').addEventListener('click', function () {
    if (submitting) return;
    if (!navigator.onLine) { toast('error', "You're offline", 'Wait for the connection, then submit. Keep this page open.'); return; }
    submitting = true;
    HTMLFormElement.prototype.submit.call(form);
  });

})();
