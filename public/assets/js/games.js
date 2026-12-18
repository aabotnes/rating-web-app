// Rating games: small helpers. Every page also works without JavaScript.
(() => {
  'use strict';

  // --- Setup: show only the custom scale fields that belong to the chosen scale ------
  document.querySelectorAll('[data-scale]').forEach((box) => {
    const select = box.querySelector('[data-scale-select]');
    if (!select) return;
    box.classList.add('js-scale');
    const sync = () => box.querySelectorAll('[data-scale-for]').forEach((el) => {
      el.classList.toggle('is-shown', el.dataset.scaleFor === select.value);
    });
    select.addEventListener('change', sync);
    sync();
  });

  // Item names: the box grows when several lines are pasted.
  document.querySelectorAll('textarea[data-grow]').forEach((ta) => {
    const grow = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight + 2, 300) + 'px'; };
    ta.addEventListener('input', grow);
    // Enter adds (Shift+Enter for a new line), like a normal one-line field.
    ta.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); ta.form.requestSubmit(); }
    });
  });

  // Picture picked: tick the button (the picture itself is shrunk by app.js before sending).
  document.querySelectorAll('.pic-pick input[type="file"]').forEach((input) => {
    input.addEventListener('change', () => input.closest('.pic-pick').classList.toggle('has-file', input.files.length > 0));
  });

  // --- Rating pad: slider shows its value; a pad is sent only once ---------------------
  document.querySelectorAll('[data-slider]').forEach((range) => {
    const out = range.closest('.pad-slider')?.querySelector('[data-slider-out]');
    const show = () => { if (out) out.textContent = String(range.value).replace('.', document.documentElement.lang === 'nb' ? ',' : '.'); };
    range.addEventListener('input', show);
    show();
  });
  document.querySelectorAll('form[data-pad]').forEach((form) => {
    form.addEventListener('submit', () => {
      setTimeout(() => form.querySelectorAll('button').forEach((b) => { b.disabled = true; }), 0);
    });
  });

  // --- Online games: reload when something changes (another player rated, host moved on) ---
  const poll = document.querySelector('[data-poll]');
  if (poll) {
    let version = poll.dataset.version;
    let busy = false;
    const dirty = () => {
      // Someone is in the middle of picking a score: don't pull the page from under them.
      const active = document.activeElement;
      if (active && active.closest('form') && active.matches('input[type="text"], textarea')) return true;
      return Array.from(document.querySelectorAll('form[data-pad] input[type="radio"]:checked')).length > 0;
    };
    const check = async () => {
      if (busy || document.hidden) return;
      busy = true;
      try {
        const res = await fetch(poll.dataset.poll, { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (res.ok) {
          const data = await res.json();
          if (data.v && data.v !== version) {
            if (!dirty()) { window.location.reload(); return; }
            version = data.v;
          }
        }
      } catch { /* offline for a moment */ }
      busy = false;
    };
    setInterval(check, 3000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
  }

  // --- Results: reveal one place at a time, from the bottom up -----------------------
  const results = document.querySelector('[data-reveal]');
  if (results) {
    const bar = results.querySelector('[data-reveal-bar]');
    const rows = Array.from(results.querySelectorAll('[data-reveal-step]'))
      .sort((a, b) => Number(a.dataset.revealStep) - Number(b.dataset.revealStep));
    results.classList.add('is-revealing');
    rows.forEach((r) => r.classList.add('is-hidden'));
    bar.hidden = false;
    const done = () => {
      results.classList.remove('is-revealing');
      bar.hidden = true;
      rows.forEach((r) => r.classList.remove('is-hidden'));
      window.scrollTo({ top: 0, behavior: 'smooth' });
    };
    let next = 0;
    results.querySelector('[data-reveal-next]').addEventListener('click', () => {
      if (next >= rows.length) { done(); return; }
      const row = rows[next++];
      row.classList.remove('is-hidden');
      row.classList.add('just-revealed');
      row.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (next >= rows.length) {
        results.querySelector('[data-reveal-next]').textContent = '🏆 ' + (results.dataset.revealDone || '🏆');
      }
    });
    results.querySelector('[data-reveal-all]').addEventListener('click', done);
  }
})();
