<?php
// Site-wide watcher of the local model chats (/qwen, /gemma): the answer is written at the server whether or not
// the chat page is open, so every other page looks for a question that was left there and says when its answer is in.
$models = array_map(static fn (array $m) => $m['title'], \App\Controllers\Qwen::MODELS);
?>
<style>
.cw-modal { position: fixed; inset: 0; z-index: 1200; background: rgba(0,0,0,.45); display: flex; align-items: center; justify-content: center; padding: 20px; }
.cw-modal[hidden] { display: none; }
.cw-box { background: var(--bg-elev); border-radius: 18px; width: min(560px, 100%); max-height: min(80vh, 700px); display: flex; flex-direction: column; box-shadow: var(--shadow-md); }
.cw-box b { padding: 16px 18px 4px; font-size: 16px; }
.cw-box pre { margin: 0; padding: 8px 18px; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere; font: 14px/1.6 inherit; font-family: inherit; flex: 1 1 auto; }
.cw-box small { padding: 4px 18px; color: var(--text-2, #888); }
.cw-foot { display: flex; gap: 10px; justify-content: flex-end; padding: 12px 18px 16px; }
</style>
<div class="cw-modal" id="cwModal" hidden>
  <div class="cw-box" role="dialog" aria-modal="true" aria-labelledby="cwTitle">
    <b id="cwTitle"></b>
    <pre id="cwText"></pre>
    <small id="cwHint"></small>
    <div class="cw-foot"><button class="btn sm ghost" type="button" id="cwClose">닫기</button><a class="btn sm" id="cwOpen" href="#">답 보기</a></div>
  </div>
</div>
<script>
(() => {
  const MODELS = <?= json_encode($models, JSON_UNESCAPED_UNICODE) ?>, BASE = <?= json_encode(rtrim(site_url(), '/')) ?>;
  const $ = (id) => document.getElementById(id);
  const get = (k) => { try { return JSON.parse(localStorage.getItem(k + '.run')); } catch (e) { return null; } };
  const here = (k) => location.pathname.replace(/\/+$/, '').endsWith('/' + k);   // the chat page reads its own answer
  const show = (k, j) => {
    $('cwTitle').textContent = MODELS[k] + (j.state === 'error' ? ' 답변 실패' : ' 답변 도착');
    $('cwText').textContent = j.text || '';
    $('cwHint').textContent = j.held ? new Date(j.held * 1000).toTimeString().slice(0, 5) + '까지 다음 질문이 없으면 채팅을 끝내고 자동 작업을 다시 시작합니다.' : '';
    $('cwOpen').href = BASE + '/' + k;
    $('cwModal').hidden = false;
  };
  $('cwClose').addEventListener('click', () => { $('cwModal').hidden = true; });
  $('cwModal').addEventListener('click', (e) => { if (e.target === $('cwModal')) $('cwModal').hidden = true; });
  let busy = false;
  const look = async () => {
    if (busy || document.hidden) return;
    busy = true;
    for (const k of Object.keys(MODELS)) {
      const run = get(k);
      if (!run?.id || run.told || here(k)) continue;
      try {
        const j = await (await fetch(BASE + '/' + k + '/peek/' + run.id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
        if (j.state === 'run') continue;
        // told: said once; the chat page reads the whole answer (and forgets the run) when it is opened
        if (j.state === 'gone') localStorage.removeItem(k + '.run'); else localStorage.setItem(k + '.run', JSON.stringify({ ...run, told: true }));
        if (j.state === 'done' || j.state === 'error') show(k, j);
      } catch (e) { /* next time */ }
    }
    busy = false;
  };
  look();
  setInterval(look, 4000);
  document.addEventListener('visibilitychange', look);   // back from a locked screen or another app
})();
</script>
