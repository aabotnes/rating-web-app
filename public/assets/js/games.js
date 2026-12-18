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

  // --- Tier board: tap a tier to place the picked item, tap/drag items to rearrange ------
  document.querySelectorAll('[data-tierboard]').forEach((board) => {
    const save = board.querySelector('[data-tb-save]');
    const tray = board.querySelector('.tb-tray');
    const current = board.querySelector('.tb-chip.is-current');
    let picked = board.querySelector('.tb-chip.is-selected');
    board.classList.add('js-tiers');

    const sync = () => {
      if (save && current) save.disabled = current.querySelector('input').value === '';
      tray.classList.toggle('is-empty', !tray.querySelector('.tb-chip'));
    };
    const pick = (chip) => {
      if (picked) picked.classList.remove('is-selected');
      picked = chip && chip !== picked ? chip : null;
      if (picked) picked.classList.add('is-selected');
      board.classList.toggle('has-pick', !!picked);
    };
    const place = (chip, row) => {
      if (!chip || !row) return;
      const zone = row.querySelector('[data-zone]');
      if (chip.parentElement !== zone) zone.appendChild(chip);
      chip.querySelector('input').value = row.dataset.tierValue;
      board.classList.add('is-dirty');
      chip.classList.remove('just-placed');
      void chip.offsetWidth; // restart the little pop
      chip.classList.add('just-placed');
      pick(null);
      sync();
    };

    let dragged = false;
    board.addEventListener('click', (e) => {
      const chip = e.target.closest('[data-chip]');
      if (chip) {
        e.preventDefault();
        if (dragged) { dragged = false; return; }
        pick(chip);
        return;
      }
      const row = e.target.closest('[data-tier-value]');
      if (row && picked && (e.target.closest('[data-tier-label]') || e.target.closest('[data-zone]') || e.target === row)) {
        e.preventDefault();
        place(picked, row);
      } else if (e.target.closest('[data-tier-label]')) {
        e.preventDefault(); // nothing picked: a label tap does nothing on the board
      }
    });

    // Drag with mouse or finger (pointer events, so it works on phones too).
    board.addEventListener('pointerdown', (e) => {
      const chip = e.target.closest('[data-chip]');
      if (!chip || e.button > 0) return;
      const sx = e.clientX, sy = e.clientY;
      let ghost = null, over = null, lastY = sy;
      // Near the top or bottom of the screen while dragging: scroll, so every tier can be reached.
      const scroller = setInterval(() => {
        if (!ghost) return;
        const edge = 70, h = window.innerHeight;
        if (lastY < edge) window.scrollBy(0, -12);
        else if (lastY > h - edge) window.scrollBy(0, 12);
      }, 16);
      const move = (ev) => {
        if (!ghost) {
          if (Math.hypot(ev.clientX - sx, ev.clientY - sy) < 8) return;
          ghost = chip.cloneNode(true);
          ghost.classList.add('tb-ghost');
          ghost.querySelector('input')?.remove();
          const r = chip.getBoundingClientRect();
          ghost.style.width = r.width + 'px';
          ghost.style.height = r.height + 'px';
          document.body.appendChild(ghost);
          chip.classList.add('is-dragging');
          try { chip.setPointerCapture(ev.pointerId); } catch { /* fine */ }
        }
        ev.preventDefault();
        lastY = ev.clientY;
        ghost.style.left = ev.clientX + 'px';
        ghost.style.top = ev.clientY + 'px';
        const hit = document.elementFromPoint(ev.clientX, ev.clientY)?.closest('[data-tier-value]');
        const row = hit && board.contains(hit) ? hit : null;
        if (row !== over) { over?.classList.remove('is-over'); over = row; over?.classList.add('is-over'); }
      };
      const up = () => {
        chip.removeEventListener('pointermove', move);
        chip.removeEventListener('pointerup', up);
        chip.removeEventListener('pointercancel', up);
        clearInterval(scroller);
        if (!ghost) return;
        ghost.remove();
        chip.classList.remove('is-dragging');
        over?.classList.remove('is-over');
        dragged = true;
        if (over) place(chip, over);
        setTimeout(() => { dragged = false; }, 50);
      };
      chip.addEventListener('pointermove', move);
      chip.addEventListener('pointerup', up);
      chip.addEventListener('pointercancel', up);
    });

    board.addEventListener('submit', (e) => {
      if (e.submitter && e.submitter.hasAttribute('data-tier-label')) { e.preventDefault(); return; }
      setTimeout(() => board.querySelectorAll('button').forEach((b) => { b.disabled = true; }), 0);
    });
    sync();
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
      if (document.querySelector('[data-tierboard].is-dirty, [data-tierboard] .is-dragging')) return true;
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
