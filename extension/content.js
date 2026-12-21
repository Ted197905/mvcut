// Isolated-world script on x.com: collects your own posts from what is rendered (and from
// hook.js), passes them to the service worker, and shows a small cadence pill on the page.
(() => {
  const STATUS = /^\/([A-Za-z0-9_]{1,15})\/status\/(\d+)/;
  const sent = new Set();
  let handle = '';
  let pending = [];
  let flushTimer = null;

  chrome.storage.local.get(['status', 'viewer'], (s) => {
    handle = (s.status && s.status.handle) || s.viewer || '';
  });
  chrome.storage.onChanged.addListener((c) => {
    if (c.status && c.status.newValue) { handle = c.status.newValue.handle || handle; renderPill(c.status.newValue); }
    if (c.local && c.local.newValue) renderPill();
  });

  function queue(posts, src) {
    if (!handle) handle = viewerHandle();
    if (!handle) return; // not yet known whose posts are ours
    for (const p of posts) {
      if (!p || !p.id || !p.handle || !p.time) continue;
      if (p.handle.toLowerCase() !== handle.toLowerCase()) continue;
      const key = p.id + ':' + p.kind + ':' + (p.reply_to || '');
      if (sent.has(key)) continue;
      sent.add(key);
      pending.push(Object.assign({ src }, p));
    }
    if (pending.length && !flushTimer) {
      flushTimer = setTimeout(() => {
        flushTimer = null;
        const batch = pending; pending = [];
        live(() => chrome.runtime.sendMessage({ type: 'posts', posts: batch }).catch(() => {}));
      }, 1200);
    }
  }

  // from hook.js (page world)
  window.addEventListener('message', (e) => {
    if (e.source !== window || !e.data) return;
    if (e.data.__mvx === 'posts') queue(e.data.posts || [], 'api');
    // the list belongs to whoever is signed in; only the watched account's goes to MV Cut
    if (e.data.__mvx === 'scheduled' && Array.isArray(e.data.items)) sendScheduled(e.data.items, 0);
  });

  // X's requests can't be watched (the app keeps its own fetch), so a scheduling action is
  // recognized by the button pressed: post/schedule button, delete confirmation, or opening the list.
  const askSched = () => window.postMessage({ __mvx: 'sched-refresh' }, location.origin);
  document.addEventListener('click', (e) => {
    let b = e.target && e.target.closest && e.target.closest('[data-testid="tweetButton"], [data-testid="tweetButtonInline"], [data-testid="confirmationSheetConfirm"], [data-testid="scheduledConfirmationPrimaryAction"]');
    if (!b) {   // the new page: the button is known by what it says
      const btn = e.target && e.target.closest && e.target.closest('button');
      if (btn && /^(게시|게시하기|모두 게시하기|예약하기|삭제|삭제하기|Post|Post all|Schedule|Delete)$/.test((btn.innerText || '').trim())) b = btn;
    }
    if (!b) return;
    setTimeout(askSched, 2500);
    setTimeout(askSched, 7000);
  }, true);
  let schedPage = false;
  setInterval(() => {
    const on = location.pathname.startsWith('/compose/post/unsent/scheduled');
    if (on && !schedPage) askSched();
    schedPage = on;
  }, 1000);

  function sendScheduled(items, tries) {
    const v = viewerHandle();
    if (!v) { if (tries < 10) setTimeout(() => sendScheduled(items, tries + 1), 2000); return; } // sidebar not rendered yet
    if (!handle) handle = v;
    if (v.toLowerCase() !== handle.toLowerCase()) return;
    let qid = '';
    try { qid = localStorage.getItem('mvx_sched_qid') || ''; } catch (e) { /* ignore */ }
    live(() => chrome.runtime.sendMessage({ type: 'scheduled', items: items.slice(0, 100), viewer: v, qid }).catch(() => {}));
  }

  // X's page of December 2026 (1.16.4) dropped data-testid and <time>. Both forms are read: the post is the first
  // /status/ link outside a quoted block ([data-href]), its time comes from the id (a snowflake), what stood in
  // socialContext is the text above the name, a quote is a block with data-href, and a conversation shares one <li>.
  const inQuote = (el, a) => { const q = el.closest('div[role="link"], [data-href]'); return !!q && q !== a && a.contains(q); };
  const postLink = (a) => { const t = a.querySelector('time'); return (t && t.closest('a')) || [...a.querySelectorAll('a[href*="/status/"]')].find((x) => !inQuote(x, a) && STATUS.test(x.getAttribute('href') || '')); };
  const idTime = (id) => Number((BigInt(id) >> 22n) + 1288834974657n);
  const socialOf = (a) => (a.querySelector('[data-testid="socialContext"]') || {}).innerText || (a.innerText || '').slice(0, 160).split('@')[0];
  const textOf = (a) => a.querySelector('[data-testid="tweetText"]') || [...a.querySelectorAll('[lang]')].find((e) => !inQuote(e, a));
  const isQuote = (a) => a.querySelectorAll('[data-testid="User-Name"]').length > 1 || !!a.querySelector('[data-href*="/status/"]');
  const cellOf = (a) => a.closest('[data-testid="cellInnerDiv"], li');
  const sameTalk = (cell, pcell) => !!cell && !!pcell && (cell === pcell || cell.previousElementSibling === pcell);
  const profileLink = () => document.querySelector('[data-testid="AppTabBar_Profile_Link"], nav a[aria-label="프로필"], nav a[aria-label="Profile"]');

  function viewerHandle() {
    const a = profileLink();
    const h = a && (a.getAttribute('href') || '').replace(/^\//, '');
    return /^[A-Za-z0-9_]{1,15}$/.test(h || '') ? h : '';
  }

  function readArticle(a) {
    if (a.parentElement && a.parentElement.closest('article')) return null;
    const t = a.querySelector('time');
    const link = postLink(a);
    const m = link && STATUS.exec(link.getAttribute('href') || '');
    if (!m) return null;
    const social = socialOf(a);
    const textEl = textOf(a);
    const head = (a.innerText || '').slice(0, 400);
    let replyTo = '';
    const rep = /(?:Replying to|님에게 보내는 답글)/.test(head);
    if (rep) {
      const r = /Replying to\s+@([A-Za-z0-9_]{1,15})/.exec(head) || /@([A-Za-z0-9_]{1,15})\s*님에게 보내는 답글/.exec(head);
      if (r) replyTo = r[1];
    }
    return {
      el: a, id: m[2], handle: m[1], time: t ? t.getAttribute('datetime') : new Date(idTime(m[2])).toISOString(),
      repostedBy: /repost|재게시/i.test(social),
      quote: isQuote(a),
      reply: rep, reply_to: replyTo,
      text: textEl ? textEl.innerText.slice(0, 300) : ''
    };
  }

  function scan() {
    if (!handle) handle = viewerHandle();
    const v = viewerHandle();
    if (gone) return;
    if (v) live(() => chrome.storage.local.set({ viewer: v }).catch(() => {}));
    if (!handle) return;
    const me = handle.toLowerCase();
    const threadPage = /\/with_replies|\/status\//.test(location.pathname);
    const arts = [...document.querySelectorAll('article')];
    const out = [];
    let prev = null;
    for (const a of arts) {
      const r = readArticle(a);
      if (!r) { prev = null; continue; }
      // a repost row shows the original author's post and time, not when you reposted
      if (r.handle.toLowerCase() === me && !r.repostedBy) {
        let kind = r.quote ? 'quote' : 'post';
        let replyTo = r.reply_to;
        if (r.reply) kind = 'reply';
        else if (threadPage && prev && prev.handle.toLowerCase() !== me) {
          // in a conversation the post right above is the parent
          if (sameTalk(cellOf(a), cellOf(prev.el))) { kind = 'reply'; replyTo = prev.handle; }
        }
        out.push({ id: r.id, handle: r.handle, time: r.time, kind, text: r.text, reply_to: replyTo });
      }
      prev = r;
    }
    if (out.length) queue(out, 'dom');

    // "Your post was sent  View" toast right after posting
    const toast = document.querySelector('[data-testid="toast"] a[href*="/status/"], [role="status"] a[href*="/status/"], [role="alert"] a[href*="/status/"]');
    if (toast) {
      const m = STATUS.exec(new URL(toast.href).pathname);
      if (m && m[1].toLowerCase() === me) {
        queue([{ id: m[2], handle: m[1], time: new Date().toISOString(), kind: 'post', text: '' }], 'toast');
      }
    }
  }

  let scanTimer = null;
  const obs = new MutationObserver(() => {
    if (scanTimer) return;
    scanTimer = setTimeout(() => { scanTimer = null; scan(); }, 800);
  });

  // the extension was reloaded or updated: this copy can no longer report anything
  let gone = false;
  // every extension API call goes through here: after a reload they throw synchronously
  function live(fn) {
    if (gone) return;
    try {
      if (!chrome.runtime || !chrome.runtime.id) { dead(); return; }
      fn();
    } catch (e) { dead(); }
  }
  function dead() {
    if (gone) return;
    gone = true;
    obs.disconnect();
    clearInterval(pillTimer);
    const el = document.getElementById('mvx-pill');
    if (el && el.dataset.owner === ownerId) {
      el.textContent = 'MV Cut 확장이 업데이트되었습니다. 이 탭을 새로고침하세요.';
      el.style.background = '#6e6e73';
    }
  }

  // ---- on-page pill: can I post now? ----
  const ownerId = String(Math.random());
  let pill = null;
  let pillTimer = null;
  function fmtHM(ts) {
    const d = new Date(ts * 1000);
    return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
  }
  function renderPill(st) {
    if (gone) return;
    live(() => chrome.storage.local.get(['status', 'local'], (s) => {
      st = st || s.status;
      const loc = s.local;
      if (!document.body) return;
      if (!pill) pill = document.getElementById('mvx-pill');
      if (pill) pill.dataset.owner = ownerId;
      if (!pill) {
        pill = document.createElement('div');
        pill.dataset.owner = ownerId;
        pill.id = 'mvx-pill';
        pill.style.cssText = 'position:fixed;left:16px;bottom:16px;z-index:2147483646;font:600 12px/1.3 -apple-system,BlinkMacSystemFont,"Apple SD Gothic Neo",sans-serif;' +
          'padding:8px 12px;border-radius:999px;box-shadow:0 4px 16px rgba(0,0,0,.18);cursor:pointer;color:#fff;max-width:320px';
        pill.title = 'MV Cut X 관리 - 클릭하면 숨김';
        pill.addEventListener('click', () => { pill.style.display = 'none'; });
        document.body.appendChild(pill);
      }
      const now = Date.now() / 1000;
      const banned = st && st.check && st.check.status === 'banned';
      const nextOk = Math.max((loc && loc.next_ok) || 0, (st && st.timeline && st.timeline.next_ok) || 0);
      let text, bg;
      if (banned) { text = '제한 감지: ' + st.check.summary; bg = '#d70015'; }
      else if (nextOk > now + 30) { text = fmtHM(nextOk) + ' 이후 게시 권장 (' + Math.ceil((nextOk - now) / 60) + '분 남음)'; bg = '#c77700'; }
      else { text = '지금 게시 가능'; bg = '#1d8a3a'; }
      pill.textContent = 'MV Cut · ' + text;
      pill.style.background = bg;
    }));
  }

  function start() {
    obs.observe(document.body, { childList: true, subtree: true });
    scan();
    renderPill();
    pillTimer = setInterval(() => renderPill(), 30000);
  }
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
})();
