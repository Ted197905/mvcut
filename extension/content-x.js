// Fills the compose modal with the post text and attaches the files (up to 4 with a video, up to 20 photos); a thread's other
// posts go into post boxes added under the first (job.parts, 1.12.0). The schedule time is set; "예약하기" stays for the user
// unless the job says submit.

(async () => {
  const job = await chrome.runtime.sendMessage({ type: 'x-ready' });
  if (!job) return;

  const waitFor = (sel, ms = 25000) => new Promise((resolve, reject) => {
    const hit = document.querySelector(sel);
    if (hit) return resolve(hit);
    const t = setTimeout(() => { ob.disconnect(); reject(new Error('작성 창을 찾지 못했습니다')); }, ms);
    const ob = new MutationObserver(() => {
      const el = document.querySelector(sel);
      if (el) { clearTimeout(t); ob.disconnect(); resolve(el); }
    });
    ob.observe(document.documentElement, { childList: true, subtree: true });
  });

  const toast = (text, bad) => {
    const el = document.createElement('div');
    el.textContent = text;
    el.style.cssText = 'position:fixed;left:50%;bottom:28px;transform:translateX(-50%);z-index:2147483647;'
      + 'padding:10px 16px;border-radius:10px;font:600 14px system-ui;color:#fff;'
      + 'background:' + (bad ? '#d93025' : '#1d9bf0') + ';box-shadow:0 6px 20px rgba(0,0,0,.3)';
    document.body.appendChild(el);
    setTimeout(() => el.remove(), bad ? 8000 : 3500);
  };

  const load = async (f) => {
    try {
      const r = await fetch(f.url);
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return await r.blob();
    } catch (e) {
      const r = await chrome.runtime.sendMessage({ type: 'fetch-file', url: f.url });
      if (!r || !r.ok) throw new Error('파일을 불러오지 못했습니다: ' + ((r && r.error) || e.message));
      const bin = atob(r.b64);
      const buf = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) buf[i] = bin.charCodeAt(i);
      return new Blob([buf], { type: f.mime });
    }
  };

  // X's composer of December 2026 (1.16.4): plain <textarea> boxes in the dialog (React: the value goes in through the
  // native setter and an input event), buttons known by their labels, a calendar and a time field for the schedule.
  // The composer before it (a rich editor with data-testid everywhere) is no longer handled.
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const BOXES = 'div[role="dialog"] textarea';
  const setVal = (el, v) => {
    const proto = el instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, v);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  };
  const fillText = async (text, box) => {
    if (!text) return;
    box = box || await waitFor(BOXES);
    box.focus();
    setVal(box, text);
    await sleep(400);
    if (!box.value.trim()) throw new Error('글을 넣지 못했습니다: ' + text.slice(0, 20));
  };
  const byLabel = (...labels) => labels.map((l) => 'div[role="dialog"] button[aria-label="' + l + '"]').join(', ');
  const byText = (root, re) => Array.from(root.querySelectorAll('button')).find((x) => re.test((x.innerText || '').trim()));
  // waits while X uploads the files (the button stays disabled meanwhile)
  const enabled = async (find, ms) => {
    const until = Date.now() + ms;
    for (;;) {
      const el = typeof find === 'string' ? document.querySelector(find) : find();
      if (el && el.getAttribute('aria-disabled') !== 'true' && !el.disabled) return el;
      if (Date.now() > until) throw new Error('버튼이 눌리지 않습니다 (파일 올리는 중일 수 있음)');
      await sleep(400);
    }
  };
  // "다른 게시물 추가" puts an empty box at the end; the order is checked again (checkOrder) before anything is scheduled
  const addPost = async (text) => {
    const before = document.querySelectorAll(BOXES).length;
    (await enabled(byLabel('다른 게시물 추가', 'Add another post', 'Add post'), 180000)).click();
    const until = Date.now() + 8000;
    let box = null;
    while (!box) {
      const all = Array.from(document.querySelectorAll(BOXES));
      if (all.length > before) box = all.find((x) => !x.value.trim());
      if (!box && Date.now() > until) throw new Error('답글 칸이 추가되지 않았습니다');
      if (!box) await sleep(200);
    }
    await sleep(350);
    await fillText(text, box);
    await sleep(350);
  };
  const norm = (t) => String(t).replace(/\s+/g, '').slice(0, 18);
  const checkOrder = (texts) => {
    const got = Array.from(document.querySelectorAll(BOXES)).map((x) => norm(x.value));
    if (got.length !== texts.length || texts.some((t, i) => norm(t) !== got[i])) throw new Error('타래 순서가 맞지 않습니다. 작성창을 확인하세요 (예약하지 않았습니다).');
  };

  // the schedule screen (its own dialog over the composer): the day is a button named "2026년 12월 25일 목요일", the time a time field.
  // Its "예약하기" is not pressed here.
  const schedBox = () => { const t = document.querySelector('div[role="dialog"] input[type="time"]'); return t && t.closest('div[role="dialog"]'); };
  const setSchedule = async (at) => {
    const d = new Date(at * 1000);   // shown in this browser's time zone, as X's own screen does
    (await waitFor(byLabel('예약 게시물', 'Schedule post', 'Schedule'))).click();
    await waitFor('div[role="dialog"] input[type="time"]');
    await sleep(500);
    const want = d.getFullYear() + '년 ' + (d.getMonth() + 1) + '월 ' + d.getDate() + '일';
    const dayBtn = () => Array.from(schedBox().querySelectorAll('button')).find((x) => (x.getAttribute('aria-label') || '').startsWith(want + ' ') && !x.disabled);
    for (let i = 0; i < 14 && !dayBtn(); i++) {
      const next = schedBox().querySelector('button[aria-label="다음 달"], button[aria-label="Next month"]');
      if (!next) break;
      next.click();
      await sleep(450);
    }
    const day = dayBtn();
    if (!day) throw new Error(want + ' 날짜 칸이 없습니다');
    day.click();
    await sleep(400);
    const hm = String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    const time = schedBox().querySelector('input[type="time"]');
    time.focus();
    setVal(time, hm);
    await sleep(300);
    time.blur();
    await sleep(500);
    if (schedBox().querySelector('input[type="time"]').value !== hm) throw new Error('시각 값을 넣지 못했습니다');
  };
  const composerOpen = () => !!document.querySelector(BOXES);

  try {
    await fillText(job.text);
    const files = job.files || [{ url: job.url, filename: job.filename, mime: job.mime }];
    if (files.length) {
      // the compose modal, not the inline composer behind it
      const input = await waitFor('div[role="dialog"] input[type="file"]');
      const blobs = await Promise.all(files.map(load));
      const dt = new DataTransfer();
      files.forEach((f, i) => dt.items.add(new File([blobs[i]], f.filename, { type: f.mime })));
      input.files = dt.files;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
    const parts = Array.isArray(job.parts) ? job.parts : [];
    if (parts.length) {
      await sleep(700);
      for (const part of parts) await addPost(part);
      checkOrder([job.text, ...parts]);
    }
    let scheduled = false;
    if (job.at) {
      // X's own schedule screen: the date/time selects, then "확인"; the post itself stays for the user ("예약하기")
      await new Promise((r) => setTimeout(r, 1500));
      try {
        await setSchedule(job.at);
        scheduled = true;
        job.note = '예약 시각을 ' + job.note.replace(/^예약 시각 /, '').replace(/로 지정하고 예약하세요.*$/, '') + '로 맞춰 두었습니다. 날짜와 시각을 확인하고 "예약하기"를 누르세요.';
      } catch (e) {
        toast('예약 시각을 자동으로 넣지 못했습니다: ' + e.message, true);
      }
    }
    if (job.note) {
      const el = document.createElement('div');   // stays until closed: the scheduled time to set
      el.textContent = job.note + '  (클릭하면 닫힘)';
      el.style.cssText = 'position:fixed;left:50%;top:16px;transform:translateX(-50%);z-index:2147483647;padding:10px 16px;border-radius:10px;'
        + 'font:600 15px system-ui;color:#fff;background:#c77700;box-shadow:0 6px 20px rgba(0,0,0,.3);cursor:pointer';
      el.onclick = () => el.remove();
      // gone by itself once the composer closes (posted, scheduled or dismissed), and after 5 minutes at the latest
      const until = Date.now() + 5 * 60 * 1000;
      const watch = setInterval(() => {
        if (!el.isConnected) return clearInterval(watch);
        if (Date.now() > until || !composerOpen()) { el.remove(); clearInterval(watch); }
      }, 1000);
      document.body.appendChild(el);
    }
    const what = '본문' + (parts.length ? ', 답글 ' + parts.length + '개' : '') + (files.length ? ', 파일 ' + files.length + '개' : '');
    if (job.submit && scheduled) {
      // the last step too: only with the schedule time set. The schedule screen's own "예약하기" first; if the composer
      // then still stands with a button that says 예약, that one as well (never one that says 게시).
      if (parts.length) checkOrder([job.text, ...parts]);
      await sleep(900 + Math.random() * 900);
      (await enabled(() => schedBox() && byText(schedBox(), /^(예약하기|Schedule)$/), 300000)).click();
      const until = Date.now() + 30000;
      let again = false;
      while (composerOpen()) {
        if (Date.now() > until) throw new Error('"예약하기"를 눌렀지만 작성창이 닫히지 않았습니다. 화면을 확인하세요.');
        const box = document.querySelector(BOXES).closest('div[role="dialog"]');
        const btn = !schedBox() && !again && Date.now() > until - 26000 && byText(box, /^(예약하기|모두 예약하기|Schedule|Schedule all)$/);
        if (btn && !btn.disabled) { again = true; btn.click(); }
        await sleep(400);
      }
      toast(what + '를 예약했습니다. 이 탭은 곧 닫힙니다.');
      chrome.runtime.sendMessage({ type: 'x-done' }).catch(() => {});
      return;
    }
    toast(what + '를 올렸습니다. ' + (job.note ? '예약 시각을 확인하고 예약하세요.' : '확인 후 직접 게시하세요.'));
  } catch (e) {
    toast('MV Cut: ' + e.message, true);
  }
})();
