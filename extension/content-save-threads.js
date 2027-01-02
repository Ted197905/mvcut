// SAVE button on every Threads post that carries a video or a picture (the feed and a post's own page with its replies).
// Only the post's link goes to MV Cut: Threads plays its videos from blob: addresses, so the server opens the post in
// its headless browser (with the Threads cookies registered in 설정) and downloads what it finds there.
(() => {
  if (window.top !== window) return;

  const POST = /^\/@([\w.]{1,60})\/post\/([\w-]+)/;
  const STALE = 'MV Cut 확장이 업데이트되었습니다. 이 탭을 새로고침하세요.';

  const css = document.createElement('style');
  css.id = 'mvcutThSaveCss';
  css.textContent = `
    .mvcut-thsave { display: inline-flex; align-items: center; height: 26px; margin-left: 10px; padding: 0 11px; border: 0; border-radius: 13px;
      background: #0a84ff; color: #fff; font: 700 12px/26px system-ui, sans-serif; letter-spacing: .04em; cursor: pointer; flex: none; align-self: center; }
    .mvcut-thsave:hover { filter: brightness(1.1); }
    .mvcut-thsave:disabled { opacity: .7; cursor: default; }
    .mvcut-thsave.ok { background: #30a14e; }
    .mvcut-thsave.bad { background: #d93025; }
    .mvcut-thsave.dup { background: #8e8e93; }
    #mvcutToast { position: fixed; right: 18px; bottom: 60px; z-index: 2147483646; max-width: 320px; padding: 10px 14px; border-radius: 12px;
      background: rgba(28,28,30,.96); color: #fff; font: 500 13px/1.45 system-ui, sans-serif; box-shadow: 0 6px 20px rgba(0,0,0,.35); white-space: pre-line; }`;
  document.getElementById('mvcutThSaveCss')?.remove();
  document.documentElement.appendChild(css);
  document.querySelectorAll('.mvcut-thsave').forEach((b) => b.remove());

  let toastTimer = 0;
  const toast = (text, ms = 4000) => {
    let el = document.getElementById('mvcutToast');
    if (!el) { el = document.createElement('div'); el.id = 'mvcutToast'; document.documentElement.appendChild(el); }
    el.textContent = text;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.remove(), ms);
  };

  const send = (msg) => new Promise((resolve) => {
    const t = setTimeout(() => resolve({ ok: false, error: '확장 응답이 없습니다. 이 탭을 새로고침하세요.' }), 30000);
    try {
      if (!chrome.runtime || !chrome.runtime.id) throw new Error(STALE);
      chrome.runtime.sendMessage(msg, (r) => {
        clearTimeout(t);
        resolve(r || { ok: false, error: chrome.runtime.lastError ? chrome.runtime.lastError.message : 'no reply' });
      });
    } catch (e) {
      clearTimeout(t);
      resolve({ ok: false, error: /context invalidated/i.test(e.message) ? STALE : e.message });
    }
  });

  // a post = a [data-pressable-container] block; its link is the one around the time; an icon is known by its <title>
  const icon = (box, re) => [...box.querySelectorAll('[role="button"]')].find((b) => re.test((b.querySelector('svg title') || {}).textContent || b.querySelector('svg')?.getAttribute('aria-label') || ''));
  const readPost = (box) => {
    const link = [...box.querySelectorAll('a[href*="/post/"]')].find((a) => a.querySelector('time') && POST.test(a.getAttribute('href') || ''));
    const m = link && POST.exec(link.getAttribute('href'));
    if (!m) return null;
    // a profile picture is small; anything larger is the post's own picture or a video's cover
    const media = !!box.querySelector('video') || [...box.querySelectorAll('img')].some((i) => i.clientWidth >= 100 && i.clientHeight >= 100);
    if (!media) return null;
    const textEl = [...box.querySelectorAll('span[dir="auto"]')].find((s) => !s.closest('a') && s.innerText.trim().length > 1);
    return { url: 'https://www.threads.com/@' + m[1] + '/post/' + m[2], text: textEl ? textEl.innerText.trim().slice(0, 2000) : '' };
  };

  const state = (btn, cls, label, ms = 2500) => {
    btn.className = 'mvcut-thsave ' + cls; btn.textContent = label;
    setTimeout(() => { btn.className = 'mvcut-thsave'; btn.textContent = 'SAVE'; btn.disabled = false; }, ms);
  };

  const onClick = async (btn, box) => {
    const post = readPost(box);
    if (!post) { toast('이 게시물에서 저장할 미디어를 찾지 못했습니다.'); return; }
    btn.disabled = true; btn.textContent = '...';
    const r = await send({ type: 'save-post', url: post.url, title: '', images: [], video: true, text: post.text });
    if (!r.ok) { state(btn, 'bad', '실패', 4000); toast('MV Cut: ' + (r.error || '저장하지 못했습니다') + (/토큰|token/i.test(r.error || '') ? '\n확장 옵션에서 서버 주소와 토큰을 확인하세요.' : '')); return; }
    if (r.duplicate) { state(btn, 'dup', '있음'); toast(r.pending ? '중복: 지금 받는 중인 링크입니다' : '중복: 이미 받은 링크입니다 - ' + (r.title || '')); return; }
    state(btn, 'ok', '저장됨');
    const n = (r.jobs || [r.job]).length;
    toast('MV Cut에 저장을 요청했습니다 (' + n + '개). 내려받는 중...');
    const started = Date.now();
    const tick = async () => {
      if (Date.now() - started > 180000) { toast('시간이 오래 걸립니다. 라이브러리에서 확인하세요.'); return; }
      const j = await send({ type: 'save-status', job: r.job });
      if (!j.ok) { toast('MV Cut: 상태를 확인하지 못했습니다 (' + (j.error || '') + ')'); return; }
      if (j.status === 'done') { toast('라이브러리에 저장됨: ' + (j.title || '') + (n > 1 ? ' 외 ' + (n - 1) + '개' : ''), 5000); return; }
      if (j.status === 'failed') { toast('가져오기 실패: ' + (j.error || ''), 8000); return; }
      setTimeout(tick, 2000);
    };
    setTimeout(tick, 2500);
  };

  /** Puts a SAVE button after the action icons (좋아요, 답글, 리포스트, 공유하기) of every post with media that lacks one. */
  const decorate = () => {
    for (const box of document.querySelectorAll('[data-pressable-container]')) {
      if (box.querySelector('.mvcut-thsave') || !readPost(box)) continue;
      const like = icon(box, /^(좋아요|좋아요 취소|Like|Unlike)$/), share = icon(box, /^(공유하기|Share)$/);
      if (!like || !share) continue;
      let row = share.parentElement;   // the element that holds both icons is the row
      while (row && row !== box && !row.contains(like)) row = row.parentElement;
      if (!row || row === box) continue;
      const btn = document.createElement('button');
      btn.type = 'button'; btn.className = 'mvcut-thsave'; btn.textContent = 'SAVE'; btn.title = 'MV Cut 라이브러리에 저장';
      btn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); onClick(btn, box); });
      row.appendChild(btn);
    }
  };

  let timer = null;
  const obs = new MutationObserver(() => {
    if (timer) return;
    timer = setTimeout(() => { timer = null; try { decorate(); } catch (e) { /* ignore */ } }, 500);
  });
  const start = () => { obs.observe(document.body, { childList: true, subtree: true }); decorate(); };
  if (document.body) start(); else document.addEventListener('DOMContentLoaded', start);
})();

// SAVE switched off for this browser (MV Cut > 설정 > 크롬 확장 연결): the buttons are hidden
(() => {
  const apply = (d) => {
    const off = !!(d && d.features && d.features.save === false);
    let st = document.getElementById('mvcutSaveOff');
    if (off && !st) {
      st = document.createElement('style'); st.id = 'mvcutSaveOff';
      st.textContent = '#mvcutToast, .mvcut-thsave { display: none !important; }';
      document.documentElement.appendChild(st);
    } else if (!off && st) st.remove();
  };
  try {
    chrome.storage.local.get('device', (s) => apply(s.device));
    chrome.storage.onChanged.addListener((c, area) => { if (area === 'local' && c.device) apply(c.device.newValue); });
  } catch (e) { /* orphaned copy after an update */ }
})();
