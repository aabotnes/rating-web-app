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

  // --- Results: reveal one place at a time, from the bottom up; the top three on a stage ---
  const page = document.querySelector('.results[data-game]');
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Confetti on a canvas over the page (no library).
  const confetti = (opts = {}) => {
    if (calm) return;
    const canvas = document.createElement('canvas');
    canvas.className = 'confetti';
    document.body.appendChild(canvas);
    const ctx = canvas.getContext('2d');
    const dpr = window.devicePixelRatio || 1;
    const size = () => { canvas.width = innerWidth * dpr; canvas.height = innerHeight * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0); };
    size();
    window.addEventListener('resize', size);
    const colors = ['#f6d65b', '#e0457b', '#2b9de0', '#8cc63e', '#f0643c', '#6457d9', '#ffffff'];
    const parts = [];
    const burst = (x, y, n, spread) => {
      for (let i = 0; i < n; i++) {
        const a = -Math.PI / 2 + (Math.random() - 0.5) * spread;
        const v = 7 + Math.random() * 9;
        parts.push({ x, y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, r: Math.random() * Math.PI, vr: (Math.random() - 0.5) * 0.3,
          w: 6 + Math.random() * 6, h: 8 + Math.random() * 8, c: colors[(Math.random() * colors.length) | 0], life: 0 });
      }
    };
    const W = innerWidth, H = innerHeight;
    burst(W * 0.2, H * 0.9, opts.big ? 120 : 60, 1.2);
    burst(W * 0.8, H * 0.9, opts.big ? 120 : 60, 1.2);
    if (opts.big) {
      setTimeout(() => burst(W * 0.5, H * 0.7, 140, 2.2), 450);
      setTimeout(() => { burst(W * 0.1, H * 0.95, 70, 1); burst(W * 0.9, H * 0.95, 70, 1); }, 1100);
    }
    const start = performance.now();
    const tick = (now) => {
      ctx.clearRect(0, 0, innerWidth, innerHeight);
      for (const p of parts) {
        p.life++; p.vy += 0.25; p.vx *= 0.99; p.vy *= 0.99; p.x += p.vx; p.y += p.vy; p.r += p.vr;
        ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.r);
        ctx.fillStyle = p.c; ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h * Math.abs(Math.cos(p.life / 8)));
        ctx.restore();
      }
      if (now - start < 6000 && parts.some((p) => p.y < innerHeight + 40)) requestAnimationFrame(tick);
      else { window.removeEventListener('resize', size); canvas.remove(); }
    };
    requestAnimationFrame(tick);
  };

  // The stage: a card shakes with a drum roll, flips, and shows the place, picture, name and score.
  const stage = (row) => new Promise((resolve) => {
    const rank = Number(row.dataset.rank);
    const medal = { 1: '🥇', 2: '🥈', 3: '🥉' }[rank] || '';
    const el = document.createElement('div');
    el.className = 'stage place-' + rank;
    el.innerHTML = '<div class="stage-inner"><p class="stage-head"></p><div class="stage-card"><div class="stage-front">🥁</div>'
      + '<div class="stage-back"><span class="stage-medal"></span><img class="stage-pic" alt="" hidden><strong class="stage-name"></strong><span class="stage-score"></span></div></div>'
      + '<button type="button" class="btn btn-primary btn-big stage-go" hidden></button></div>';
    el.querySelector('.stage-head').textContent = rank === 1 ? page.dataset.winnerText : page.dataset.placeText.replace('{n}', rank);
    el.querySelector('.stage-medal').textContent = medal;
    el.querySelector('.stage-name').textContent = row.dataset.name;
    el.querySelector('.stage-score').textContent = row.dataset.score;
    if (row.dataset.pic) { const img = el.querySelector('.stage-pic'); img.src = row.dataset.pic; img.hidden = false; }
    const go = el.querySelector('.stage-go');
    go.textContent = page.dataset.continueText;
    document.body.appendChild(el);
    document.body.classList.add('has-stage');
    requestAnimationFrame(() => el.classList.add('is-in'));
    const wait = calm ? 300 : (rank === 1 ? 2600 : 1600);
    setTimeout(() => {
      el.classList.add('is-flipped');
      if (rank === 1) confetti({ big: true });
      else if (!calm) confetti();
      setTimeout(() => { go.hidden = false; go.focus(); }, 500);
    }, wait);
    const close = () => {
      el.classList.remove('is-in');
      document.body.classList.remove('has-stage');
      setTimeout(() => el.remove(), 300);
      resolve();
    };
    go.addEventListener('click', close);
  });

  const results = document.querySelector('[data-reveal]');
  if (results) {
    const bar = results.querySelector('[data-reveal-bar]');
    const nextBtn = results.querySelector('[data-reveal-next]');
    const rows = Array.from(results.querySelectorAll('[data-reveal-step]'))
      .sort((a, b) => Number(a.dataset.revealStep) - Number(b.dataset.revealStep));
    results.classList.add('is-revealing');
    rows.forEach((r) => r.classList.add('is-hidden'));
    bar.hidden = false;
    let busy = false;
    const done = (party) => {
      results.classList.remove('is-revealing');
      bar.hidden = true;
      rows.forEach((r) => r.classList.remove('is-hidden'));
      results.querySelector('.podium')?.classList.add('is-rising');
      window.scrollTo({ top: 0, behavior: 'smooth' });
      if (party) setTimeout(() => confetti({ big: true }), 700);
    };
    let next = 0;
    nextBtn.addEventListener('click', async () => {
      if (busy) return;
      if (next >= rows.length) { done(false); return; }
      const row = rows[next++];
      const rank = Number(row.dataset.rank);
      if (rank >= 1 && rank <= 3) {
        busy = true;
        await stage(row);
        busy = false;
      }
      row.classList.remove('is-hidden');
      row.classList.add('just-revealed');
      row.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (next >= rows.length) {
        nextBtn.textContent = '🏆 ' + (results.dataset.revealDone || '');
      }
    });
    results.querySelector('[data-reveal-all]').addEventListener('click', () => done(true));
  } else if (page && page.hasAttribute('data-finished')) {
    // Results without the step-by-step reveal (e.g. players on their own phones): the podium rises
    // with a burst of confetti, the first time this game's results are opened on this device.
    page.querySelector('.podium')?.classList.add('is-rising');
    const key = 'celebrated-' + page.dataset.game;
    let seen = false;
    try { seen = localStorage.getItem(key) === '1'; localStorage.setItem(key, '1'); } catch { /* private mode */ }
    if (!seen) setTimeout(() => confetti({ big: true }), 900);
  }
  // Tap the podium for another round of confetti.
  document.querySelector('[data-celebrate]')?.addEventListener('click', () => confetti({ big: true }));
})();
