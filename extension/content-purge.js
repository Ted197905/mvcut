// Deletes the signed-in account's own posts / replies / quotes of a date range from an X search
// (latest first: from:handle until: since: filter:..., composed on MV Cut's page; the profile timeline
// before 1.8.8), through X's own UI (the "..." menu > 삭제 > confirm), the way a person would: scrolling down
// a screen at a time with uneven pauses, a longer breather now and then, deleting one post at a time.
// Nothing goes through X's API directly: direct GraphQL calls got the account flagged as automated (2026-10-27).
// job.to = the newer bound (the walk starts there), job.from = the older bound (0: down to the first post).
// Started from MV Cut's X 관리 page (background.js hands the job over on 'x-ready'); progress goes back
// to that page. Mode 'scan' only counts and lists what would be deleted.

(async () => {
  const job = await chrome.runtime.sendMessage({ type: 'x-purge-ready' });
  if (!job) return;

  const STATUS = /^\/([A-Za-z0-9_]{1,15})\/status\/(\d+)/;
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const jitter = (a, b) => a + Math.random() * (b - a);
  // a person's pace: most pauses short, some long; about one in ten actions gets a breather
  const pause = async (a, b) => { await sleep(jitter(a, b)); if (Math.random() < 0.1) await sleep(jitter(3000, 7000)); };
  // scroll like a wheel / trackpad: a screen or so, in a few steps, sometimes a little back up first
  const scrollDown = async () => {
    if (Math.random() < 0.15) { window.scrollBy({ top: -jitter(80, 240), behavior: 'smooth' }); await sleep(jitter(400, 900)); }
    const total = window.innerHeight * jitter(0.6, 1.3);
    const steps = 3 + Math.floor(Math.random() * 3);
    for (let i = 0; i < steps; i++) { window.scrollBy({ top: total / steps, behavior: 'smooth' }); await sleep(jitter(90, 220)); }
  };
  let stopped = false;
  // the tab going away (closed, reloaded, navigated): the last thing logged, so a tab that "closes by itself" leaves a trace
  window.addEventListener('pagehide', (e) => {
    log('pagehide persisted=' + e.persisted + ' visibility=' + document.visibilityState + ' url=' + location.pathname + location.search.slice(0, 80));
    try { report({ found, deleted, failed, done: false, force: true }); } catch (err) {}   // extension reloaded: nothing to report to
  });
  window.addEventListener('beforeunload', () => { log('beforeunload'); });
  chrome.runtime.onMessage.addListener((m) => {
    if (m && m.type === 'x-purge-stop' && (!m.job || String(m.job) === String(job.id))) { stopped = true; log('stop received'); }
  });

  // every step is logged (console + the server through background.js), so a run that misbehaves can be read back
  let logBuf = [];
  const log = (m) => {
    const line = new Date().toTimeString().slice(0, 8) + ' ' + m;
    console.log('[MV Cut purge]', line);
    logBuf.push(line);
  };
  // the extension was reloaded/updated under this tab: every chrome.* call now throws "Extension context invalidated"
  const dead = (e) => !(chrome.runtime && chrome.runtime.id) || /context invalidated/i.test((e && e.message) || '');
  const report = (data) => {
    const lines = logBuf; logBuf = [];
    try {
      return chrome.runtime.sendMessage({ type: 'x-purge-progress', job: job.id, log: lines, ...data }).catch(() => {});
    } catch (e) {
      if (dead(e)) throw new Error('Extension context invalidated');
      return Promise.resolve();
    }
  };

  const banner = document.createElement('div');
  banner.style.cssText = 'position:fixed;left:50%;top:16px;transform:translateX(-50%);z-index:2147483647;padding:10px 16px;border-radius:10px;'
    + 'font:600 15px system-ui;color:#fff;background:#c77700;box-shadow:0 6px 20px rgba(0,0,0,.3);max-width:80vw';
  document.body.appendChild(banner);
  const say = (t) => { banner.textContent = 'MV Cut 게시물 정리: ' + t; };

  const waitFor = (sel, ms = 20000) => new Promise((resolve, reject) => {
    const hit = document.querySelector(sel);
    if (hit) return resolve(hit);
    const t = setTimeout(() => { ob.disconnect(); reject(new Error(sel + ' 없음')); }, ms);
    const ob = new MutationObserver(() => {
      const el = document.querySelector(sel);
      if (el) { clearTimeout(t); ob.disconnect(); resolve(el); }
    });
    ob.observe(document.documentElement, { childList: true, subtree: true });
  });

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

  const viewer = () => {
    const a = profileLink();
    const h = a && (a.getAttribute('href') || '').replace(/^\//, '');
    return /^[A-Za-z0-9_]{1,15}$/.test(h || '') ? h : '';
  };

  // one timeline article -> {el, id, handle, time, kind, pinned, text}; null for anything that is not a post
  const read = (a) => {
    if (a.parentElement && a.parentElement.closest('article')) return null;
    const t = a.querySelector('time');
    const link = postLink(a);
    const m = link && STATUS.exec(link.getAttribute('href') || '');
    if (!m) return null;
    const social = socialOf(a);
    const head = (a.innerText || '').slice(0, 400);
    const textEl = textOf(a);
    const reply = /(?:Replying to|님에게 보내는 답글)/.test(head);
    const quote = isQuote(a);
    return {
      el: a, id: m[2], handle: m[1], time: (t ? Date.parse(t.getAttribute('datetime')) : idTime(m[2])) / 1000,
      repost: /repost|재게시/i.test(social), pinned: /pinned|고정/i.test(social),
      kind: reply ? 'reply' : (quote ? 'quote' : 'post'),
      text: textEl ? textEl.innerText.slice(0, 200) : '',
    };
  };

  // closes an open "..." menu (X puts a transparent mask behind it; Escape is the fallback)
  const closeMenu = async () => {
    for (let i = 0; i < 3 && document.querySelector('div[role="menu"]'); i++) {
      const mask = document.querySelector('[data-testid="mask"]');
      if (mask) mask.click();
      else for (const t of [document.activeElement, document.body, document]) t && t.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', keyCode: 27, bubbles: true }));
      await sleep(400);
    }
  };

  // deletes the article's post through its menu; true when the confirm sheet was clicked
  const remove = async (r) => {
    await closeMenu();   // a menu left open by the previous try would stack under this one
    // fast: short waits only (user, 2026-11-24: delete quickly, rest when X stops taking deletions)
    r.el.scrollIntoView({ block: 'center' });
    await sleep(jitter(150, 300));
    const caret = r.el.querySelector('button[data-testid="caret"]')
      || [...r.el.querySelectorAll('button[aria-haspopup="menu"][aria-label="더 보기"], button[aria-haspopup="menu"][aria-label="More"]')].find((b) => !inQuote(b, r.el));
    if (!caret) throw new Error('메뉴 버튼 없음');
    caret.click();
    await waitFor('div[role="menu"] [role="menuitem"]', 8000);
    await sleep(jitter(100, 250));
    const menu = Array.from(document.querySelectorAll('div[role="menu"] [role="menuitem"]')).map((x) => (x.innerText || '').trim().split('\n')[0]);
    log('menu ' + r.id + ': ' + menu.slice(0, 6).join(' / '));
    // "삭제하기" / "삭제" / "Delete": \b does not work after Hangul, so match the start of the text only
    const item = Array.from(document.querySelectorAll('div[role="menu"] [role="menuitem"]')).find((x) => /^\s*(삭제|Delete)/.test(x.innerText || ''));
    if (!item) {
      await closeMenu();
      throw new Error('삭제 메뉴 없음 (메뉴: ' + menu.slice(0, 4).join(' / ') + ')');
    }
    item.click();
    // the confirm sheet: the old page's button by its id; on the new page the button of the newest dialog that says 삭제 (not seen
    // while this was written: nothing was deleted to look at it)
    const confirmBtn = () => document.querySelector('[data-testid="confirmationSheetConfirm"]')
      || [...document.querySelectorAll('[role="alertdialog"] button, [role="dialog"] button')].reverse().find((b) => /^(삭제|삭제하기|Delete)$/.test((b.innerText || '').trim()));
    let ok = null;
    for (let i = 0; i < 40 && !(ok = confirmBtn()); i++) await sleep(200);
    if (!ok) throw new Error('삭제 확인 버튼 없음');
    await sleep(jitter(100, 250));
    log('confirm ' + r.id + ': "' + (ok.innerText || '').trim().slice(0, 20) + '"');
    ok.click();
    // the article leaves the timeline; wait for it (or give it 4 s)
    for (let i = 0; i < 20 && document.contains(r.el); i++) await sleep(200);
    const gone = !document.contains(r.el);
    const toast = (document.querySelector('[data-testid="toast"], [role="status"], [role="alert"]') || {}).innerText || '';
    log('result ' + r.id + ': ' + (gone ? 'gone' : 'still on screen') + (toast ? ' toast="' + toast.slice(0, 60) + '"' : ''));
    return gone;
  };

  // X's search shows "결과 없음" when the first page of results is made only of posts that are gone (the ones just
  // deleted): the same until: then looks empty although older posts exist (verified 2026-10-31: until:2026-03-01
  // empty, until:2026-03-01_00:00:00_KST 21 results). The walk therefore pages by until: itself: when the results
  // run out (or come back empty) it reloads the search with until: = the oldest time seen, in X's full time format.
  const fmtUntil = (ts) => {
    const d = new Date(ts * 1000), p = (n) => String(n).padStart(2, '0');
    return d.getUTCFullYear() + '-' + p(d.getUTCMonth() + 1) + '-' + p(d.getUTCDate()) + '_' + p(d.getUTCHours()) + ':' + p(d.getUTCMinutes()) + ':' + p(d.getUTCSeconds()) + '_UTC';
  };
  // the search pages by date only (user, 2026-11-19): until: = the day after `ts` (UTC), so the rest of that day
  // stays in the results; an empty result then steps back a whole day
  const byDate = true;
  const fmtDay = (ts) => new Date((ts + 86400) * 1000).toISOString().slice(0, 10);
  const hop = async (ts, why) => {
    const q = (job.query || '').replace(/\s*until:\S+/g, '') + ' until:' + (byDate ? fmtDay(ts) : fmtUntil(ts));
    const r = await chrome.runtime.sendMessage({ type: 'x-purge-hop', query: q, until: ts, why }).catch(() => null);
    if (!r || !r.ok) { log('hop refused: ' + ((r && r.error) || 'no answer')); return false; }
    log('hop -> ' + q + ' (' + why + ')');
    say('더 오래된 글 찾는 중 (' + fmtUntil(ts).replace('_UTC', ' UTC') + ' 이전)...');
    await sleep(jitter(1500, 3000));
    location.href = 'https://x.com/search?q=' + encodeURIComponent(q) + '&src=typed_query&f=live';
    await sleep(60000);   // the page is leaving; nothing below should run
    return true;
  };

  // No fixed batch any more: delete until X stops taking deletions, then wait RATE_REST and carry on (user, 2026-11-10;
  // before: 50 deletions, then 15 minutes)
  const RATE_REST = 11 * 60 * 1000;
  let batch = 0;   // deletions since the last break (log only)
  const rest = async (why) => {
    log('rest 11 min after ' + batch + ' deletions: ' + why);
    const end = Date.now() + RATE_REST;
    while (!stopped && Date.now() < end) {
      const wait = end - Date.now();
      const until = new Date(end);
      say(why + ': ' + Math.ceil(wait / 60000) + '분 쉬는 중 (' + until.getHours() + ':' + String(until.getMinutes()).padStart(2, '0') + '에 계속)');
      report({ found, deleted, failed, done: false, waiting: Math.ceil(wait / 1000) });
      await sleep(Math.min(wait, 30000));
    }
    batch = 0;
  };
  // a post that was "deleted" but is on screen again, or one that does not leave the screen: X is refusing deletions
  // (the limit) -> 11 minutes off at once, then the post is tried again (twice at most) (user, 2026-10-31)
  const retried = new Map();
  const limited = async (r, it, why) => {
    log('limit? ' + r.id + ': ' + why);
    const n = (retried.get(r.id) || 0) + 1;
    retried.set(r.id, n);
    if (it.ok) deleted--;
    done.delete(r.id);
    const i = items.indexOf(it); if (i >= 0) items.splice(i, 1);
    found--;
    report({ found, deleted, failed, done: false, item: { id: r.id, time: r.time, kind: r.kind, text: r.text, ok: null, error: why + ' (재시도 ' + n + ')' } });
    if (n > 2) {
      const fail = { id: r.id, time: r.time, kind: r.kind, text: r.text, ok: false, error: why + ' - 3번 실패' };
      done.set(r.id, fail); items.push(fail); found++; failed++;
      log('give up ' + r.id);
      return;
    }
    await rest('삭제가 안 먹힘(제한), 11분 대기');
  };

  const kinds = new Set(job.kinds || ['post', 'reply']);
  // a filter:replies search returns replies only; X drops the "Replying to" header (and the parent cell) when the
  // parent post or its author is gone, so such replies looked like plain posts and were skipped (seen 2026-11-02)
  const allReplies = /(^|\s)filter:replies/i.test(String(job.query || ''));   // not "-filter:replies" (posts only)
  const seen = new Set();    // every post id that has been on screen
  const done = new Map();    // id -> item reported
  const items = [];
  let found = 0, deleted = 0, failed = 0, oldest = Infinity, idle = 0, mine = 0;
  let oldestAny = Infinity;   // the oldest post on the page, anyone's (reposts included)
  if (job.resume) {   // the tab was reloaded in the middle (or a hop): carry on, skipping what was handled already
    found = job.resume.found || 0; deleted = job.resume.deleted || 0; failed = job.resume.failed || 0;
    for (const it of job.resume.items || []) { done.set(it.id, it); items.push(it); }
    if (job.resume.oldest) oldest = job.resume.oldest;
  }
  const me = (job.handle || '').toLowerCase();
  log('start job ' + job.id + ' mode=' + job.mode + ' kinds=' + (job.kinds || []).join(',') + ' to=' + job.to + ' from=' + job.from
      + ' hop=' + (job.hop || 0) + (job.resume ? ' resume found=' + found + ' deleted=' + deleted + ' failed=' + failed + ' oldest=' + (isFinite(oldest) ? fmtUntil(oldest) : '-') : '')
      + ' url=' + location.pathname + location.search.slice(0, 160));

  try {
    // a search with nothing in it shows no article at all
    const first = await waitFor('article', 30000).then(() => true, () => false);   // a timeout is "empty", not an error
    await sleep(1000);
    const v = viewer();
    if (!v) throw new Error('X에 로그인되어 있지 않습니다');
    if (v.toLowerCase() !== me) throw new Error('로그인 계정(@' + v + ')이 감시 계정(@' + job.handle + ')과 다릅니다');
    say((job.resume ? '이어서 ' : '') + (job.mode === 'scan' ? '대상 세는 중' : '삭제 중') + ' ...');
    const column = (document.querySelector('[data-testid="primaryColumn"], main') || {}).innerText || '';
    const notice = (column.match(/결과가? 없[^\n]*|No results[^\n]*|다시 시도[^\n]*|Something went wrong[^\n]*|문제가 발생[^\n]*/) || [''])[0];
    log('page ready: articles=' + document.querySelectorAll('article').length + ' viewer=@' + v + (notice ? ' notice="' + notice.slice(0, 40) + '"' : ''));
    report({ found, deleted, failed, done: false, start: true });   // the server gets the start of every run at once
    if (!first) {
      // empty: when posts were handled already the page is the "deleted first page" case -> page by until:; a fresh run
      // steps the until: back a day up to 3 times before taking the empty result at its word
      const base = isFinite(oldest) ? oldest : (job.to || Math.floor(Date.now() / 1000));
      const step = isFinite(oldest) && !byDate ? 1 : 86400;
      if ((job.hop || 0) < 40 && (isFinite(oldest) || (job.hop || 0) < 3) && (!job.from || base - step > job.from)) {
        if (await hop(base - step, 'empty result')) return;
      }
      idle = 99;   // nothing there: the loop below ends at once
      log('empty result accepted (hop=' + (job.hop || 0) + ')');
    }

    while (!stopped && idle < 10) {
      const arts = Array.from(document.querySelectorAll('article'));
      let acted = false, fresh = 0, prev = null;
      for (const a of arts) {
        const r = read(a);
        const before = prev;
        prev = r;
        if (r && !seen.has(r.id)) { seen.add(r.id); fresh++; }   // anything new on screen, mine or not: the page is still loading more
        if (r && r.time < oldestAny) oldestAny = r.time;
        if (!r || r.handle.toLowerCase() !== me || r.repost) continue;
        if (!done.has(r.id) && !seen.has(r.id + ':mine')) { seen.add(r.id + ':mine'); mine++; }
        // in a conversation the post right above (someone else's) is the parent: this one is a reply
        if (r.kind === 'post' && before && before.handle.toLowerCase() !== me) {
          if (sameTalk(cellOf(a), cellOf(before.el))) r.kind = 'reply';
        }
        // 댓글 정리 (filter:replies) deletes replies only; 게시물 정리 (-filter:replies) deletes posts and quotes. Reposts are
        // left alone in both (skipped above: X does not undo old reposts reliably) (user, 2026-11-24)
        if (allReplies && r.kind === 'post') { r.kind = 'reply'; r.orphan = true; }
        if (!r.pinned && r.time < oldest) oldest = r.time;
        const earlier = done.get(r.id);
        if (earlier && earlier.ok === true && job.mode !== 'scan') {   // deleted a moment ago, back on screen: the deletion did not take
          await limited(r, earlier, '삭제한 글이 다시 보임');
          acted = true;
          break;
        }
        if (done.has(r.id) || r.pinned || (job.from && r.time < job.from) || r.time > job.to || !kinds.has(r.kind)) continue;
        const it = { id: r.id, time: r.time, kind: r.kind, text: r.text, ok: null };
        done.set(r.id, it);
        items.push(it);
        found++;
        log('target #' + found + ' ' + r.id + ' ' + fmtUntil(r.time) + ' ' + r.kind + (r.orphan ? ' (no parent shown)' : '') + ' "' + (r.text || '').slice(0, 40).replace(/\s+/g, ' ') + '"');
        if (job.mode === 'scan') {
          report({ found, deleted, failed, last: r.text, done: false, oldest: isFinite(oldest) ? oldest : 0 });
          continue;
        }
        if (stopped) { done.delete(r.id); items.pop(); found--; break; }
        batch++;
        try {
          it.ok = await remove(r);
          if (it.ok) deleted++;
          else { await limited(r, it, '확인을 눌렀는데 화면에서 사라지지 않음'); acted = true; break; }
        } catch (e) {
          it.ok = false; it.error = e.message; failed++;
          log('error ' + r.id + ': ' + e.message);
        }
        say('삭제 ' + deleted + '건' + (failed ? ', 실패 ' + failed : '') + ' ...');
        report({ found, deleted, failed, last: r.text, done: false, item: it, oldest: isFinite(oldest) ? oldest : 0 });
        acted = true;
        await sleep(jitter(300, 700));
        break;   // the timeline shifted: read it again
      }
      if (acted) continue;
      // nothing left on screen: older posts are further down, unless the range is already behind us
      if (job.from && oldest < job.from - 86400 * 3) { log('past the older bound: oldest=' + fmtUntil(oldest)); break; }
      idle = fresh ? 0 : idle + 1;
      if (idle % 3 === 0 || fresh) log('scroll: articles=' + arts.length + ' fresh=' + fresh + ' idle=' + idle + ' mine=' + mine + ' oldest=' + (isFinite(oldest) ? fmtUntil(oldest) : '-') + ' y=' + Math.round(window.scrollY));
      if (idle >= 10) {
        // the results ran out: X search pages only so far; anything older comes with a new search until: the oldest seen
        if (isFinite(oldest) && mine > 0 && (job.hop || 0) < 40 && (!job.from || oldest - 1 > job.from)) {
          report({ found, deleted, failed, done: false, oldest });
          if (await hop(oldest - 1, 'results ran out after ' + mine + ' of mine')) return;
        }
        // nothing of mine on the page, only reposts / other people's posts (2026-11-26: the search for an old range
        // showed one repost and the run ended there): go further back - below the oldest post shown, or one day
        // back when that would not move the search
        const um = /until:(\d{4})-(\d{2})-(\d{2})/.exec(job.query || '');
        if (mine === 0 && um && (job.hop || 0) < 40) {
            const cur = Date.UTC(+um[1], +um[2] - 1, +um[3]) / 1000 - 86400;   // the hop time behind this until: (fmtDay adds a day)
            const next = isFinite(oldestAny) && oldestAny - 1 < cur ? oldestAny - 1 : cur - 86400;
            if (!job.from || next > job.from) {
              report({ found, deleted, failed, done: false, oldest: next });
              if (await hop(next, 'nothing of mine on the page (reposts only)')) return;
            }
        }
        log('end of results (hop=' + (job.hop || 0) + ', mine=' + mine + ')');
        break;
      }
      await scrollDown();
      await sleep(jitter(400, 900));
    }
    const status = stopped ? 'stopped' : 'done';
    log('finish ' + status + ' found=' + found + ' deleted=' + deleted + ' failed=' + failed);
    say(status === 'stopped' ? '중지됨' : (job.mode === 'scan' ? '대상 ' + found + '건' : '끝: 삭제 ' + deleted + '건, 실패 ' + failed + '건'));
    report({ found, deleted, failed, done: true, status, items });
  } catch (e) {
    if (dead(e)) {
      // the job record lives in chrome.storage: a fresh page load asks x-purge-ready and carries on from the resume data
      console.log('[MV Cut purge] extension reloaded, reloading the page to continue');
      say('확장이 새로고침되어 연결이 끊겼습니다. 4초 뒤 페이지를 다시 열어 이어서 합니다.');
      setTimeout(() => location.reload(), 4000);
      return;
    }
    log('fatal: ' + e.message);
    say('오류: ' + e.message);
    report({ found, deleted, failed, done: true, status: 'error', error: e.message, items });
  }
  setTimeout(() => banner.remove(), 15000);
})();
