<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<style>
main.wide.settings.qwen { max-width: 860px; }
.qw-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; font-size: 13px; color: var(--label2); }
.qw-bar .spacer { flex: 1; }
.qw-off { background: var(--red-tint); color: var(--red); border-radius: 12px; padding: 10px 14px; font-size: 14px; margin-bottom: 12px; }
.qw-log { display: flex; flex-direction: column; gap: 10px; margin-bottom: 12px; min-height: 120px; }
.qw-msg { border-radius: 16px; padding: 10px 14px; font-size: 15px; line-height: 1.6; overflow-wrap: anywhere; max-width: 100%; }
.qw-msg.user { align-self: flex-end; background: var(--blue); color: #fff; max-width: 88%; white-space: pre-wrap; }
.qw-msg.assistant { align-self: stretch; background: var(--bg-elev); box-shadow: var(--shadow-sm); }
.qw-msg.assistant p { margin: 0 0 .6em; }
.qw-msg.assistant p:last-child { margin-bottom: 0; }
.qw-msg pre { background: var(--fill); border-radius: 10px; padding: 10px 12px; overflow: auto; font-size: 13px; line-height: 1.45; margin: .4em 0; }
.qw-msg code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .92em; }
.qw-msg :not(pre) > code { background: var(--fill); border-radius: 5px; padding: 1px 5px; }
.qw-msg img { max-width: 140px; max-height: 140px; border-radius: 10px; display: block; margin-top: 6px; }
.qw-think { font-size: 13px; color: var(--label2); margin-bottom: 8px; }
.qw-think summary { cursor: pointer; }
.qw-think div { white-space: pre-wrap; margin-top: 4px; border-left: 2px solid var(--separator); padding-left: 10px; }
.qw-foot { display: flex; gap: 10px; align-items: center; font-size: 12px; color: var(--label2); margin-top: 6px; }
.qw-foot button { border: 0; background: none; color: var(--blue); font: inherit; cursor: pointer; padding: 0; }
.qw-form { position: sticky; bottom: 44px; background: var(--bg); padding: 8px 0 10px; }
.qw-form textarea { width: 100%; box-sizing: border-box; font: inherit; font-size: 16px; line-height: 1.5; border: 1px solid var(--separator); border-radius: 14px; padding: 10px 12px; background: var(--bg-elev); color: var(--label); resize: vertical; }
.qw-row { display: flex; gap: 8px; align-items: center; margin-top: 8px; flex-wrap: wrap; }
.qw-row .spacer { flex: 1; }
.qw-thumbs { display: flex; gap: 6px; flex-wrap: wrap; }
.qw-thumbs span { position: relative; }
.qw-thumbs img { width: 52px; height: 52px; object-fit: cover; border-radius: 8px; display: block; }
.qw-thumbs button { position: absolute; top: -6px; right: -6px; width: 20px; height: 20px; border-radius: 50%; border: 0; background: var(--label); color: var(--bg); font-size: 12px; line-height: 20px; padding: 0; cursor: pointer; }
.qw-set { font-size: 14px; margin-bottom: 12px; }
.qw-set summary { cursor: pointer; color: var(--blue); }
.qw-set .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin: 10px 0; }
.qw-set label { display: block; font-size: 12px; color: var(--label2); margin-bottom: 3px; }
.qw-set textarea, .qw-set input, .qw-set select { width: 100%; box-sizing: border-box; }
.qw-set textarea { font: inherit; font-size: 14px; border: 1px solid var(--separator); border-radius: 10px; padding: 8px 10px; background: var(--bg-elev); color: var(--label); }
</style>
<main class="wide settings qwen">
  <h1><?= esc($m['title']) ?></h1>
  <p class="muted small" style="margin-top:-6px">이 PC의 <?= esc($m['desc']) ?>(<?= esc(trim(($info['params'] ?? '') . ' ' . ($info['quant'] ?? ''))) ?>, Ollama <code><?= esc($model) ?></code>)에 직접 지시합니다. <?= esc($m['note']) ?> 대화와 설정은 이 브라우저에만 저장되고, 모델별로 따로 보관됩니다.</p>
  <?php if (! $info['up']): ?><div class="qw-off">Ollama가 응답하지 않습니다.</div>
  <?php elseif (! $info['installed']): ?><div class="qw-off">모델 <?= esc($model) ?>가 아직 없습니다 (받는 중이거나 만들기 전).</div><?php endif ?>

  <div class="qw-bar">
    <span id="qwState"></span>
    <span class="spacer"></span>
    <button class="btn sm secondary" type="button" id="qwNew">새 대화</button>
    <button class="btn sm secondary" type="button" id="qwUnload" title="GPU와 RAM에서 모델을 내립니다">모델 내리기</button>
  </div>

  <details class="qw-set">
    <summary>설정 (시스템 프롬프트, 샘플링)</summary>
    <label for="qwSystem" style="margin-top:10px">시스템 프롬프트</label>
    <textarea id="qwSystem" rows="4"></textarea>
    <div class="grid">
      <div><label for="qwTemp">temperature</label><input class="input" id="qwTemp" type="number" min="0" max="2" step="0.05"></div>
      <div><label for="qwTopP">top_p</label><input class="input" id="qwTopP" type="number" min="0.05" max="1" step="0.05"></div>
      <div><label for="qwTopK">top_k</label><input class="input" id="qwTopK" type="number" min="1" max="200" step="1"></div>
      <div><label for="qwCtx">컨텍스트</label><select class="input" id="qwCtx"><?php foreach ($ctx as $c): ?><option value="<?= $c ?>"><?= number_format($c) ?></option><?php endforeach ?></select></div>
      <div><label for="qwThink">생각 과정</label><select class="input" id="qwThink"><option value="1">켬 (느리지만 꼼꼼)</option><option value="0">끔 (빠름)</option></select></div>
    </div>
    <button class="btn sm secondary" type="button" id="qwReset">기본값으로</button>
  </details>

  <div class="qw-log" id="qwLog"></div>

  <form class="qw-form" id="qwForm">
    <textarea id="qwInput" rows="3" placeholder="<?= esc($m['title']) ?>에게 지시할 내용 (Enter 전송, Shift+Enter 줄바꿈)"></textarea>
    <div class="qw-row">
      <div class="qw-thumbs" id="qwThumbs"></div>
      <span class="spacer"></span>
      <label class="btn sm secondary" id="qwImgBtn" style="cursor:pointer" hidden>사진<input type="file" id="qwFile" accept="image/*" multiple hidden></label>
      <button class="btn sm secondary" type="button" id="qwStop" hidden>중지</button>
      <button class="btn" type="submit" id="qwSend">보내기</button>
    </div>
  </form>
</main>
<script>
(() => {
  const U = <?= json_encode(rtrim(site_url($key), '/')) ?>, K = <?= json_encode($key) ?>;
  const SYSTEM = <?= json_encode($system, JSON_UNESCAPED_UNICODE) ?>, DEF = <?= json_encode($defaults) ?>;
  let info = <?= json_encode($info) ?>;
  const $ = (id) => document.getElementById(id);
  const log = $('qwLog'), input = $('qwInput');
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const store = { get(k, d) { try { const v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } }, set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode / full */ } } };
  let msgs = store.get(K + '.msgs', []);   // [{role, content, thinking?, stats?}] (pictures are not kept)
  let pics = [], busy = null, cur = null;   // cur: id of the answer being written (the server keeps writing it without the page)

  // small markdown: fenced code, inline code, bold, paragraphs
  const md = (text) => {
    const parts = String(text || '').split(/```/);
    return parts.map((p, i) => {
      if (i % 2) { const nl = p.indexOf('\n'); return '<pre><code>' + esc(nl >= 0 && nl < 20 ? p.slice(nl + 1) : p) + '</code></pre>'; }
      return p.split(/\n{2,}/).filter((x) => x.trim()).map((para) => '<p>' + esc(para.trim())
        .replace(/`([^`\n]+)`/g, '<code>$1</code>').replace(/\*\*([^*\n]+)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>') + '</p>').join('');
    }).join('');
  };

  const settings = () => ({
    system: $('qwSystem').value,
    think: $('qwThink').value === '1',
    options: { temperature: +$('qwTemp').value, top_p: +$('qwTopP').value, top_k: +$('qwTopK').value, min_p: DEF.min_p, repeat_penalty: DEF.repeat_penalty, num_ctx: +$('qwCtx').value },
  });
  const fill = (s) => {
    $('qwSystem').value = s.system ?? SYSTEM; $('qwTemp').value = s.options?.temperature ?? DEF.temperature; $('qwTopP').value = s.options?.top_p ?? DEF.top_p;
    $('qwTopK').value = s.options?.top_k ?? DEF.top_k; $('qwCtx').value = s.options?.num_ctx ?? DEF.num_ctx; $('qwThink').value = s.think === false ? '0' : '1';
  };
  fill(store.get(K + '.set', {}));
  document.querySelector('.qw-set').addEventListener('change', () => store.set(K + '.set', settings()));
  $('qwReset').addEventListener('click', () => { fill({}); store.set(K + '.set', settings()); });

  const state = () => {
    const can = (c) => (info.caps || []).includes(c);
    $('qwState').textContent = !info.up ? 'Ollama 꺼짐' : !info.installed ? '모델 없음' : (info.loaded ? '메모리에 올라와 있음' : '내려가 있음 (첫 답까지 1~2분)')
      + (info.others?.length ? ' · 같이 올라온 모델: ' + info.others.join(', ') : '')
      + (info.held ? ' · 자동 작업 대기 중 (' + new Date(info.held * 1000).toTimeString().slice(0, 5) + '까지 새 질문이 없으면 다시 시작)' : '');
    $('qwImgBtn').hidden = !can('vision');
    $('qwThink').closest('div').hidden = !can('thinking');
  };
  const refresh = async () => { try { info = await (await fetch(U + '/state', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json(); state(); } catch (e) { /* next time */ } };
  state();
  setInterval(() => { if (!document.hidden && !busy) refresh(); }, 30000);

  const bubble = (m, k) => {
    const el = document.createElement('div');
    el.className = 'qw-msg ' + m.role;
    if (m.role === 'user') {
      el.textContent = m.content;
      (m.pics || []).forEach((src) => { const im = document.createElement('img'); im.src = src; el.appendChild(im); });
    } else {
      el.innerHTML = (m.thinking ? `<details class="qw-think"><summary>생각 과정</summary><div>${esc(m.thinking)}</div></details>` : '')
        + `<div class="qw-body">${md(m.content) || '<p class="muted">...</p>'}</div>`
        + `<div class="qw-foot"><span>${esc(m.stats || '')}</span><button type="button" data-copy>복사</button>${k === msgs.length - 1 && !busy ? '<button type="button" data-redo>다시 답하기</button>' : ''}</div>`;
      el.querySelector('[data-copy]').addEventListener('click', () => navigator.clipboard.writeText(m.content));
      el.querySelector('[data-redo]')?.addEventListener('click', () => { msgs.pop(); render(); ask(); });
    }
    return el;
  };
  const render = () => { log.replaceChildren(...msgs.map(bubble)); store.set(K + '.msgs', msgs.map(({ pics, ...m }) => m)); };
  const bottom = () => window.scrollTo({ top: document.documentElement.scrollHeight });
  render();

  const hdr = () => { const c = MV.csrf(); return { 'X-Requested-With': 'XMLHttpRequest', ...(c ? { 'X-CSRF-TOKEN': c.hash } : {}) }; };
  // run: {id, t0} of an answer this page was reading before it was reloaded - it is read again from the server
  const ask = async (run) => {
    const s = settings();
    const body = { messages: msgs.map((m, k) => ({ role: m.role, content: m.content, ...(m.pics && k === msgs.length - 1 ? { images: m.pics } : {}) })), system: s.system, options: s.options };
    if ((info.caps || []).includes('thinking')) body.think = s.think;
    const ans = run ? msgs[msgs.length - 1] : { role: 'assistant', content: '', thinking: '', stats: '쓰는 중...' };
    if (run) { ans.content = ''; ans.thinking = ''; } else msgs.push(ans);
    const id = run ? run.id : [...crypto.getRandomValues(new Uint8Array(8))].map((b) => b.toString(16).padStart(2, '0')).join('');
    body.id = cur = id;
    busy = new AbortController();
    $('qwStop').hidden = false; $('qwSend').disabled = true;
    render(); bottom();
    const el = log.lastElementChild, t0 = run ? run.t0 : Date.now();
    store.set(K + '.run', { id, t0 });
    const paint = () => {
      el.querySelector('.qw-body').innerHTML = md(ans.content) || `<p class="muted">${ans.thinking ? '생각하는 중...' : '모델을 올리는 중...'}</p>`;
      el.querySelector('.qw-foot span').textContent = ans.stats;
      const near = document.documentElement.scrollHeight - window.scrollY - window.innerHeight < 160;
      if (near) bottom();
    };
    let seen = 0, ended = false;   // answer lines read so far (pings not counted): where tail goes on
    const fatal = (m) => Object.assign(new Error(m), { fatal: true });
    const feed = async (r) => {
      if (!r.ok) { let j = null; try { j = await r.json(); } catch (e) { /* not JSON */ } throw fatal(j?.error || 'HTTP ' + r.status); }
      const reader = r.body.getReader(), dec = new TextDecoder();
      let buf = '';
      for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        buf += dec.decode(value, { stream: true });
        let nl;
        while ((nl = buf.indexOf('\n')) >= 0) {
          const line = buf.slice(0, nl).trim(); buf = buf.slice(nl + 1);
          if (!line) continue;
          let j; try { j = JSON.parse(line); } catch (e) { continue; }
          if (j.ping) continue;
          seen++;
          if (j.end) { ended = true; continue; }
          if (j.error) throw fatal(j.error);
          if (j.message) { ans.content += j.message.content || ''; ans.thinking += j.message.thinking || ''; }
          if (j.done) {
            const tps = j.eval_count && j.eval_duration ? (j.eval_count / (j.eval_duration / 1e9)).toFixed(1) + ' tok/s' : '';
            ans.stats = [Math.round((Date.now() - t0) / 1000) + '초', j.eval_count ? j.eval_count + ' 토큰' : '', tps].filter(Boolean).join(' · ');
          } else ans.stats = '쓰는 중... ' + Math.round((Date.now() - t0) / 1000) + '초';
          paint();
        }
      }
    };
    try {
      // the connection may drop (phone locked, another app in front): the server goes on writing, the page reads on from line `seen`
      for (let first = !run; !ended; first = false) {
        try {
          await feed(first
            ? await fetch(U + '/chat', { method: 'POST', signal: busy.signal, body: JSON.stringify(body), headers: { 'Content-Type': 'application/json', ...hdr() } })
            : await fetch(U + '/tail/' + id + '?line=' + seen, { signal: busy.signal, headers: hdr() }));
        } catch (err) {
          if (err.name === 'AbortError' || err.fatal) throw err;
        }
        if (ended) break;
        if (!ans.stats.includes('토큰')) { ans.stats = '다시 연결하는 중... ' + Math.round((Date.now() - t0) / 1000) + '초'; paint(); }
        await new Promise((ok) => setTimeout(ok, 2000));
      }
      if (!ans.stats.includes('토큰')) ans.stats = '중지됨';   // ended without Ollama's last line: stopped from another page or tab
    } catch (err) {
      ans.stats = err.name === 'AbortError' ? '중지함' : '오류: ' + err.message;
    }
    cur = null;
    try { localStorage.removeItem(K + '.run'); } catch (e) { /* private mode */ }
    busy = null;
    $('qwStop').hidden = true; $('qwSend').disabled = false;
    if (!ans.content && !ans.thinking && ans.stats.startsWith('오류')) { msgs.pop(); render(); const e = document.createElement('div'); e.className = 'qw-off'; e.textContent = ans.stats; log.appendChild(e); }
    else render();
    refresh();
  };

  $('qwForm').addEventListener('submit', (e) => {
    e.preventDefault();
    const text = input.value.trim();
    if (busy || (!text && !pics.length)) return;
    msgs.push({ role: 'user', content: text, ...(pics.length ? { pics } : {}) });
    input.value = ''; pics = []; $('qwThumbs').replaceChildren();
    ask();
  });
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && window.innerWidth > 700) { e.preventDefault(); $('qwForm').requestSubmit(); } });
  const stop = () => { if (cur) fetch(U + '/stop/' + cur, { method: 'POST', headers: hdr() }).catch(() => {}); busy?.abort(); };
  $('qwStop').addEventListener('click', stop);
  $('qwNew').addEventListener('click', () => { stop(); msgs = []; render(); input.focus(); });
  { const run = store.get(K + '.run', null); if (run?.id && msgs.length && msgs[msgs.length - 1].role === 'assistant') ask(run); }
  $('qwUnload').addEventListener('click', async () => {
    const c = MV.csrf(), b = new FormData(); if (c) b.append(c.name, c.hash);
    await fetch(U + '/unload', { method: 'POST', body: b, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    setTimeout(refresh, 1500);
  });

  // pictures: shrunk in the browser to 1280px JPEG before they go
  $('qwFile').addEventListener('change', async (e) => {
    for (const f of [...e.target.files].slice(0, 4 - pics.length)) {
      const bmp = await createImageBitmap(f), k = Math.min(1, 1280 / Math.max(bmp.width, bmp.height));
      const cv = document.createElement('canvas'); cv.width = Math.round(bmp.width * k); cv.height = Math.round(bmp.height * k);
      cv.getContext('2d').drawImage(bmp, 0, 0, cv.width, cv.height);
      const url = cv.toDataURL('image/jpeg', 0.85);
      pics.push(url);
      const s = document.createElement('span'); s.innerHTML = `<img src="${url}" alt=""><button type="button" aria-label="빼기">x</button>`;
      s.querySelector('button').addEventListener('click', () => { pics = pics.filter((p) => p !== url); s.remove(); });
      $('qwThumbs').appendChild(s);
    }
    e.target.value = '';
  });
})();
</script>
<?= $this->endSection() ?>
