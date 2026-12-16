<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<style>
main.avc { max-width: none; padding: 16px 20px 80px; }
.avc-bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 12px; }
.avc-bar input { width: 220px; font: inherit; font-size: 16px; padding: 8px 12px; border: 1px solid var(--separator); border-radius: 10px; background: var(--bg-elev); color: var(--label); }
.avc-st { font-size: 13px; color: var(--label2); }
.avc-info { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 12px; margin-bottom: 12px; }
.avc-box { background: var(--bg-elev); box-shadow: var(--shadow-sm); border-radius: 14px; padding: 12px 14px; min-width: 0; }
.avc-box h3 { margin: 0 0 8px; font-size: 13px; color: var(--label2); font-weight: 600; }
.avc-box pre { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; font: inherit; font-size: 14px; line-height: 1.6; max-height: 360px; overflow: auto; }
.avc-pick { display: inline-flex; gap: 6px; align-items: center; cursor: pointer; }
.avc-frames { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 12px; }
.avc-frames .avc-box { padding: 8px; }
.avc-frames h3 { display: flex; gap: 8px; align-items: baseline; }
.avc-frames h3 a { font-weight: 400; color: var(--blue); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.avc-copy { margin-bottom: 12px; }
.avc-copy[hidden] { display: none; }
.avc-row { display: grid; grid-template-columns: 150px 1fr; gap: 10px; align-items: start; width: 100%; padding: 8px 10px; border: 0; border-radius: 8px; background: none; color: var(--label); font: inherit; font-size: 14px; line-height: 1.5; text-align: left; cursor: pointer; }
.avc-row:hover { background: var(--fill, rgba(127,127,127,.12)); }
.avc-row b { font-weight: 600; font-size: 12px; color: var(--label2); padding-top: 2px; }
.avc-row span { overflow-wrap: anywhere; white-space: pre-wrap; }
.avc-row.done b::after { content: ' - 복사됨'; color: var(--blue); }
.avc-cover { margin-bottom: 12px; }
.avc-cover[hidden] { display: none; }
.avc-crop { position: relative; display: inline-block; max-width: 100%; line-height: 0; touch-action: none; user-select: none; cursor: crosshair; }
.avc-crop img { max-width: 100%; max-height: 70vh; border-radius: 8px; -webkit-user-drag: none; }
.avc-sel { position: absolute; border: 2px solid #fff; box-shadow: 0 0 0 9999px rgba(0,0,0,.5); cursor: move; box-sizing: border-box; }
.avc-sel i { position: absolute; width: 16px; height: 16px; background: #fff; border: 1px solid #0006; border-radius: 50%; }
.avc-sel i[data-h=nw] { left: -9px; top: -9px; cursor: nwse-resize; } .avc-sel i[data-h=ne] { right: -9px; top: -9px; cursor: nesw-resize; }
.avc-sel i[data-h=sw] { left: -9px; bottom: -9px; cursor: nesw-resize; } .avc-sel i[data-h=se] { right: -9px; bottom: -9px; cursor: nwse-resize; }
.avc-cropwrap { overflow: hidden; border-radius: 8px; display: inline-block; max-width: 100%; }
.avc-refs { display: flex; gap: 6px 18px; flex-wrap: wrap; margin: -4px 4px 12px; font-size: 13px; }
.avc-refs:empty { display: none; }
.avc-refs a { color: var(--blue); }
.avc-nfo { margin-top: 12px; }
.avc-nfo .avc-bar input { width: min(460px, 100%); }
.nfo-row { border-top: 1px solid var(--separator); padding: 10px 2px; }
.nfo-head { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 14px; }
.nfo-head b { overflow-wrap: anywhere; font-weight: 600; }
.nfo-head .tag { font-size: 12px; padding: 1px 8px; border-radius: 999px; background: rgba(127,127,127,.15); color: var(--label2); }
.nfo-head .tag.on { background: rgba(52,199,89,.18); color: #1f8a3b; }
.nfo-head .st { font-size: 12px; color: var(--label2); }
.nfo-head button { padding: 4px 10px; font-size: 13px; }
.nfo-actors { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
.nfo-actor { display: flex; gap: 6px; align-items: center; padding: 4px 6px; border-radius: 10px; background: rgba(127,127,127,.08); }
.nfo-actor img { width: 40px; height: 40px; object-fit: cover; border-radius: 8px; background: rgba(127,127,127,.2); }
.nfo-actor input { font: inherit; font-size: 13px; padding: 4px 8px; border: 1px solid var(--separator); border-radius: 8px; background: var(--bg-elev); color: var(--label); width: 150px; }
.nfo-actor input.th { width: 220px; color: var(--label2); }
.nfo-actor button { border: 0; background: none; color: var(--label2); cursor: pointer; font-size: 16px; }
.avc-frames iframe { width: 100%; height: 640px; border: 0; border-radius: 10px; background: #fff; }
</style>
<main class="avc">
  <h1>품번 검색</h1>
  <form class="avc-bar" id="avcForm">
    <input id="avcQ" placeholder="NNPJ-567" autocomplete="off" autofocus>
    <button class="btn" type="submit">검색</button>
    <button class="btn secondary" type="button" id="avcTr" disabled>다시 번역</button>
    <span class="avc-st" id="avcSt"></span>
  </form>
  <div class="avc-info">
    <div class="avc-box"><h3>원문 (missav / r18.dev)</h3><pre id="avcJa">-</pre></div>
    <div class="avc-box"><h3><label class="avc-pick"><input type="radio" name="avcUse" value="gemma" checked> 번역 (Gemma4) - 복사에 사용</label></h3><pre id="avcKo">-</pre></div>
    <div class="avc-box"><h3><label class="avc-pick"><input type="radio" name="avcUse" value="tg"> 번역 (TranslateGemma 12B) - 복사에 사용</label></h3><pre id="avcKoTg">-</pre></div>
  </div>
  <div class="avc-box avc-copy" id="avcCopy" hidden>
    <h3>복사 (누르면 그 항목만 복사)</h3>
    <div id="avcRows"></div>
    <div class="avc-refs" id="avcLinks" style="margin:10px 10px 2px"></div>
  </div>
  <div class="avc-box avc-cover" id="avcCover" hidden>
    <h3>표지 (r18.dev) <span class="avc-st" id="avcCropSt"></span></h3>
    <div class="avc-bar">
      <button class="btn secondary" type="button" data-crop="all">전체</button>
      <button class="btn secondary" type="button" data-crop="front">앞표지</button>
      <button class="btn secondary" type="button" data-crop="back">뒷표지</button>
      <button class="btn" type="button" id="avcSave">잘라서 다운로드</button>
    </div>
    <div class="avc-cropwrap"><div class="avc-crop" id="avcCrop"><img id="avcImg" alt="" draggable="false"><div class="avc-sel" id="avcSel"><i data-h="nw"></i><i data-h="ne"></i><i data-h="sw"></i><i data-h="se"></i></div></div></div>
  </div>
  <div class="avc-refs" id="avcRefs"></div>
  <div class="avc-frames" id="avcFrames"></div>
  <div class="avc-box avc-nfo">
    <h3>폴더 NFO (배우 정보): 영상 파일 옆 "파일명.nfo"에 배우만 넣거나 고칩니다. 다른 항목은 건드리지 않습니다</h3>
    <div class="avc-bar">
      <input id="nfoPath" placeholder="T:\영상\폴더" autocomplete="off">
      <button class="btn" type="button" id="nfoLoad">불러오기</button>
      <button class="btn secondary" type="button" id="nfoFetchAll" disabled>배우 없는 파일 모두 가져오기</button>
      <button class="btn secondary" type="button" id="nfoSaveAll" disabled>바뀐 것 모두 저장</button>
      <span class="avc-st" id="nfoSt"></span>
    </div>
    <div id="nfoList"></div>
  </div>
</main>
<script>
(() => {
  const $ = id => document.getElementById(id);
  const hdr = () => { const c = MV.csrf(); return { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json', ...(c ? { 'X-CSRF-TOKEN': c.hash } : {}) }; };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let seq = 0;

  // The fields to copy one by one. The translated ones are read back from the translation by their "key:" line.
  const ROWS = [['code', '품번'], ['title_ja', '일본어 제목'], ['title_ko', '번역된 제목'], ['plot_ko', '번역된 줄거리'], ['release_date', 'release_date'],
                ['actresses_kana', 'actresses.name_kana'], ['directors_kanji', 'directors.name_kanji']];
  let rows = {};
  const line = (text, key) => { const l = text.split('\n').find(l => l.startsWith(key + ':')); return l ? l.slice(key.length + 1).trim() : ''; };
  function copyRows() {
    $('avcCopy').hidden = false;
    const cast = rows.cast || [];   // one row for each name on the avdbs page
    cast.forEach((n, i) => { rows['cast' + i] = n; });
    $('avcRows').innerHTML = ROWS.concat(cast.map((n, i) => ['cast' + i, '출연 (avdbs)' + (cast.length > 1 ? ' ' + (i + 1) : '')])).map(([k, label]) =>
      `<button type="button" class="avc-row" data-k="${k}"${rows[k] ? '' : ' disabled'}><b>${esc(label)}</b><span>${esc(rows[k] || '-')}</span></button>`).join('');
  }
  $('avcRows').addEventListener('click', async ev => {
    const b = ev.target.closest('.avc-row');
    if (!b || !rows[b.dataset.k]) return;
    try { await navigator.clipboard.writeText(rows[b.dataset.k]); } catch (e) { return; }
    b.classList.add('done'); setTimeout(() => b.classList.remove('done'), 1500);
  });

  // missav and avdbs through the Chrome extension (1.14.0+): the server cannot read either. Resolves null without it.
  function viaExt(code, only) {
    if (document.documentElement.dataset.mvcutXAvcode !== '1') return Promise.resolve(null);
    return new Promise(done => {
      const req = Math.random().toString(36).slice(2);
      const got = e => {
        const x = e.data;
        if (e.source !== window || !x || x.source !== 'mvcut-ext' || x.type !== 'avcode-result' || x.req !== req) return;
        window.removeEventListener('message', got); clearTimeout(t); done(x);
      };
      const t = setTimeout(() => { window.removeEventListener('message', got); done({ missav: { error: '확장 응답 없음 (30초)' }, avdbs: null }); }, 30000);
      window.addEventListener('message', got);
      window.postMessage({ source: 'mvcut', type: 'avcode', req, code, only: only || '' }, location.origin);
    });
  }

  function original(d) {
    const out = [];
    const m = d.missav || {};
    out.push('[missav]');
    if (m.error) out.push('가져오기 실패: ' + m.error);
    else {
      if (m.title) out.push('title: ' + m.title);
      if (m.description) out.push('description: ' + m.description.replace(/\s*\n\s*/g, ' '));   // one line: read back by its key after translation
      for (const [k, v] of Object.entries(m.info || {})) out.push(k + ': ' + v);
      if (!m.found) out.push('정보 없음');
    }
    const r = d.r18 || {};
    out.push('', '[r18.dev]');
    if (r.error) out.push('가져오기 실패: ' + r.error);
    else {
      if (r.content_id) out.push('content_id: ' + r.content_id);
      if (r.release_date) out.push('release_date: ' + r.release_date);
      if (r.runtime) out.push('runtime: ' + r.runtime);
      out.push(...(r.ja || []));
    }
    return out.join('\n');
  }

  // Both models translate, one after the other (each pushes the other out of memory); the picked one fills the copy rows.
  const KO = { gemma: 'avcKo', tg: 'avcKoTg' };
  let kos = {};
  const used = () => document.querySelector('[name=avcUse]:checked').value;
  function useKo() {
    const j = kos[used()];
    if (j && j.ko) {
      const sk = new Set(j.skipped || []), ko = j.ko.split('\n').filter(l => !sk.has(l)).join('\n');   // a line left in Japanese is not a translation
      const cand = [line(ko, 'title_ja'), line(ko, 'title')].filter(Boolean);   // the one with no Japanese left in it first
      const t = (cand.find(c => !/[\u3040-\u30ff\u4e00-\u9fff]/.test(c)) || cand[0] || '').replace(new RegExp('^' + rows.code + '\\s*', 'i'), '');
      rows.title_ko = t ? rows.code + ' ' + t : '';   // the code in front, as it is
      rows.plot_ko = line(ko, 'description');
    } else { rows.title_ko = ''; rows.plot_ko = ''; }
    copyRows();
  }
  document.querySelectorAll('[name=avcUse]').forEach(r => r.addEventListener('change', useKo));
  async function translate() {
    const text = $('avcJa').textContent.trim();
    if (!text || text === '-') return;
    const my = ++seq;
    kos = {};
    $(KO.gemma).textContent = '번역 중... (모델을 올리는 데 1~2분 걸릴 수 있습니다)';
    $(KO.tg).textContent = 'Gemma4 번역이 끝나면 시작합니다';
    for (const model of ['gemma', 'tg']) {
      if (my !== seq) return;
      if (model === 'tg') $(KO.tg).textContent = '번역 중... (모델을 바꿔 올립니다)';
      try {
        const r = await fetch('<?= site_url('avcode/translate') ?>', { method: 'POST', headers: hdr(), body: JSON.stringify({ text, code: rows.code || '', model }) });
        const j = await r.json();
        if (my !== seq) return;
        $(KO[model]).textContent = j.ko ? j.ko + ((j.skipped || []).length ? '\n\n[번역 안 된 줄 ' + j.skipped.length + '개: 원문 그대로 둠]' : '') : ('번역 실패: ' + (j.error || r.status));
        if (j.ko) { kos[model] = j; useKo(); }
      } catch (e) { if (my === seq) $(KO[model]).textContent = '번역 실패: ' + e.message; }
    }
  }

  // "sone 720" (typed or pasted) -> "SONE-720": capitals, a hyphen for the gap
  const tidy = v => { v = v.replace(/^\s+/, '').toUpperCase().replace(/[\s-]+/g, '-'); return v.includes('-') ? v : v.replace(/^(.*?[A-Z])(\d+)$/, '$1-$2'); };   // "abw296" too: letters, hyphen, number
  $('avcQ').addEventListener('input', () => { const v = tidy($('avcQ').value); if (v !== $('avcQ').value) $('avcQ').value = v; });

  $('avcForm').addEventListener('submit', async ev => {
    ev.preventDefault();
    const q = tidy($('avcQ').value).replace(/^-+|-+$/g, '');
    $('avcQ').value = q;
    if (!q) return;
    $('avcSt').textContent = '검색 중...';
    $('avcJa').textContent = '-'; $('avcKo').textContent = '-'; $('avcKoTg').textContent = '-'; $('avcTr').disabled = true; ++seq;
    $('avcCover').hidden = true; $('avcCopy').hidden = true; $('avcRefs').innerHTML = ''; $('avcLinks').innerHTML = '';
    let d;
    const ext = viaExt(q.toUpperCase().replace(/[^A-Z0-9-]/g, ''));   // runs beside the server's search
    try {
      const r = await fetch('<?= site_url('avcode/search') ?>?q=' + encodeURIComponent(q), { headers: hdr() });
      d = await r.json();
      if (!r.ok) throw new Error(d.error || r.status);
    } catch (e) { $('avcSt').textContent = '실패: ' + e.message; return; }
    $('avcSt').textContent = d.code + ' · missav / avdbs 읽는 중...';
    const x = await ext;
    $('avcSt').textContent = d.code + (x ? '' : ' · 크롬 확장 없음: missav / avdbs 생략');
    if (x && x.missav) d.missav = x.missav;
    const av = x && x.avdbs;
    // shortcuts under the copy rows: the final pages the extension reached (avdbs: its search when no work was found)
    const links = [];
    if (x && x.missav && x.missav.url) for (const [lang, name] of [['ko', '한국어'], ['ja', '일본어']])   // the page was read in Japanese (/ja/)
      links.push(['missav ' + name, x.missav.url.replace('/ja/', '/' + lang + '/')]);
    if (av && (av.url || av.search)) links.push([av.url ? 'avdbs 바로가기' : 'avdbs 검색 (' + av.error + ')', av.url || av.search]);
    $('avcLinks').innerHTML = links.map(([t, u]) => `<a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(t)}</a>`).join('');
    const google = f => f[0].startsWith('Google');   // only links, for reference, under the cover editor
    $('avcRefs').innerHTML = d.frames.filter(google).map(([t, u]) => `<a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(t)} 이미지 검색</a>`).join('');
    $('avcFrames').innerHTML = d.frames.filter(f => !google(f)).map(([t, u, frame]) =>
      `<div class="avc-box"><h3>${esc(t)} <a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(u)}</a></h3>` +
      (frame === false ? '' : `<iframe loading="lazy" referrerpolicy="no-referrer" src="<?= site_url('avcode/proxy') ?>?url=${encodeURIComponent(u)}"></iframe>`) + '</div>').join('');
    $('avcJa').textContent = original(d);
    cover((d.r18 || {}).cover, d.code);
    const r = d.r18 || {}, m = d.missav || {};
    rows = { code: d.code, cast: (av && av.cast) || [], title_ja: r.title_ja || m.title || '', release_date: r.release_date || '', actresses_kana: r.actresses_kana || '', directors_kanji: r.directors_kanji || '' };
    copyRows();
    $('avcTr').disabled = false;
    translate();
  });
  $('avcTr').addEventListener('click', translate);
  // Cover crop: sel = {x, y, w, h} as fractions of the picture, so it survives resizing of the page
  let sel = { x: 0, y: 0, w: 1, h: 1 }, code = '';
  const FRONT = 0.472;   // DVD jacket scan: back | spine | front; the front is about the right 47%
  const PRESET = { all: [0, 0, 1, 1], front: [1 - FRONT, 0, FRONT, 1], back: [0, 0, FRONT, 1] };
  function draw() {
    const s = $('avcSel').style, im = $('avcImg');
    s.left = sel.x * 100 + '%'; s.top = sel.y * 100 + '%'; s.width = sel.w * 100 + '%'; s.height = sel.h * 100 + '%';
    $('avcCropSt').textContent = im.naturalWidth ? Math.round(sel.w * im.naturalWidth) + ' x ' + Math.round(sel.h * im.naturalHeight) + ' px' : '';
  }
  function cover(url, c) {
    code = c;
    $('avcCover').hidden = !url;
    if (!url) return;
    sel = { x: 0, y: 0, w: 1, h: 1 };
    $('avcImg').onload = draw;
    $('avcImg').src = '<?= site_url('avcode/image') ?>?url=' + encodeURIComponent(url);
  }
  document.querySelectorAll('[data-crop]').forEach(b => b.addEventListener('click', () => {
    const [x, y, w, h] = PRESET[b.dataset.crop]; sel = { x, y, w, h }; draw();
  }));
  // drag inside the box moves it, a corner resizes it, a drag on the picture outside draws a new box
  $('avcCrop').addEventListener('pointerdown', ev => {
    const box = $('avcCrop').getBoundingClientRect(), MIN = 0.03;
    const at = e => [Math.min(1, Math.max(0, (e.clientX - box.left) / box.width)), Math.min(1, Math.max(0, (e.clientY - box.top) / box.height))];
    const [px, py] = at(ev), s0 = { ...sel };
    const h = ev.target.dataset.h, mode = h ? 'size' : ev.target === $('avcSel') ? 'move' : 'new';
    // the corner that stays put while sizing
    const ax = mode === 'new' ? px : h && h[1] === 'w' ? s0.x + s0.w : s0.x, ay = mode === 'new' ? py : h && h[0] === 'n' ? s0.y + s0.h : s0.y;
    ev.preventDefault();
    $('avcCrop').setPointerCapture(ev.pointerId);
    const move = e => {
      const [x, y] = at(e);
      if (mode === 'move') sel = { ...s0, x: Math.min(1 - s0.w, Math.max(0, s0.x + x - px)), y: Math.min(1 - s0.h, Math.max(0, s0.y + y - py)) };
      else sel = { x: Math.min(ax, x), y: Math.min(ay, y), w: Math.max(MIN, Math.abs(x - ax)), h: Math.max(MIN, Math.abs(y - ay)) };
      draw();
    };
    const up = () => { $('avcCrop').removeEventListener('pointermove', move); $('avcCrop').removeEventListener('pointerup', up); $('avcCrop').removeEventListener('pointercancel', up); };
    $('avcCrop').addEventListener('pointermove', move); $('avcCrop').addEventListener('pointerup', up); $('avcCrop').addEventListener('pointercancel', up);
  });
  $('avcSave').addEventListener('click', () => {
    const im = $('avcImg');
    if (!im.naturalWidth) return;
    const w = Math.round(sel.w * im.naturalWidth), h = Math.round(sel.h * im.naturalHeight);
    const cv = Object.assign(document.createElement('canvas'), { width: w, height: h });
    cv.getContext('2d').drawImage(im, Math.round(sel.x * im.naturalWidth), Math.round(sel.y * im.naturalHeight), w, h, 0, 0, w, h);
    cv.toBlob(b => {
      const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(b), download: (code || 'cover') + '.jpg' });
      a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    }, 'image/jpeg', 0.95);
  });


  // ---- 폴더 NFO: files[] = {file, name, code, nfo, bad, actors: [{name, thumb}], cands: [names], dirty}
  let files = [];
  const IMG = '<?= site_url('avcode/image') ?>', HERE = '<?= rtrim(site_url(), '/') ?>';
  const shot = u => !u ? '' : u.startsWith(HERE) ? u : /^https:\/\/pics\.dmm\.co\.jp\//.test(u) ? IMG + '?url=' + encodeURIComponent(u) : u;
  const say = (i, t) => { const e = document.querySelector(`.nfo-row[data-i="${i}"] .st`); if (e) e.textContent = t; };
  function rowHtml(f, i) {
    return `<div class="nfo-row" data-i="${i}"><div class="nfo-head"><b>${esc(f.name)}</b>` +
      `<span class="tag">${esc(f.code || '품번 없음')}</span><span class="tag${f.nfo ? ' on' : ''}">${f.bad ? 'NFO 읽기 실패' : f.nfo ? 'NFO 있음' : 'NFO 없음'}</span>` +
      `<button class="btn secondary" type="button" data-a="fetch"${f.code ? '' : ' disabled'}>배우 가져오기</button>` +
      `<button class="btn secondary" type="button" data-a="add">배우 추가</button>` +
      `<button class="btn" type="button" data-a="save"${f.bad ? ' disabled' : ''}>저장</button><span class="st">${f.dirty ? '저장 안 됨' : ''}</span></div>` +
      `<div class="nfo-actors">` + f.actors.map((a, k) => `<span class="nfo-actor"><img src="${esc(shot(a.thumb))}" alt="" loading="lazy">` +
        `<input data-k="${k}" data-f="name" value="${esc(a.name)}" placeholder="이름" list="nfoC${i}">` +
        `<input class="th" data-k="${k}" data-f="thumb" value="${esc(a.thumb)}" placeholder="사진 주소">` +
        `<button type="button" data-a="del" data-k="${k}" title="삭제">×</button></span>`).join('') + `</div>` +
      `<datalist id="nfoC${i}">${(f.cands || []).map(c => `<option value="${esc(c)}">`).join('')}</datalist></div>`;
  }
  const paint = i => { const e = document.querySelector(`.nfo-row[data-i="${i}"]`); if (e) e.outerHTML = rowHtml(files[i], i); };
  function paintAll() {
    $('nfoList').innerHTML = files.map(rowHtml).join('');
    $('nfoFetchAll').disabled = $('nfoSaveAll').disabled = !files.length;
  }
  $('nfoLoad').addEventListener('click', async () => {
    const path = $('nfoPath').value.trim();
    if (!path) return;
    $('nfoSt').textContent = '읽는 중...';
    try {
      const r = await fetch('<?= site_url('avcode/folder') ?>?path=' + encodeURIComponent(path), { headers: hdr() });
      const j = await r.json();
      if (!r.ok) throw new Error(j.error || r.status);
      files = j.files.map(f => ({ ...f, cands: [], dirty: false }));
      paintAll();
      $('nfoSt').textContent = `${j.dir} · 영상 ${files.length}개 · NFO ${files.filter(f => f.nfo).length}개 · 품번 없음 ${files.filter(f => !f.code).length}개`;
      try { localStorage.setItem('avcode.nfoPath', path); } catch (e) {}
    } catch (e) { $('nfoSt').textContent = '실패: ' + e.message; }
  });
  try { $('nfoPath').value = localStorage.getItem('avcode.nfoPath') || ''; } catch (e) {}

  // r18.dev (names in Japanese, DMM's photo) + avdbs through the extension (names in Korean). Actors already there are kept:
  // only their empty photos are filled, and every name found goes into the name boxes' suggestion list.
  async function fetchRow(i) {
    const f = files[i];
    say(i, '가져오는 중...');
    let c = {}, x = null;
    try { [c, x] = await Promise.all([fetch('<?= site_url('avcode/cast') ?>?q=' + encodeURIComponent(f.code), { headers: hdr() }).then(r => r.json()), viaExt(f.code, 'avdbs')]); }
    catch (e) { say(i, '실패: ' + e.message); return; }
    const jp = c.actresses || [], ko = (x && x.avdbs && x.avdbs.cast) || [];
    f.cands = [...new Set([...ko, ...jp.flatMap(a => [a.kanji, a.kana, a.romaji])].filter(Boolean))];
    const found = jp.length ? jp.map((a, k) => ({ name: (ko.length === jp.length ? ko[k] : '') || a.kanji || a.romaji, thumb: a.image || '' })) : ko.map(n => ({ name: n, thumb: '' }));
    let note;
    if (!f.actors.length) { f.actors = found; f.dirty = found.length > 0; note = found.length ? `${found.length}명 (저장 안 됨)` : '배우 정보 없음'; }
    else {
      let filled = 0;
      if (found.length === f.actors.length) f.actors.forEach((a, k) => { if (!a.thumb && found[k].thumb) { a.thumb = found[k].thumb; filled++; } });
      if (filled) f.dirty = true;
      note = `기존 배우 유지${filled ? ', 사진 ' + filled + '개 채움 (저장 안 됨)' : ''} · 찾은 이름은 이름 칸 목록에`;
    }
    if (c.error) note += ' · ' + c.error;
    if (x && x.avdbs && x.avdbs.error) note += ' · avdbs: ' + x.avdbs.error;
    if (!x) note += ' · 확장 없음: 한글 이름 생략';
    paint(i); say(i, note);
  }
  async function saveRow(i) {
    const f = files[i];
    say(i, '저장 중...');
    try {
      const r = await fetch('<?= site_url('avcode/nfo') ?>', { method: 'POST', headers: hdr(), body: JSON.stringify({ file: f.file, actors: f.actors }) });
      const j = await r.json();
      if (!r.ok) throw new Error(j.error || r.status);
      f.actors = j.actors; f.nfo = true; f.dirty = false;
      paint(i); say(i, '저장됨');
    } catch (e) { say(i, '저장 실패: ' + e.message); }
  }
  $('nfoList').addEventListener('click', ev => {
    const b = ev.target.closest('button[data-a]');
    if (!b) return;
    const i = +b.closest('.nfo-row').dataset.i, f = files[i];
    if (b.dataset.a === 'fetch') fetchRow(i);
    else if (b.dataset.a === 'save') saveRow(i);
    else if (b.dataset.a === 'add') { f.actors.push({ name: '', thumb: '' }); f.dirty = true; paint(i); }
    else if (b.dataset.a === 'del') { f.actors.splice(+b.dataset.k, 1); f.dirty = true; paint(i); }
  });
  $('nfoList').addEventListener('input', ev => {
    const t = ev.target;
    if (!t.dataset.f) return;
    const i = +t.closest('.nfo-row').dataset.i;
    files[i].actors[+t.dataset.k][t.dataset.f] = t.value.trim();
    files[i].dirty = true; say(i, '저장 안 됨');
    if (t.dataset.f === 'thumb') t.parentNode.querySelector('img').src = shot(t.value.trim());
  });
  let busy = false;
  $('nfoFetchAll').addEventListener('click', async () => {
    if (busy) return;
    busy = true;
    const todo = files.map((f, i) => i).filter(i => files[i].code && !files[i].actors.length);
    for (let n = 0; n < todo.length; n++) {
      $('nfoSt').textContent = `가져오는 중 ${n + 1} / ${todo.length}`;
      await fetchRow(todo[n]);
      await new Promise(r => setTimeout(r, 1500));   // one work at a time, with a pause: avdbs is asked through the browser
    }
    $('nfoSt').textContent = `가져오기 끝: ${todo.length}개`;
    busy = false;
  });
  $('nfoSaveAll').addEventListener('click', async () => {
    if (busy) return;
    busy = true;
    const todo = files.map((f, i) => i).filter(i => files[i].dirty && !files[i].bad);
    for (let n = 0; n < todo.length; n++) { $('nfoSt').textContent = `저장 중 ${n + 1} / ${todo.length}`; await saveRow(todo[n]); }
    $('nfoSt').textContent = `저장 끝: ${todo.length}개`;
    busy = false;
  });

})();
</script>
<?= $this->endSection() ?>
