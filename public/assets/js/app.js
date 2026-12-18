// AbotRate — small progressive enhancements. Every page also works without JavaScript.
(() => {
  'use strict';

  const i18n = (() => {
    try { return JSON.parse(document.getElementById('i18n')?.textContent || '{}'); } catch { return {}; }
  })();
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const root = document.documentElement;
  const themeIcons = { system: '◐', light: '☀', dark: '☾' };

  // --- Show / hide password -------------------------------------------------
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.password-toggle');
    if (!btn) return;
    const input = document.getElementById(btn.getAttribute('aria-controls'));
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(show));
  });

  // --- Confirm before destructive actions -----------------------------------
  document.addEventListener('submit', (e) => {
    const form = e.target.closest('form[data-confirm]');
    if (form && !window.confirm(form.dataset.confirm)) e.preventDefault();
  });

  // --- Share buttons (phones): the system share sheet for a link -----------------
  document.querySelectorAll('[data-share-target]').forEach((btn) => {
    if (!navigator.share) return;
    btn.hidden = false;
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.shareTarget);
      navigator.share({ title: btn.dataset.shareTitle || document.title, url: input.value }).catch(() => { /* closed */ });
    });
  });

  // --- Copy buttons ----------------------------------------------------------
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.js-copy');
    if (!btn) return;
    const input = document.getElementById(btn.dataset.copyTarget);
    if (!input) return;
    try {
      await navigator.clipboard.writeText(input.value);
    } catch {
      input.select();
      document.execCommand('copy');
    }
    toast(i18n.copied || 'Copied!');
  });

  // --- Remember which folded cards are open (this browser only) --------------
  document.querySelectorAll('details[data-fold]').forEach((d) => {
    const key = `abotvault.fold.${d.dataset.fold}`;
    try { if (localStorage.getItem(key) === '1') d.open = true; } catch { /* storage blocked */ }
    if (location.hash === `#${d.id}` && d.id) d.open = true;
    d.addEventListener('toggle', () => {
      try { localStorage.setItem(key, d.open ? '1' : '0'); } catch { /* storage blocked */ }
    });
  });

  // --- Item list: drag the splitter to make the filters wider or narrower (remembered in this browser) ---
  const splitter = document.querySelector('[data-filters-splitter]');
  if (splitter) {
    const layout = splitter.parentElement;
    const setWidth = (w, save) => {
      const width = Math.round(Math.min(560, Math.max(220, w)));
      layout.style.setProperty('--filters-w', width + 'px');
      splitter.setAttribute('aria-valuenow', String(width));
      if (save) { try { localStorage.setItem('abotvault.filtersWidth', String(width)); } catch { /* storage blocked */ } }
    };
    try { const w = Number(localStorage.getItem('abotvault.filtersWidth')); if (w) setWidth(w, false); } catch { /* storage blocked */ }
    splitter.addEventListener('pointerdown', (e) => {
      if (e.button > 0) return;
      e.preventDefault();
      splitter.setPointerCapture(e.pointerId);
      splitter.classList.add('is-dragging');
      const left = layout.getBoundingClientRect().left;
      const move = (ev) => setWidth(ev.clientX - left - 10, false);
      const up = (ev) => {
        splitter.removeEventListener('pointermove', move);
        splitter.removeEventListener('pointerup', up);
        splitter.removeEventListener('pointercancel', up);
        splitter.classList.remove('is-dragging');
        setWidth(ev.clientX - left - 10, true);
      };
      splitter.addEventListener('pointermove', move);
      splitter.addEventListener('pointerup', up);
      splitter.addEventListener('pointercancel', up);
    });
    splitter.addEventListener('keydown', (e) => {
      const now = parseFloat(getComputedStyle(layout).getPropertyValue('--filters-w')) || 280;
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); setWidth(now + (e.key === 'ArrowRight' ? 20 : -20), true); }
    });
    splitter.addEventListener('dblclick', () => { layout.style.removeProperty('--filters-w'); try { localStorage.removeItem('abotvault.filtersWidth'); } catch { /* storage blocked */ } });
  }

  // --- Profile pictures: click to see them large ------------------------------
  let viewer = null;
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-avatar-full]');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation(); // never also toggle a filter or open something underneath
    if (!viewer) {
      viewer = document.createElement('dialog');
      viewer.className = 'avatar-viewer';
      viewer.append(document.createElement('img'), document.createElement('p'));
      viewer.addEventListener('click', () => viewer.close()); // any click closes; Escape too
      document.body.append(viewer);
    }
    viewer.className = `avatar-viewer c-${btn.dataset.avatarColor || 'slate'}`;
    viewer.querySelector('img').src = btn.dataset.avatarFull;
    viewer.querySelector('img').alt = btn.dataset.avatarName || '';
    viewer.querySelector('p').textContent = btn.dataset.avatarName || '';
    viewer.showModal();
  }, true);

  // --- Profile picture upload: crop to a square and shrink before sending ----------
  // Keeps uploads small and drops photo metadata (such as where it was taken).
  document.querySelectorAll('[data-avatar-input]').forEach((input) => {
    const box = input.closest('.avatar-field')?.querySelector('[data-avatar-preview]');
    input.addEventListener('change', () => {
      const file = input.files?.[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = () => {
        const img = new Image();
        img.onload = () => {
          const size = 400;
          const side = Math.min(img.naturalWidth, img.naturalHeight);
          const canvas = document.createElement('canvas');
          canvas.width = size;
          canvas.height = size;
          const ctx = canvas.getContext('2d');
          ctx.fillStyle = '#fff';
          ctx.fillRect(0, 0, size, size);
          ctx.drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) / 2, side, side, 0, 0, size, size);
          const preview = box?.querySelector('img');
          if (preview) {
            preview.src = canvas.toDataURL('image/jpeg', 0.85);
            preview.hidden = false;
            box.classList.remove('is-empty');
          }
          canvas.toBlob((blob) => {
            if (!blob || typeof DataTransfer === 'undefined') return; // old browser: send the original
            const dt = new DataTransfer();
            dt.items.add(new File([blob], 'avatar.jpg', { type: 'image/jpeg' }));
            input.files = dt.files;
          }, 'image/jpeg', 0.85);
        };
        img.src = reader.result;
      };
      reader.readAsDataURL(file);
    });
  });

  // --- Compact colour picker -------------------------------------------------
  const initColorPicker = (picker) => {
    const summary = picker.querySelector('summary');
    const nameEl = summary.querySelector('.color-current-name');
    const customRadio = picker.querySelector('[data-custom-radio]');
    const customInput = picker.querySelector('[data-custom-input]');
    const customLabel = customRadio?.closest('label');
    const show = () => {
      const checked = picker.querySelector('input[type="radio"]:checked');
      if (!checked) return;
      summary.className = 'color-current';
      if (checked === customRadio) {
        summary.style.setProperty('--c', customInput.value);
        customLabel.classList.add('has-color');
        customLabel.style.setProperty('--c', customInput.value);
        nameEl.textContent = `${i18n.color_custom || 'Custom'} ${customInput.value}`;
      } else {
        summary.style.removeProperty('--c');
        summary.classList.add(`c-${checked.value}`);
        nameEl.textContent = checked.closest('label').title;
      }
    };
    picker.addEventListener('change', (e) => {
      if (e.target === customInput) customRadio.checked = true;
      show();
      if (e.target.type === 'radio' && e.target !== customRadio) picker.open = false;
    });
    customInput?.addEventListener('input', () => { customRadio.checked = true; show(); });
  };
  document.querySelectorAll('[data-color-picker]').forEach(initColorPicker);

  // --- Theme picker in Settings: the current theme follows the pick, then the list closes ----
  document.querySelectorAll('[data-theme-picker]').forEach((picker) => {
    picker.addEventListener('change', (e) => {
      const option = e.target.closest('.theme-option');
      if (!option) return;
      const thumb = option.querySelector('.theme-thumb-wrap, .theme-thumb-split');
      picker.querySelector('.theme-current-thumb').replaceChildren(thumb.cloneNode(true));
      picker.querySelector('.theme-current-name').textContent = option.querySelector('.theme-option-name').textContent;
      picker.open = false;
    });
  });

  // --- Installable app -------------------------------------------------------
  const swUrl = document.querySelector('meta[name="sw-url"]')?.content;
  if (swUrl && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => { navigator.serviceWorker.register(swUrl).catch(() => { /* still works as a website */ }); });
  }
  // Settings → "Install as an app": show the steps that fit this device, and an Install button
  // where the browser offers one (Android, Chrome and Edge on computers).
  let installPrompt = null;
  const installBox = document.querySelector('[data-install]');
  const installBtn = installBox?.querySelector('[data-install-button]');
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    installPrompt = e;
    if (installBtn) installBtn.hidden = false;
  });
  if (installBox) {
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const state = standalone ? 'installed' : (ios ? 'ios' : 'other');
    installBox.querySelectorAll('[data-install-state]').forEach((p) => { p.hidden = p.dataset.installState !== state; });
    installBtn?.addEventListener('click', async () => {
      if (!installPrompt) return;
      installPrompt.prompt();
      await installPrompt.userChoice;
      installPrompt = null;
      installBtn.hidden = true;
    });
  }
  window.addEventListener('appinstalled', () => toast(i18n.app_installed || '✓'));

  // --- Settings → Notifications (admins): push to this device when someone asks for an account ---
  const pushBox = document.querySelector('[data-push]');
  if (pushBox) {
    const btnOn = pushBox.querySelector('[data-push-on]');
    const btnOff = pushBox.querySelector('[data-push-off]');
    const btnTest = pushBox.querySelector('[data-push-test]');
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const canPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    const show = (state) => {
      pushBox.querySelectorAll('[data-push-state]').forEach((p) => { p.hidden = p.dataset.pushState !== state; });
      btnOn.hidden = state !== 'off';
      btnOff.hidden = btnTest.hidden = state !== 'on';
    };
    const post = async (url, data) => {
      const body = new FormData();
      body.append('_csrf', csrf);
      Object.entries(data).forEach(([k, v]) => body.append(k, v));
      const res = await fetch(url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const json = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(String(res.status));
      return json;
    };
    const keyBytes = (b64) => {
      const raw = atob((b64 + '='.repeat((4 - (b64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
      return Uint8Array.from(raw, (c) => c.charCodeAt(0));
    };
    const deviceName = () => {
      const ua = navigator.userAgent;
      const os = /iphone/i.test(ua) ? 'iPhone' : /ipad/i.test(ua) || (ios && !/iphone/i.test(ua)) ? 'iPad'
        : /android/i.test(ua) ? 'Android' : /mac/i.test(ua) ? 'Mac' : /windows/i.test(ua) ? 'Windows' : 'Linux';
      const browser = /edg\//i.test(ua) ? 'Edge' : /firefox/i.test(ua) ? 'Firefox' : /chrome|crios/i.test(ua) ? 'Chrome' : 'Safari';
      return `${os} · ${browser}`;
    };
    const save = (sub) => {
      const json = sub.toJSON();
      return post(pushBox.dataset.subscribeUrl, { endpoint: json.endpoint, p256dh: json.keys.p256dh, auth: json.keys.auth, device: deviceName() });
    };
    const refresh = async () => {
      if (!pushBox.dataset.key) return show('server');
      if (!canPush) return show(ios && !standalone ? 'ios' : 'unsupported');
      if (Notification.permission === 'denied') return show('denied');
      const reg = await navigator.serviceWorker.ready;
      const sub = await reg.pushManager.getSubscription();
      if (sub && Notification.permission === 'granted') {
        save(sub).catch(() => {}); // keeps the server's copy current (it can change, or be removed when a push fails)
        show('on');
      } else {
        show('off');
      }
    };
    btnOn.addEventListener('click', async () => {
      btnOn.disabled = true;
      try {
        if (await Notification.requestPermission() !== 'granted') return refresh();
        const reg = await navigator.serviceWorker.ready;
        let sub = await reg.pushManager.getSubscription();
        sub ??= await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(pushBox.dataset.key) });
        await save(sub);
        show('on');
      } catch {
        toast(i18n.push_failed || '✕');
      } finally {
        btnOn.disabled = false;
      }
    });
    btnOff.addEventListener('click', async () => {
      btnOff.disabled = true;
      try {
        const sub = await (await navigator.serviceWorker.ready).pushManager.getSubscription();
        if (sub) {
          await post(pushBox.dataset.unsubscribeUrl, { endpoint: sub.endpoint });
          await sub.unsubscribe();
        }
        show('off');
      } catch {
        toast(i18n.push_failed || '✕');
      } finally {
        btnOff.disabled = false;
      }
    });
    btnTest.addEventListener('click', async () => {
      btnTest.disabled = true;
      try {
        const res = await post(pushBox.dataset.testUrl, {});
        toast(res.ok ? (i18n.push_test_sent || '✓') : (i18n.push_test_failed || '✕'));
      } catch {
        toast(i18n.push_test_failed || '✕');
      } finally {
        btnTest.disabled = false;
      }
    });
    refresh().catch(() => show('unsupported'));
  }

  // --- Search my vaults (Home) -------------------------------------------
  const wsSearch = document.querySelector('[data-ws-search]');
  if (wsSearch) {
    wsSearch.hidden = false;
    const none = document.querySelector('[data-ws-none]');
    wsSearch.addEventListener('input', () => {
      const q = wsSearch.value.trim().toLowerCase();
      let shown = 0;
      document.querySelectorAll('[data-ws-grid] .ws-item').forEach((item) => {
        item.hidden = q !== '' && !item.dataset.name.includes(q);
        if (!item.hidden) shown++;
      });
      if (none) none.hidden = shown > 0;
    });
  }

  // --- Admin: pick vaults to invite a new member to when approving ------
  document.querySelectorAll('[data-ws-picker]').forEach((picker) => {
    const count = picker.querySelector('[data-ws-count]');
    const filter = picker.querySelector('[data-ws-filter]');
    const none = picker.querySelector('[data-ws-none]');
    picker.addEventListener('change', () => {
      const n = picker.querySelectorAll('input[type="checkbox"]:checked').length;
      count.textContent = String(n);
      count.hidden = n === 0;
    });
    filter?.addEventListener('input', () => {
      const q = filter.value.trim().toLowerCase();
      let shown = 0;
      picker.querySelectorAll('.ws-picker-list li').forEach((li) => {
        li.hidden = q !== '' && !li.dataset.name.includes(q);
        if (!li.hidden) shown++;
      });
      if (none) none.hidden = shown > 0;
    });
    // Enter in the search box must not submit (approve) the form.
    filter?.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
  });

  // --- Close <details> dropdowns when clicking elsewhere or pressing Escape --
  document.addEventListener('click', (e) => {
    document.querySelectorAll('details.dropdown[open]').forEach((d) => {
      if (!d.contains(e.target)) d.removeAttribute('open');
    });
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') document.querySelectorAll('details.dropdown[open]').forEach((d) => d.removeAttribute('open'));
  });

  // --- Live member search in vault settings -------------------------------
  const inviteForm = document.querySelector('form.invite-search');
  if (inviteForm) {
    const input = inviteForm.querySelector('input[type="search"]');
    const list = document.getElementById('invite-results');
    let timer = null;
    let seq = 0;

    const el = (tag, cls, text) => {
      const n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text != null) n.textContent = text;
      return n;
    };

    const render = (results) => {
      list.replaceChildren();
      if (!results.length) {
        list.append(el('li', 'muted small', i18n.no_results || '–'));
        return;
      }
      for (const r of results) {
        const li = el('li', `person c-${r.color}`);
        li.append(el('span', 'dot'));
        const info = el('span', 'person-info');
        info.append(el('strong', null, r.display_name), ' ', el('span', 'muted small', `@${r.username} · ${r.email}`));
        li.append(info);
        if (r.state === 'none') {
          const btn = el('button', 'btn btn-small btn-primary', i18n.invite || 'Invite');
          btn.type = 'button';
          btn.addEventListener('click', () => invite(r, btn));
          li.append(btn);
        } else {
          li.append(el('span', 'pill pill-muted', r.state === 'member' ? i18n.member : i18n.invited));
        }
        list.append(li);
      }
    };

    async function invite(r, btn) {
      btn.disabled = true;
      const body = new FormData();
      body.append('_csrf', csrf);
      body.append('user_id', String(r.id));
      body.append('role', inviteForm.querySelector('[data-invite-role]')?.value || 'editor');
      try {
        const res = await fetch(inviteForm.dataset.invite, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();
        if (!res.ok) throw new Error(data.message || 'Error');
        // Reload so the pending list updates; the success message shows after reload.
        window.location.reload();
      } catch (err) {
        btn.disabled = false;
        toast(err.message);
      }
    }

    const search = async () => {
      const q = input.value.trim();
      const mine = ++seq;
      if (q === '') { list.replaceChildren(); return; }
      const url = new URL(inviteForm.dataset.api, window.location.href);
      url.searchParams.set('q', q);
      url.searchParams.set('vault', inviteForm.dataset.vault);
      try {
        const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();
        if (mine === seq) render(data.results || []);
      } catch { /* keep the old results */ }
    };

    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 200); });
    inviteForm.addEventListener('submit', (e) => { e.preventDefault(); search(); });
  }

  // --- Instant theme switching ----------------------------------------------
  async function saveTheme(theme) {
    applyTheme(theme);
    const body = new FormData();
    body.append('_csrf', csrf);
    body.append('theme', theme);
    try {
      await fetch(document.querySelector('meta[name="prefs-url"]')?.content || 'prefs', {
        method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin',
      });
    } catch { /* the theme is applied locally either way */ }
  }

  function applyTheme(theme) {
    root.dataset.theme = theme;
    document.querySelectorAll('form.js-pref button[name="theme"]').forEach((b) => {
      b.classList.toggle('is-active', b.value === theme);
    });
    const summary = document.querySelector('form.js-pref')?.closest('details')?.querySelector('summary');
    if (summary) summary.textContent = themeIcons[theme] || '◐';
  }

  document.addEventListener('submit', (e) => {
    const form = e.target.closest('form.js-pref');
    if (!form || !e.submitter || e.submitter.name !== 'theme') return;
    e.preventDefault();
    form.closest('details')?.removeAttribute('open');
    saveTheme(e.submitter.value);
  });

  // Only one message at a time: a new one closes any other that is showing.
  function closeMessages() {
    document.querySelectorAll('.toast, .alert-flash').forEach((n) => n.remove());
  }
  function toast(text) {
    closeMessages();
    const t = document.createElement('div');
    t.className = 'toast';
    t.setAttribute('role', 'status');
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'toast-close';
    close.textContent = '✕';
    close.setAttribute('aria-label', i18n.close || '✕');
    close.addEventListener('click', () => t.remove());
    const span = document.createElement('span');
    span.textContent = text;
    t.append(span, close);
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 4000);
  }
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.alert-close');
    if (btn) btn.closest('.alert')?.remove();
  });

    // --- Item form: a new or changed value gets today's date --------------------
  const valuedOn = document.querySelector('[data-valued-on]');
  const valueInput = valuedOn?.form?.querySelector('input[name="estimated_value"]');
  if (valuedOn && valueInput) {
    const first = { value: valueInput.value, date: valuedOn.value };
    let typedDate = false;
    valuedOn.addEventListener('input', () => { typedDate = true; });
    valueInput.addEventListener('input', () => {
      if (typedDate) return;
      const changed = valueInput.value.trim() !== first.value.trim();
      valuedOn.value = !valueInput.value.trim() ? '' : changed ? valuedOn.dataset.today : first.date;
    });
  }

    // --- Item list: filters apply as soon as they change -------------------------
  const filterForm = document.querySelector('form[data-autosubmit]');
  if (filterForm) {
    let timer = null;
    let loading = null;
    // Filters and search update the list in place, so the search box keeps its focus (and the
    // phone its keyboard) while typing. Without scripts the form still works as a normal search.
    const submit = async () => {
      clearTimeout(timer);
      const params = new URLSearchParams();
      new FormData(filterForm).forEach((v, k) => { if (typeof v === 'string' && v !== '') params.append(k, v); });
      const action = new URL(filterForm.action, window.location.href);
      action.search = params.toString();
      loading?.abort();
      const me = new AbortController();
      loading = me;
      document.querySelector('.items-main')?.classList.add('is-loading');
      let html;
      try {
        const res = await fetch(action, { signal: me.signal, credentials: 'same-origin', headers: { Accept: 'text/html' } });
        if (!res.ok || res.redirected) throw new Error(String(res.status));
        html = await res.text();
      } catch (err) {
        if (me.signal.aborted) return;
        window.location.href = action.toString(); // fall back to loading the page
        return;
      }
      if (loading !== me) return;
      loading = null;
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const active = document.activeElement;
      const keep = (el) => el && active && (el === active || el.contains(active));
      // Filter panel: its count, and its fields unless the person is typing in one of them.
      const oldHead = document.querySelector('#filters > summary');
      const newHead = doc.querySelector('#filters > summary');
      if (oldHead && newHead) oldHead.innerHTML = newHead.innerHTML;
      const newForm = doc.querySelector('form[data-autosubmit]');
      if (newForm && !keep(filterForm)) filterForm.innerHTML = newForm.innerHTML;
      filterForm.querySelector('[data-apply]')?.setAttribute('hidden', '');
      // The list: everything but the toolbar, then the toolbar's view links and sort.
      const main = document.querySelector('.items-main');
      const newMain = doc.querySelector('.items-main');
      if (main && newMain) {
        Array.from(main.children).forEach((c) => { if (!c.classList.contains('items-toolbar')) c.remove(); });
        main.append(...Array.from(newMain.children).filter((c) => !c.classList.contains('items-toolbar')));
        const sw = main.querySelector('.view-switch');
        const newSw = newMain.querySelector('.view-switch');
        if (sw && newSw) sw.innerHTML = newSw.innerHTML;
        main.classList.remove('is-loading');
      }
      const title = doc.querySelector('title');
      if (title) document.title = title.textContent;
      history.replaceState(null, '', action.toString());
    };
    const isTyping = (el) => el.matches('input[type="text"], input[type="search"]');
    const onChange = (e) => { if (!isTyping(e.target)) submit(); };
    filterForm.addEventListener('change', onChange);
    filterForm.addEventListener('input', (e) => {
      if (isTyping(e.target)) { clearTimeout(timer); timer = setTimeout(submit, 700); }
    });
    filterForm.addEventListener('submit', (e) => { e.preventDefault(); submit(); });
    document.querySelectorAll(`[form="${filterForm.id}"]`).forEach((el) => {
      el.addEventListener('change', onChange);
      if (el.matches('[data-search]')) {
        el.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(submit, 350); });
        el.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); submit(); } });
      }
    });
    filterForm.querySelector('[data-apply]')?.setAttribute('hidden', '');
    // On phones the filter panel starts closed unless filters are in use.
    if (window.matchMedia('(max-width: 900px)').matches && !filterForm.closest('details').querySelector('.count-hot')) {
      filterForm.closest('details').open = false;
    } else if (window.matchMedia('(min-width: 901px)').matches) {
      filterForm.closest('details').open = true;
    }
  }

  // --- Selects that save themselves (member roles) ---------------------------
  document.querySelectorAll('form[data-autosubmit-select] select').forEach((sel) => {
    sel.addEventListener('change', () => sel.form.submit());
  });

  // --- Item form: add a classification without leaving the form ---------------
  const classSelect = document.querySelector('[data-class-select]');
  const classNewBtn = document.querySelector('[data-class-new]');
  const classAdd = document.querySelector('[data-class-add]');
  if (classSelect && classNewBtn && classAdd) {
    classNewBtn.hidden = false;
    const input = classAdd.querySelector('input');
    const add = classAdd.querySelector('button');
    classNewBtn.addEventListener('click', () => {
      classAdd.hidden = !classAdd.hidden;
      if (!classAdd.hidden) input.focus();
    });
    const create = async () => {
      const name = input.value.trim();
      if (!name) return;
      add.disabled = true;
      const body = new FormData();
      body.append('_csrf', csrf);
      body.append('name', name);
      try {
        const res = await fetch(classAdd.dataset.api, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await res.json();
        if (!res.ok) throw new Error(data.message || 'Error');
        const opt = new Option(name, String(data.id), true, true);
        classSelect.append(opt);
        input.value = '';
        classAdd.hidden = true;
        toast(data.message || '✓');
      } catch (err) {
        toast(err.message);
      } finally {
        add.disabled = false;
      }
    };
    add.addEventListener('click', create);
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); create(); } });
  }

  // --- Item form: manage classifications in a window, so the item being written stays as it is ---
  const classDialog = document.querySelector('[data-class-dialog]');
  const classManage = document.querySelector('[data-class-manage]');
  if (classDialog && classManage && classSelect && typeof classDialog.showModal === 'function') {
    const body = classDialog.querySelector('[data-class-dialog-body]');
    const prepare = () => {
      body.querySelector('.class-fold')?.setAttribute('open', '');
      body.querySelectorAll('[data-color-picker]').forEach(initColorPicker);
    };
    // The item's classification list follows the changes: renamed, added or removed ones.
    const syncSelect = () => {
      const chosen = classSelect.value;
      const first = classSelect.options[0];
      const rows = Array.from(body.querySelectorAll('[data-class-id]'));
      classSelect.replaceChildren(first, ...rows.map((r) => new Option(r.dataset.className, r.dataset.classId)));
      classSelect.value = rows.some((r) => r.dataset.classId === chosen) ? chosen : '';
    };
    const reload = async () => {
      const res = await fetch(classDialog.dataset.src, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
      if (!res.ok) throw new Error(String(res.status));
      body.innerHTML = await res.text();
      prepare();
      syncSelect();
    };
    prepare();
    classManage.addEventListener('click', (e) => {
      if (e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      classDialog.showModal();
    });
    classDialog.querySelector('[data-class-dialog-close]').addEventListener('click', () => classDialog.close());
    classDialog.addEventListener('click', (e) => { if (e.target === classDialog) classDialog.close(); });
    // On the document, after the "are you sure?" check for deletes has had its say.
    document.addEventListener('submit', async (e) => {
      if (!(e.target instanceof HTMLFormElement) || !body.contains(e.target) || e.defaultPrevented) return;
      e.preventDefault();
      const form = e.target;
      const button = form.querySelector('button');
      if (button) button.disabled = true;
      try {
        const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.message || String(res.status));
        await reload();
        toast(data.message || '✓');
      } catch (err) {
        toast(err.message);
        if (button) button.disabled = false;
      }
    });
  }

  // --- Pictures: shrink in the browser before uploading ----------------------------
  // Phone photos are often 5–10 MB; a 1600 px JPEG is plenty and uploads in a moment. Drawing
  // through a canvas also turns the photo the right way up and drops metadata such as GPS position.
  const shrinkImage = (file) => new Promise((resolve) => {
    if (!file.type.startsWith('image/') || typeof createImageBitmap === 'undefined') { resolve(file); return; }
    createImageBitmap(file, { imageOrientation: 'from-image' }).then((bmp) => {
      const max = 1600;
      const scale = Math.min(1, max / Math.max(bmp.width, bmp.height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(bmp.width * scale);
      canvas.height = Math.round(bmp.height * scale);
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(bmp, 0, 0, canvas.width, canvas.height);
      canvas.toBlob((blob) => {
        resolve(blob ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }) : file);
      }, 'image/jpeg', 0.86);
    }).catch(() => resolve(file));
  });
  // --- Picture search: take or choose a picture, made smaller first, then search ---------------
  document.querySelectorAll('[data-picsearch]').forEach((form) => {
    const input = form.querySelector('input[type="file"]');
    const label = form.querySelector('.picsearch-text');
    input.addEventListener('change', async () => {
      const file = input.files?.[0];
      if (!file) return;
      form.classList.add('is-busy');
      if (label) label.textContent = ' ' + (i18n.picsearch_searching || '…');
      try {
        const small = await shrinkImage(file);
        const dt = new DataTransfer();
        dt.items.add(small);
        input.files = dt.files;
      } catch { /* send the picture as it is */ }
      form.submit();
    });
  });
  // --- Item page: add one picture, document or voice memo without opening the editor ----------
  document.querySelectorAll('[data-attach]').forEach((form) => {
    const input = form.querySelector('input[type="file"]');
    const send = async (file) => {
      if (!file || form.classList.contains('is-busy')) return;
      form.classList.add('is-busy');
      const text = form.querySelector('.attach-text, [data-rec-start]');
      if (text) text.textContent = i18n.attach_saving || '…';
      let chosen = file;
      if (form.hasAttribute('data-attach-image')) { try { chosen = await shrinkImage(file); } catch { /* as it is */ } }
      const dt = new DataTransfer();
      dt.items.add(chosen);
      input.files = dt.files;
      form.submit();
    };
    input.addEventListener('change', () => send(input.files?.[0]));
    input.addEventListener('tray:add', (e) => send(e.detail?.[0])); // a finished voice memo
  });

  // Admin: read all pictures now, a batch at a time, with progress.
  const picAdmin = document.querySelector('[data-picsearch-admin]');
  picAdmin?.querySelector('[data-picsearch-index]')?.addEventListener('click', async (e) => {
    const btn = e.currentTarget;
    const count = picAdmin.querySelector('[data-picsearch-count]');
    btn.disabled = true;
    const fill = (tpl, d) => tpl.replace('{indexed}', d.indexed).replace('{total}', d.total);
    try {
      for (;;) {
        const body = new FormData();
        body.append('_csrf', csrf);
        const res = await fetch(picAdmin.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const d = await res.json();
        if (!res.ok) throw new Error(d.message || String(res.status));
        count.textContent = fill(i18n.picsearch_indexing || '{indexed} / {total}', d);
        if (!d.pending || !d.ok) break;
        if (!d.done) break; // nothing could be read this round: stop rather than spin
      }
      count.textContent = i18n.picsearch_done || '✓';
      btn.hidden = true;
    } catch (err) {
      toast(err.message);
      btn.disabled = false;
    }
  });

  // Admin's sample vault: add the items' pictures, documents and memos a batch at a time.
  const sampleFiles = document.querySelector('[data-sample-files]');
  if (sampleFiles) {
    const progress = sampleFiles.querySelector('[data-sample-progress]');
    const btn = sampleFiles.querySelector('[data-sample-continue]');
    const run = async () => {
      btn.disabled = true;
      try {
        for (;;) {
          const body = new FormData();
          body.append('_csrf', csrf);
          const res = await fetch(sampleFiles.dataset.url, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
          const d = await res.json();
          if (!res.ok) throw new Error(d.message || String(res.status));
          progress.textContent = (i18n.sample_progress || '{done} / {total}').replace('{done}', d.total - d.left).replace('{total}', d.total);
          if (!d.left) break;
        }
        progress.textContent = i18n.sample_done || '✓';
        window.location.reload();
      } catch (err) {
        toast(err.message);
        btn.disabled = false;
      }
    };
    sampleFiles.addEventListener('submit', (e) => { e.preventDefault(); run(); });
    run();
  }

  const splitName = (name) => {
    const m = /^(.*)\.([^.]+)$/.exec(name);
    return m && m[1] ? [m[1], m[2].toLowerCase()] : [name, ''];
  };
  const docKind = (ext) => (ext === 'pdf' ? 'pdf'
    : ['doc', 'docx', 'odt', 'rtf', 'txt'].includes(ext) ? 'word'
      : ['xls', 'xlsx', 'ods', 'csv'].includes(ext) ? 'sheet'
        : ['jpg', 'jpeg', 'png', 'webp', 'heic'].includes(ext) ? 'image'
          : ['webm', 'ogg', 'm4a', 'mp3', 'wav'].includes(ext) ? 'audio' : 'other');

  // One picked file (the vault picture): shrink it and show a preview.
  document.querySelectorAll('[data-image-input]:not([data-tray])').forEach((input) => {
    const previews = input.closest('section')?.querySelector('[data-image-previews]');
    input.addEventListener('change', async () => {
      const files = Array.from(input.files || []);
      if (!files.length || typeof DataTransfer === 'undefined') return;
      const out = await Promise.all(files.map(shrinkImage));
      const dt = new DataTransfer();
      out.forEach((f) => dt.items.add(f));
      input.files = dt.files;
      if (previews) {
        previews.replaceChildren(...out.map((f) => {
          const li = document.createElement('li');
          const img = document.createElement('img');
          img.alt = '';
          img.src = URL.createObjectURL(f);
          li.append(img);
          return li;
        }));
        previews.hidden = out.length === 0;
      }
    });
  });

  // Item pictures and documents: every picked file becomes a thumbnail in the editor, where it
  // can be renamed or taken out again before saving. Picking more adds to the ones already there.
  let traysBusy = 0;
  document.querySelectorAll('input[type="file"][data-tray]').forEach((input) => {
    const form = input.form;
    const list = form?.querySelector(`[data-tray-list="${input.dataset.tray}"]`);
    if (!list || typeof DataTransfer === 'undefined') return;
    const isImage = input.hasAttribute('data-image-input');
    const pending = [];
    const sync = () => {
      const dt = new DataTransfer();
      pending.forEach((p) => dt.items.add(p.file));
      input.files = dt.files;
    };
    const render = () => {
      list.querySelectorAll('[data-pending]').forEach((n) => n.remove());
      pending.forEach((p, idx) => {
        const li = document.createElement('li');
        li.className = 'thumb-card is-new' + (isImage ? '' : ' doc-' + docKind(p.ext));
        li.dataset.pending = '';
        const preview = document.createElement('span');
        preview.className = 'thumb-preview' + (isImage ? '' : ' thumb-doc');
        if (isImage) {
          const img = document.createElement('img');
          img.alt = '';
          img.src = p.url;
          img.decoding = 'async';
          p.img = img;
          preview.append(img);
        } else {
          const icon = document.createElement('span');
          icon.className = 'doc-icon';
          icon.setAttribute('aria-hidden', 'true');
          const ext = document.createElement('span');
          ext.className = 'thumb-ext';
          ext.textContent = p.ext.toUpperCase();
          preview.append(icon, ext);
        }
        const row = document.createElement('span');
        row.className = 'thumb-name-row';
        const name = document.createElement('input');
        name.type = 'text';
        name.className = 'thumb-name';
        name.name = input.dataset.trayNames;
        name.value = p.name;
        name.maxLength = 120;
        name.setAttribute('aria-label', i18n.upload_name || 'Name');
        name.addEventListener('input', () => { p.name = name.value; });
        row.append(name);
        if (!isImage && p.ext) {
          const ext = document.createElement('span');
          ext.className = 'muted small';
          ext.textContent = '.' + p.ext;
          row.append(ext);
        }
        const actions = document.createElement('span');
        actions.className = 'thumb-actions';
        const tag = document.createElement('span');
        tag.className = 'pill pill-new';
        tag.textContent = i18n.upload_new || 'New';
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn btn-small btn-danger-outline';
        remove.textContent = i18n.upload_remove || '✕';
        remove.addEventListener('click', () => {
          if (p.url) URL.revokeObjectURL(p.url);
          pending.splice(idx, 1);
          sync();
          render();
        });
        actions.append(tag, remove);
        li.append(preview, row);
        if (!isImage && docKind(p.ext) === 'audio' && p.url) {
          const player = document.createElement('audio');
          player.className = 'thumb-audio';
          player.controls = true;
          player.src = p.url;
          li.append(player);
        }
        li.append(actions);
        list.append(li);
      });
    };
    input.addEventListener('change', () => {
      const picked = Array.from(input.files || []);
      if (!picked.length) { sync(); return; } // a cancelled file dialog must not drop the earlier picks
      addFiles(picked);
    });
    input.addEventListener('tray:add', (e) => addFiles(e.detail || [])); // e.g. a recorded voice memo
    const addFiles = async (picked) => {
      traysBusy++;
      form.querySelector('[data-uploading]')?.removeAttribute('hidden');
      // Show the cards straight away from the picked files; the pictures are made smaller after,
      // one at a time (a phone can run out of memory on many big photos at once).
      const added = picked.map((f) => {
        const [base, ext] = splitName(f.name);
        return { file: f, name: base, ext, url: isImage || docKind(ext) === 'audio' ? URL.createObjectURL(f) : null };
      });
      pending.push(...added);
      sync();
      render();
      if (isImage) {
        for (const p of added) {
          const small = await shrinkImage(p.file);
          if (small === p.file || !pending.includes(p)) continue;
          URL.revokeObjectURL(p.url);
          p.file = small;
          p.url = URL.createObjectURL(small);
          if (p.img) p.img.src = p.url;
        }
        sync();
      }
      traysBusy--;
      if (traysBusy === 0) form.querySelector('[data-uploading]')?.setAttribute('hidden', '');
    };
    form.addEventListener('submit', (e) => {
      if (traysBusy > 0) { e.preventDefault(); toast(i18n.image_wait || '…'); return; }
      if (pending.length) form.querySelector('[data-uploading]')?.removeAttribute('hidden');
    });
  });
  // Saved pictures and documents ticked for removal are dimmed until the form is saved.
  document.addEventListener('change', (e) => {
    const box = e.target instanceof Element ? e.target.closest('[data-remove-toggle]') : null;
    if (box) box.closest('.thumb-card')?.classList.toggle('is-removed', box.checked);
  });

  // Item form mistakes: each wrong field turns red with the reason under it. Before sending, the
  // form is checked by the server without the files, so a mistake never loses picked files.
  const itemForm = document.querySelector('form[data-item-form]');
  if (itemForm) {
    const clearError = (field) => {
      field.classList.remove('has-error');
      field.querySelector('.field-error')?.remove();
      field.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
    };
    const showErrors = (errors) => {
      itemForm.querySelectorAll('.has-error').forEach(clearError);
      let first = null;
      Object.entries(errors || {}).forEach(([key, message]) => {
        const el = itemForm.querySelector(`[name="${CSS.escape(key)}"]`);
        const field = el?.closest('.field, .check');
        if (!el || !field) return;
        const note = document.createElement('small');
        note.className = 'field-error';
        note.id = 'error-' + key;
        note.textContent = message;
        field.classList.add('has-error');
        field.append(note);
        el.setAttribute('aria-invalid', 'true');
        el.setAttribute('aria-describedby', note.id);
        first = first || el;
      });
      if (first) {
        first.scrollIntoView({ block: 'center', behavior: 'smooth' });
        first.focus({ preventScroll: true });
      }
      return first !== null;
    };
    itemForm.addEventListener('input', (e) => {
      const field = e.target instanceof Element ? e.target.closest('.has-error') : null;
      if (field) clearError(field);
    });
    itemForm.addEventListener('change', (e) => {
      const field = e.target instanceof Element ? e.target.closest('.has-error') : null;
      if (field) clearError(field);
    });
    try { showErrors(JSON.parse(itemForm.dataset.fieldErrors || '{}')); } catch { /* nothing to show */ }
    itemForm.querySelectorAll('[data-remove-toggle]:checked').forEach((b) => b.closest('.thumb-card')?.classList.add('is-removed'));

    itemForm.noValidate = true; // the server's messages are clearer than the browser's bubbles
    let checked = false;
    itemForm.addEventListener('submit', async (e) => {
      if (checked || e.defaultPrevented) return;
      e.preventDefault();
      const submitter = e.submitter;
      const body = new FormData(itemForm);
      body.delete('images[]');
      body.delete('documents[]');
      body.set('_validate', '1');
      if (submitter?.name) body.set(submitter.name, submitter.value);
      let result = null;
      try {
        const res = await fetch(itemForm.action, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        result = await res.json();
      } catch {
        result = null; // could not check: let the server handle the real save
      }
      if (result && showErrors(result.errors)) {
        itemForm.querySelector('[data-uploading]')?.setAttribute('hidden', '');
        toast(i18n.fix_fields || '');
        return;
      }
      checked = true;
      if (itemForm.requestSubmit) itemForm.requestSubmit(submitter || undefined); else itemForm.submit();
    });
  }

  // --- Voice memos: record from the microphone into the item's documents ---------------------
  document.querySelectorAll('[data-recorder]').forEach((box) => {
    const input = box.closest('form')?.querySelector(`input[type="file"][data-tray="${box.dataset.tray}"]`);
    if (!input || !window.MediaRecorder || !navigator.mediaDevices?.getUserMedia) return;
    box.hidden = false;
    const startBtn = box.querySelector('[data-rec-start]');
    const live = box.querySelector('[data-rec-live]');
    const time = box.querySelector('[data-rec-time]');
    let rec = null;
    let timer = null;
    const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/webm']
      .find((t) => MediaRecorder.isTypeSupported?.(t)) || '';
    startBtn.addEventListener('click', async () => {
      let stream;
      try {
        stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      } catch {
        toast(i18n.mic_denied || '!');
        return;
      }
      const chunks = [];
      rec = new MediaRecorder(stream, type ? { mimeType: type } : undefined);
      rec.addEventListener('dataavailable', (e) => { if (e.data.size) chunks.push(e.data); });
      rec.addEventListener('stop', () => {
        stream.getTracks().forEach((t) => t.stop());
        clearInterval(timer);
        live.hidden = true;
        startBtn.hidden = false;
        const mime = rec.mimeType || type || 'audio/webm';
        const ext = mime.includes('mp4') ? 'm4a' : mime.includes('ogg') ? 'ogg' : 'webm';
        const d = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        const stamp = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}.${pad(d.getMinutes())}`;
        const file = new File(chunks, `${i18n.memo_name || 'Voice memo'} ${stamp}.${ext}`, { type: mime.split(';')[0] });
        if (file.size) input.dispatchEvent(new CustomEvent('tray:add', { detail: [file] }));
        rec = null;
      });
      rec.start(1000);
      const started = Date.now();
      time.textContent = '0:00';
      timer = setInterval(() => {
        const sec = Math.floor((Date.now() - started) / 1000);
        time.textContent = `${Math.floor(sec / 60)}:${String(sec % 60).padStart(2, '0')}`;
      }, 500);
      startBtn.hidden = true;
      live.hidden = false;
    });
    box.querySelector('[data-rec-stop]').addEventListener('click', () => rec?.stop());
    // Saving while recording keeps what was said so far: stop first, then send.
    box.closest('form').addEventListener('submit', (e) => {
      if (!rec) return;
      e.preventDefault();
      const submitter = e.submitter;
      rec.addEventListener('stop', () => setTimeout(() => box.closest('form').requestSubmit(submitter || undefined), 50), { once: true });
      rec.stop();
    }, true);
  });


  // --- Dictation: a microphone inside each free-text field (language from the person's settings)
  const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  const braveBrowser = !!navigator.brave; // has the feature, but Brave switched off the service behind it
  if (Recognition) {
    const lang = document.documentElement.dataset.speechLang || 'nb-NO';
    let current = null; // { field, recog, button, interim }
    const stop = () => {
      if (!current) return;
      const c = current;
      current = null;
      c.recog.stop();
      c.button.classList.remove('is-live');
      c.button.setAttribute('aria-pressed', 'false');
      c.button.title = i18n.dictate || 'Speak';
      c.interim.textContent = '';
      c.interim.hidden = true;
    };
    const attach = (field) => {
      if (field.closest('.dictate-wrap')) return;
      const wrap = document.createElement('span');
      wrap.className = 'dictate-wrap' + (field.tagName === 'TEXTAREA' ? ' is-area' : '');
      field.before(wrap);
      wrap.append(field);
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'dictate-mic';
      button.title = i18n.dictate || 'Speak';
      button.setAttribute('aria-label', i18n.dictate || 'Speak');
      button.setAttribute('aria-pressed', 'false');
      button.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="M12 14a3 3 0 0 0 3-3V5a3 3 0 1 0-6 0v6a3 3 0 0 0 3 3Zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-3.08A7 7 0 0 0 19 11h-2Z"/></svg>';
      wrap.append(button);
      const interim = document.createElement('small');
      interim.className = 'dictate-interim muted';
      interim.hidden = true;
      wrap.after(interim);

      button.addEventListener('click', () => {
        if (current?.field === field) { stop(); return; }
        if (braveBrowser) { toast(i18n.dictate_unsupported || '!'); return; }
        stop();
        const recog = new Recognition();
        recog.lang = lang;
        recog.continuous = true;
        recog.interimResults = true;
        const me = { field, recog, button, interim };
        current = me;
        recog.addEventListener('result', (e) => {
          let heard = '';
          for (let i = e.resultIndex; i < e.results.length; i++) {
            const r = e.results[i];
            if (r.isFinal) {
              const text = r[0].transcript.trim();
              if (!text) continue;
              const pos = field.selectionStart ?? field.value.length;
              const before = field.value.slice(0, pos);
              const after = field.value.slice(field.selectionEnd ?? pos);
              const glue = before && !/\s$/.test(before) ? ' ' : '';
              const add = glue + (before.trim() === '' || /[.!?]\s*$/.test(before) ? text.charAt(0).toUpperCase() + text.slice(1) : text);
              const room = field.maxLength > 0 ? field.maxLength - before.length - after.length : add.length;
              const fit = add.slice(0, Math.max(0, room));
              field.value = before + fit + after;
              field.selectionStart = field.selectionEnd = pos + fit.length;
              field.dispatchEvent(new Event('input', { bubbles: true }));
            } else {
              heard += r[0].transcript;
            }
          }
          interim.textContent = heard ? '… ' + heard : i18n.dictate_hint || '';
        });
        recog.addEventListener('error', (e) => {
          if (e.error === 'no-speech' || e.error === 'aborted') return; // a pause: keep listening
          // "network" is what Brave (and Chromium without Google's speech service) reports.
          const noService = e.error === 'network' || e.error === 'service-not-allowed' || e.error === 'language-not-supported';
          toast((noService ? i18n.dictate_unsupported : i18n.mic_denied) || '!');
          stop();
        });
        // Browsers end a session after a pause; keep listening until the person taps the microphone again.
        let startedAt = Date.now();
        recog.addEventListener('start', () => { startedAt = Date.now(); });
        recog.addEventListener('end', () => {
          if (current !== me) return;
          if (Date.now() - startedAt < 1000) { toast(i18n.dictate_unsupported || '!'); stop(); return; } // ends at once: not working here
          try { recog.start(); } catch { stop(); }
        });
        try {
          recog.start();
        } catch {
          stop();
          return;
        }
        button.classList.add('is-live');
        button.setAttribute('aria-pressed', 'true');
        button.title = i18n.dictate_stop || 'Stop';
        interim.textContent = i18n.dictate_hint || '';
        interim.hidden = false;
        field.focus();
      });
    };
    document.querySelectorAll('textarea[data-dictate], input[data-dictate]').forEach(attach);
    document.addEventListener('submit', stop, true);
  }

  // A folded section opens by itself when the address points at it (e.g. back from editing a classification).
  document.querySelectorAll('details[data-fold-hash]').forEach((d) => {
    if (window.location.hash === '#' + d.dataset.foldHash) d.open = true;
  });
  document.querySelectorAll('a[href$="#classes"]').forEach((a) => a.addEventListener('click', () => {
    document.querySelector('details[data-fold-hash="classes"]')?.setAttribute('open', '');
  }));

  // Item list: the owner's choice of what the cards show, in a panel at the bottom.
  const cardsArrange = document.querySelector('[data-cards-arrange]');
  if (cardsArrange) {
    cardsArrange.querySelector('[data-cards-close]').addEventListener('click', () => { cardsArrange.open = false; });
    cardsArrange.querySelector('form').addEventListener('submit', () => {
      // The list may have been searched or filtered since the page loaded: come back to it as it is now.
      cardsArrange.querySelector('[data-back-q]').value = window.location.search.replace(/^\?/, '');
    });
  }

  // --- Arrange mode: owners drag a page's cards into order and switch some off for the vault ---
  const arrangeTools = document.querySelector('[data-arrange-tools]');
  if (arrangeTools) {
    const root = document.documentElement;
    const page = arrangeTools.dataset.page;
    const shared = page === 'item'; // the item page's groups trade cards; other zones keep theirs
    const zones = () => Array.from(document.querySelectorAll('.arrange-zone'));
    const blocksOf = (zone) => Array.from(zone.children).filter((n) => n.classList.contains('arrange-block'));
    const active = arrangeTools.querySelector('.arrange-active');
    const startBtn = arrangeTools.querySelector('[data-arrange-start]');
    const setMode = (on) => {
      root.classList.toggle('is-arranging', on);
      root.classList.toggle('arrange-shared', on && shared);
      active.hidden = !on;
      startBtn.hidden = on;
    };
    startBtn.addEventListener('click', () => {
      setMode(true);
      zones()[0]?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    });
    arrangeTools.querySelector('[data-arrange-cancel]').addEventListener('click', () => window.location.reload());

    const send = async (payload) => {
      const res = await fetch(arrangeTools.dataset.url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, Accept: 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
      });
      if (!res.ok) throw new Error(String(res.status));
    };
    arrangeTools.querySelector('[data-arrange-save]').addEventListener('click', async (e) => {
      e.currentTarget.disabled = true;
      const blocks = [];
      zones().forEach((zone) => blocksOf(zone).forEach((b) => blocks.push({
        key: b.dataset.block,
        zone: zone.dataset.zone,
        on: !b.classList.contains('is-off'),
      })));
      try {
        await send({ blocks });
        window.location.reload();
      } catch {
        e.currentTarget.disabled = false;
        toast(i18n.arrange_failed || '!');
      }
    });
    arrangeTools.querySelector('[data-arrange-reset]').addEventListener('click', async () => {
      if (!window.confirm(i18n.arrange_reset_confirm || '?')) return;
      try { await send({ reset: true }); window.location.reload(); } catch { toast(i18n.arrange_failed || '!'); }
    });

    document.addEventListener('change', (e) => {
      const box = e.target instanceof Element ? e.target.closest('[data-arrange-toggle]') : null;
      if (box) box.closest('.arrange-block')?.classList.toggle('is-off', !box.checked);
    });

    // Arrow buttons: up and down within a column; past the end, on to the next column of the editor.
    document.addEventListener('click', (e) => {
      const btn = e.target instanceof Element ? e.target.closest('[data-arrange-move], [data-arrange-swap]') : null;
      if (!btn || !root.classList.contains('is-arranging')) return;
      const block = btn.closest('.arrange-block');
      const zone = block.parentElement;
      const all = zones();
      if (btn.hasAttribute('data-arrange-swap')) {
        const other = all[(all.indexOf(zone) + 1) % all.length];
        other.append(block);
      } else {
        const dir = Number(btn.dataset.arrangeMove);
        const sibling = dir < 0 ? block.previousElementSibling : block.nextElementSibling;
        if (sibling && sibling.classList.contains('arrange-block')) {
          if (dir < 0) sibling.before(block); else sibling.after(block);
        } else if (shared && !block.hasAttribute('data-fixed')) {
          const next = all[all.indexOf(zone) + dir];
          if (next) { if (dir < 0) next.append(block); else next.prepend(block); }
        }
      }
      btn.focus();
      block.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });

    // Dragging by the card's bar, with mouse, pen or finger.
    let drag = null;
    const dropTarget = (zone, x, y) => {
      const others = blocksOf(zone).filter((b) => b !== drag.block);
      const cs = getComputedStyle(zone);
      const grid = cs.display === 'grid' || cs.flexWrap === 'wrap'; // cards side by side in rows
      return others.find((b) => {
        const r = b.getBoundingClientRect();
        if (!grid) return y < r.top + r.height / 2;
        return y < r.top || (y <= r.bottom && x < r.left + r.width / 2);
      }) || null;
    };
    document.addEventListener('pointerdown', (e) => {
      if (!root.classList.contains('is-arranging') || e.button > 0) return;
      const bar = e.target instanceof Element ? e.target.closest('.arrange-bar') : null;
      if (!bar || e.target.closest('button, input, label')) return;
      const block = bar.closest('.arrange-block');
      const r = block.getBoundingClientRect();
      // A see-through copy follows the pointer; the card itself stays as an outline where it will land.
      const ghost = block.cloneNode(true);
      ghost.querySelectorAll('[id], [name]').forEach((el) => { el.removeAttribute('id'); el.removeAttribute('name'); });
      ghost.classList.add('arrange-ghost');
      ghost.setAttribute('aria-hidden', 'true');
      ghost.style.width = r.width + 'px';
      ghost.style.height = Math.min(r.height, window.innerHeight * 0.6) + 'px';
      document.body.append(ghost);
      drag = { block, zone: block.parentElement, pointer: e.pointerId, ghost, dx: e.clientX - r.left, dy: e.clientY - r.top };
      const place = (x, y) => { ghost.style.transform = `translate(${x - drag.dx}px, ${y - drag.dy}px)`; };
      drag.place = place;
      place(e.clientX, e.clientY);
      bar.setPointerCapture(e.pointerId);
      block.classList.add('is-dragging');
      e.preventDefault();
    });
    document.addEventListener('pointermove', (e) => {
      if (!drag || e.pointerId !== drag.pointer) return;
      const { clientX: x, clientY: y } = e;
      drag.place(x, y);
      if (y < 60) window.scrollBy(0, -12); else if (y > window.innerHeight - 60) window.scrollBy(0, 12);
      const candidates = shared && !drag.block.hasAttribute('data-fixed') ? zones() : [drag.zone];
      const zone = candidates.find((z) => {
        const r = z.getBoundingClientRect();
        return x >= r.left - 20 && x <= r.right + 20 && y >= r.top - 40 && y <= r.bottom + 40;
      });
      if (!zone) return;
      const before = dropTarget(zone, x, y);
      if (before) {
        if (before.previousElementSibling !== drag.block) zone.insertBefore(drag.block, before);
      } else if (zone.lastElementChild !== drag.block) {
        zone.append(drag.block);
      }
    });
    const endDrag = (e) => {
      if (!drag || e.pointerId !== drag.pointer) return;
      drag.block.classList.remove('is-dragging');
      drag.ghost.remove();
      drag = null;
    };
    document.addEventListener('pointerup', endDrag);
    document.addEventListener('pointercancel', endDrag);
  }

  // --- Item page: picture gallery and full-screen view --------------------------
  const galleryMain = document.querySelector('[data-gallery-main]');
  const galleryThumbs = Array.from(document.querySelectorAll('[data-gallery-thumb]'));
  const showInGallery = (a) => {
    galleryMain.src = a.href;
    galleryMain.closest('a').href = a.href;
    galleryThumbs.forEach((x) => x.classList.toggle('is-active', x === a));
    a.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
  };
  galleryThumbs.forEach((a) => {
    a.addEventListener('click', (e) => { e.preventDefault(); showInGallery(a); });
  });
  // Full screen: one picture at a time; for an item's pictures, arrows (keys, buttons or a swipe) go
  // to the others, and the large picture on the page follows along.
  let lightbox = null;
  let shots = []; // [{ href, alt, thumb }]
  let at = 0;
  const lbShow = (i) => {
    at = (i + shots.length) % shots.length;
    const img = lightbox.querySelector('img');
    img.src = shots[at].href;
    img.alt = shots[at].alt;
    lightbox.querySelector('.lightbox-caption').textContent = shots.length > 1 ? `${shots[at].alt} · ${at + 1} / ${shots.length}` : '';
    lightbox.classList.toggle('is-single', shots.length < 2);
    if (shots[at].thumb) showInGallery(shots[at].thumb);
  };
  const lbBuild = () => {
    lightbox = document.createElement('dialog');
    lightbox.className = 'lightbox';
    lightbox.innerHTML = '<img alt=""><button type="button" class="lightbox-btn lightbox-prev">‹</button>'
      + '<button type="button" class="lightbox-btn lightbox-next">›</button>'
      + '<button type="button" class="lightbox-btn lightbox-close">✕</button><p class="lightbox-caption"></p>';
    const prev = lightbox.querySelector('.lightbox-prev');
    const next = lightbox.querySelector('.lightbox-next');
    const close = lightbox.querySelector('.lightbox-close');
    prev.setAttribute('aria-label', i18n.prev_picture || 'Previous');
    next.setAttribute('aria-label', i18n.next_picture || 'Next');
    close.setAttribute('aria-label', i18n.close || 'Close');
    prev.addEventListener('click', (e) => { e.stopPropagation(); lbShow(at - 1); });
    next.addEventListener('click', (e) => { e.stopPropagation(); lbShow(at + 1); });
    lightbox.addEventListener('click', () => lightbox.close());
    lightbox.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowLeft') { e.preventDefault(); lbShow(at - 1); }
      if (e.key === 'ArrowRight') { e.preventDefault(); lbShow(at + 1); }
    });
    let startX = null;
    lightbox.addEventListener('touchstart', (e) => { startX = e.touches[0].clientX; }, { passive: true });
    lightbox.addEventListener('touchend', (e) => {
      if (startX === null || shots.length < 2) return;
      const dx = e.changedTouches[0].clientX - startX;
      startX = null;
      if (Math.abs(dx) > 40) { lbShow(at + (dx < 0 ? 1 : -1)); lightbox.dataset.swiped = '1'; }
    });
    lightbox.addEventListener('click', (e) => { if (lightbox.dataset.swiped) { delete lightbox.dataset.swiped; e.stopImmediatePropagation(); } }, true);
    document.body.append(lightbox);
  };
  // Delegated, so it also works on list rows that arrive with a search.
  document.addEventListener('click', (e) => {
    const a = e.target instanceof Element ? e.target.closest('a[data-lightbox]') : null;
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button > 0) return;
    e.preventDefault();
    if (!lightbox) lbBuild();
    const ownAlt = a.querySelector('img')?.alt || '';
    shots = a.dataset.lightbox === 'item' && galleryThumbs.length
      ? galleryThumbs.map((t) => ({ href: t.href, alt: t.querySelector('img')?.alt || '', thumb: t }))
      : [{ href: a.href, alt: ownAlt, thumb: null }];
    const start = Math.max(0, shots.findIndex((x) => x.href === a.href));
    lightbox.showModal();
    lbShow(start);
  });
  // Item table: a click anywhere on a row opens the item, like a card (links and the picture keep their own).
  document.addEventListener('click', (e) => {
    const target = e.target instanceof Element ? e.target : null;
    const row = target?.closest('tr[data-href]');
    if (!row || target.closest('a, button, input, select, label') || window.getSelection()?.toString()) return;
    if (e.ctrlKey || e.metaKey || e.button === 1) window.open(row.dataset.href, '_blank');
    else window.location.href = row.dataset.href;
  });
  // Arrow keys leaf through items on the item page.
  document.addEventListener('keydown', (e) => {
    const target = e.target instanceof Element ? e.target : null;
    if (target?.closest('input, textarea, select, [contenteditable]') || e.altKey || e.ctrlKey || e.metaKey) return;
    const rel = e.key === 'ArrowLeft' ? 'prev' : e.key === 'ArrowRight' ? 'next' : null;
    const link = rel && !document.querySelector('dialog[open]') ? document.querySelector(`.item-nav a[rel="${rel}"]`) : null;
    if (link) window.location.href = link.href;
  });

  window.AbotVault = { toast, csrf, i18n };
})();
