/* Quizora — motion layer for normal pages. Purely visual: the app works the same without it.
   It is deliberately not loaded on the exam screen. */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var calm = document.documentElement.getAttribute('data-motion') === 'reduced';

  // ------------------------------------------------------------ Date and time in the top bar
  var clock = document.querySelector('[data-clock]');
  if (clock) {
    var showTime = function () {
      clock.textContent = new Date().toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true });
    };
    showTime();
    setInterval(showTime, 15000);
  }

  if (calm) return;

  // ------------------------------------------------------------ Numbers count up, rings and bars fill
  function countUp(el) {
    var match = /^(\d+)(%?)$/.exec(el.textContent.trim());
    if (!match || el.children.length) return;
    var target = Number(match[1]);
    if (!target) return;
    var start = null;
    var step = function (now) {
      if (start === null) start = now;
      var t = Math.min(1, (now - start) / 1000);
      el.textContent = Math.round(target * (1 - Math.pow(1 - t, 3))) + match[2];
      if (t < 1) requestAnimationFrame(step);
    };
    el.textContent = '0' + match[2];
    requestAnimationFrame(step);
  }
  function fill(el) {
    var ring = el.classList.contains('ring-score');
    var value = ring ? el.style.getPropertyValue('--p') : el.style.width;
    if (!value) return;
    var set = function (v) { if (ring) el.style.setProperty('--p', v); else el.style.width = v; };
    el.style.transition = 'none';
    set(ring ? '0' : '0%');
    void el.offsetWidth;
    el.style.transition = '';
    requestAnimationFrame(function () { set(value); });
  }
  if (!('IntersectionObserver' in window)) return;
  var watch = function (selector, run) {
    var seen = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        seen.unobserve(entry.target);
        run(entry.target);
      });
    }, { threshold: 0.2 });
    $$(selector).forEach(function (item) { seen.observe(item); });
  };
  watch('.stat-value, .profile-stats b, .ring-score .v', countUp);
  watch('.content .ring-score, .content .progress > span', fill);

  // ------------------------------------------------------------ Cards further down appear as you scroll to them
  var below = $$('.content .card, .content .podium').filter(function (el) {
    return el.getBoundingClientRect().top > window.innerHeight && !el.closest('.stagger');
  });
  var reveal = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (!entry.isIntersecting) return;
      reveal.unobserve(entry.target);
      entry.target.classList.add('reveal-in');
      entry.target.classList.remove('reveal-wait');
      setTimeout(function () { entry.target.classList.remove('reveal-in'); }, 800);
    });
  }, { rootMargin: '0px 0px -40px 0px' });
  below.forEach(function (el) { el.classList.add('reveal-wait'); reveal.observe(el); });
  window.addEventListener('beforeprint', function () { below.forEach(function (el) { el.classList.remove('reveal-wait'); }); });
})();
