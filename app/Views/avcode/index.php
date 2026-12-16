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
.avc-frames { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 12px; }
.avc-frames .avc-box { padding: 8px; }
.avc-frames h3 { display: flex; gap: 8px; align-items: baseline; }
.avc-frames h3 a { font-weight: 400; color: var(--blue); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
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
    <div class="avc-box"><h3>번역 (Gemma4)</h3><pre id="avcKo">-</pre></div>
  </div>
  <div class="avc-frames" id="avcFrames"></div>
</main>
<script>
(() => {
  const $ = id => document.getElementById(id);
  const hdr = () => { const c = MV.csrf(); return { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json', ...(c ? { 'X-CSRF-TOKEN': c.hash } : {}) }; };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let seq = 0;

  function original(d) {
    const out = [];
    const m = d.missav || {};
    out.push('[missav]');
    if (m.error) out.push('가져오기 실패: ' + m.error);
    else {
      if (m.title) out.push('タイトル: ' + m.title);
      if (m.description) out.push('説明: ' + m.description);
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

  async function translate() {
    const text = $('avcJa').textContent.trim();
    if (!text || text === '-') return;
    const my = ++seq;
    $('avcKo').textContent = '번역 중... (모델을 올리는 데 1~2분 걸릴 수 있습니다)';
    try {
      const r = await fetch('<?= site_url('avcode/translate') ?>', { method: 'POST', headers: hdr(), body: JSON.stringify({ text }) });
      const j = await r.json();
      if (my === seq) $('avcKo').textContent = j.ko || ('번역 실패: ' + (j.error || r.status));
    } catch (e) { if (my === seq) $('avcKo').textContent = '번역 실패: ' + e.message; }
  }

  $('avcForm').addEventListener('submit', async ev => {
    ev.preventDefault();
    const q = $('avcQ').value.trim();
    if (!q) return;
    $('avcSt').textContent = '검색 중...';
    $('avcJa').textContent = '-'; $('avcKo').textContent = '-'; $('avcTr').disabled = true;
    let d;
    try {
      const r = await fetch('<?= site_url('avcode/search') ?>?q=' + encodeURIComponent(q), { headers: hdr() });
      d = await r.json();
      if (!r.ok) throw new Error(d.error || r.status);
    } catch (e) { $('avcSt').textContent = '실패: ' + e.message; return; }
    $('avcSt').textContent = d.code;
    $('avcFrames').innerHTML = d.frames.map(([t, u, frame]) =>
      `<div class="avc-box"><h3>${esc(t)} <a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(u)}</a></h3>` +
      (frame === false ? '' : `<iframe loading="lazy" referrerpolicy="no-referrer" src="<?= site_url('avcode/proxy') ?>?url=${encodeURIComponent(u)}"></iframe>`) + '</div>').join('');
    $('avcJa').textContent = original(d);
    $('avcTr').disabled = false;
    translate();
  });
  $('avcTr').addEventListener('click', translate);
})();
</script>
<?= $this->endSection() ?>
