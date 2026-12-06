<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
use App\Controllers\Hssul;
$kst = static fn (?string $utc, string $f = 'n/j H:i') => $utc ? \App\Libraries\XWatch::kst(strtotime($utc . ' UTC'), $f) : '-';
$qs = static fn (array $over) => site_url('hssul') . '?' . http_build_query(array_filter(array_merge(['q' => $q, 'lang' => $lang, 'show' => $show], $over), static fn ($v) => $v !== '' && $v !== null));
$pages = (int) ceil($total / $per);
?>
<style>
main.wide.settings.hssul { max-width: 1000px; }
.hs-seg { display: inline-flex; background: var(--fill); border-radius: 9px; padding: 2px; margin-bottom: 14px; }
.hs-seg button { border: 0; background: none; padding: 6px 16px; border-radius: 7px; font: inherit; font-size: 14px; color: var(--label); cursor: pointer; }
.hs-seg button.on { background: var(--bg-elev); box-shadow: var(--shadow-sm); font-weight: 600; }
.hs-bar { display: flex; flex-wrap: wrap; gap: 8px 10px; align-items: center; margin-bottom: 12px; }
.hs-bar .spacer { flex: 1; }
.hs-bar .input { width: auto; flex: 0 1 auto; }
.hs-bar input[type=search] { flex: 1 1 200px; }
.hs-bar input.input { min-width: 200px; }
.hs-post, .hs-card { background: var(--bg-elev); border-radius: 16px; padding: 14px 16px; box-shadow: var(--shadow-sm); margin-bottom: 12px; }
.hs-post.gone { opacity: .4; }
.hs-meta { display: flex; flex-wrap: wrap; gap: 4px 8px; align-items: center; font-size: 12.5px; color: var(--label2); margin-bottom: 4px; }
.hs-title { font-weight: 600; font-size: 15.5px; margin: 0 0 4px; overflow-wrap: anywhere; }
.hs-orig { font-size: 13px; color: var(--label2); margin: 0 0 6px; overflow-wrap: anywhere; }
.hs-body { font-size: 14px; line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere; max-height: 7.5em; overflow: hidden; position: relative; margin: 0 0 8px; }
.hs-body.open { max-height: none; }
.hs-more { font-size: 13px; color: var(--blue); background: none; border: 0; padding: 0; cursor: pointer; margin-bottom: 8px; }
.hs-acts { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.hs-acts input.input { flex: 1; min-width: 160px; font-size: 13px; padding: 6px 10px; }
.hs-card textarea { width: 100%; font: inherit; font-size: 15px; line-height: 1.55; border: 1px solid var(--separator); border-radius: 10px; padding: 10px 12px; background: var(--bg); color: var(--label); resize: vertical; margin-bottom: 8px; }
.hs-card label.lb { display: block; font-size: 12px; color: var(--label2); margin: 2px 0 4px; }
.hs-grid { display: grid; grid-template-columns: minmax(0, 1fr) 240px; gap: 14px; }
.hs-img { width: 240px; }
.hs-img img { width: 240px; height: 240px; object-fit: cover; border-radius: 12px; display: block; background: var(--fill); }
.hs-img .ph { width: 240px; height: 240px; border-radius: 12px; background: var(--fill); display: flex; align-items: center; justify-content: center; text-align: center; font-size: 13px; color: var(--label2); padding: 12px; box-sizing: border-box; }
.hs-img select { width: 100%; margin: 8px 0 6px; }
.hs-img details { font-size: 12px; color: var(--label2); margin-top: 6px; }
.hs-note { font-size: 13px; color: #b26a00; margin: 0 0 8px; }
.hs-err { color: var(--red); font-size: 14px; margin: 0 0 8px; }
.hs-wait { color: var(--label2); font-size: 14px; margin: 0 0 8px; }
.hs-off { background: var(--red-tint); color: var(--red); border-radius: 12px; padding: 10px 14px; font-size: 14px; margin-bottom: 14px; }
.hs-pager { display: flex; gap: 6px; justify-content: center; margin: 16px 0; flex-wrap: wrap; }
.hs-count { font-size: 12px; color: var(--label2); font-variant-numeric: tabular-nums; }
@media (max-width: 760px) { .hs-grid { grid-template-columns: minmax(0, 1fr); } .hs-img, .hs-img img, .hs-img .ph { width: 100%; height: auto; aspect-ratio: 1; } }
</style>
<main class="wide settings hssul">
  <h1>한류 썰</h1>
  <p class="muted small" style="margin-top:-6px">국내/해외 커뮤니티에서 아이돌/배우의 촬영장, 녹음실, 연습실, 무대 뒤, 목격담 같은 비하인드 글을 30분마다 모아 중복 없이 쌓습니다. 고른 글만 로컬 모델(Qwen3.6)이 원문 사실 그대로 재미있는 썰로 다시 쓰고, 이미지는 Qwen이 프롬프트를 짜서 로컬 MiniMax H3 Image로 정사각형으로 그립니다(실존 인물 얼굴/이름은 그리지 않음).</p>
  <?php if (! $on['hssul']): ?><div class="hs-off">"한류 썰 수집" 스위치가 꺼져 있어 라이브러리가 갱신되지 않습니다. 설정 &gt; 자동 기능에서 켜 주세요.</div><?php endif ?>
  <?php if (! $on['hssul_ai']): ?><div class="hs-off">"한류 썰 생성" 스위치가 꺼져 있어 AI 생성/이미지 요청이 대기만 합니다.</div><?php endif ?>

  <div class="hs-seg" role="tablist">
    <button type="button" data-tab="lib" class="on">원문 라이브러리 <span class="hs-count"><?= number_format($total) ?></span></button>
    <button type="button" data-tab="jobs">만든 썰 <span class="hs-count" id="hsJobN"><?= count($jobs) ?></span></button>
  </div>

  <section id="tab-lib">
    <form class="hs-bar" method="get" action="<?= site_url('hssul') ?>">
      <input class="input" type="search" name="q" value="<?= esc($q, 'attr') ?>" placeholder="제목/본문 검색">
      <select class="input" name="lang">
        <option value="">전체 언어</option>
        <?php foreach (Hssul::LANGS as $k => $v): ?><option value="<?= $k ?>" <?= $lang === $k ? 'selected' : '' ?>><?= $v ?><?= isset($counts[$k]) ? ' (' . $counts[$k] . ')' : '' ?></option><?php endforeach ?>
      </select>
      <select class="input" name="show">
        <?php foreach (['new' => '새 글', 'picked' => '선택한 글', 'used' => '썰로 만든 글', 'all' => '전체'] as $k => $v): ?><option value="<?= $k ?>" <?= $show === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach ?>
      </select>
      <button class="btn sm" type="submit">보기</button>
      <span class="spacer"></span>
      <span class="hs-count">마지막 수집 <?= $kst($lastFetch) ?><?= $pending ? ' · 본문 대기 ' . $pending : '' ?></span>
    </form>
    <?php if (! $posts): ?><p class="muted">아직 모인 글이 없습니다. 수집은 30분마다(매시 17분/47분) 돌고, 맞는 글이 쌓이는 데 시간이 걸립니다.</p><?php endif ?>
    <?php foreach ($posts as $p): $made = $jobsByPost[$p['id']] ?? []; $ko = $p['lang'] !== 'ko'; ?>
      <article class="hs-post" data-post="<?= $p['id'] ?>">
        <div class="hs-meta">
          <span class="ck-badge"><?= esc(Hssul::LANGS[$p['lang']] ?? $p['lang']) ?></span>
          <span><?= esc($names[$p['source_id']] ?? $p['source_id']) ?></span>
          <span>· <?= $kst($p['first_seen']) ?></span>
          <?php if ($p['views']): ?><span>· 조회 <?= number_format($p['views']) ?></span><?php endif ?>
          <?php if ($p['comments_n']): ?><span>· 댓글 <?= number_format($p['comments_n']) ?></span><?php endif ?>
          <?php if ($p['n_sites'] > 1): ?><span class="ck-badge ok" title="같은 글이 다른 곳에도 올라옴"><?= $p['n_sites'] ?>곳</span><?php endif ?>
          <?php foreach (json_decode((string) $p['words'], true) ?: [] as $w): ?><span class="ck-badge"><?= esc($w) ?></span><?php endforeach ?>
          <?php if ($p['status'] === 'short'): ?><span class="ck-badge warn" title="본문이 짧음">짧음</span><?php endif ?>
          <?php if ($p['picked_at']): ?><span class="ck-badge ok">선택</span><?php endif ?>
          <?php if ($made): ?><span class="ck-badge ok">썰 #<?= implode(', #', $made) ?></span><?php endif ?>
        </div>
        <p class="hs-title"><?= esc($ko && $p['title_ko'] ? $p['title_ko'] : $p['title']) ?></p>
        <?php if ($ko): ?><p class="hs-orig">원문: <?= esc($p['title']) ?><?= $p['tr_at'] ? '' : ' (번역 대기)' ?></p><?php endif ?>
        <div class="hs-body"><?= esc(($ko && $p['body_ko'] ? $p['body_ko'] : $p['body']) ?: '') ?></div>
        <button class="hs-more" type="button">펼치기</button>
        <div class="hs-acts">
          <input class="input" type="text" maxlength="500" placeholder="추가 요청 (선택, 예: 더 짧게)" data-note>
          <button class="btn sm" type="button" data-act="make">AI 생성</button>
          <button class="btn sm secondary" type="button" data-act="pick"><?= $p['picked_at'] ? '선택 해제' : '선택' ?></button>
          <button class="btn sm secondary" type="button" data-act="hide">숨기기</button>
          <?php if ($p['url']): ?><a class="btn sm secondary" href="<?= esc($p['url'], 'attr') ?>" target="_blank" rel="noopener noreferrer">원문</a><?php endif ?>
        </div>
      </article>
    <?php endforeach ?>
    <?php if ($pages > 1): ?>
      <nav class="hs-pager">
        <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
          <a class="btn sm <?= $i === $page ? '' : 'secondary' ?>" href="<?= esc($qs(['page' => $i]), 'attr') ?>"><?= $i ?></a>
        <?php endfor ?>
      </nav>
    <?php endif ?>
  </section>

  <section id="tab-jobs" hidden>
    <div id="hsJobs"></div>
    <p class="muted" id="hsEmpty" <?= $jobs ? 'hidden' : '' ?>>아직 만든 썰이 없습니다. 원문 라이브러리에서 글을 골라 "AI 생성"을 누르세요.</p>
  </section>
</main>
<script>
(() => {
  const U = <?= json_encode(rtrim(site_url('hssul'), '/')) ?>;
  const STYLES = <?= json_encode(Hssul::STYLES, JSON_UNESCAPED_UNICODE) ?>;
  const jobs = new Map(<?= json_encode(array_map(static fn ($j) => [$j['id'], $j], $jobs), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
  const box = document.getElementById('hsJobs'), empty = document.getElementById('hsEmpty');
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const toast = (msg, bad) => {
    const d = document.createElement('div');
    d.className = 'toast' + (bad ? ' error' : ''); d.setAttribute('role', 'status'); d.textContent = msg;
    d.addEventListener('animationend', (e) => { if (e.animationName === 'toast-out') d.remove(); });
    document.body.appendChild(d); setTimeout(() => d.remove(), 6000);
  };
  const post = async (path, data) => {
    const c = MV.csrf(), b = new FormData();
    for (const [k, v] of Object.entries(data || {})) b.append(k, v);
    if (c) b.append(c.name, c.hash);
    const r = await fetch(U + path, { method: 'POST', body: b, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    if (!r.ok) throw new Error('HTTP ' + r.status);
    return r.json();
  };
  const rows = (s, min) => Math.max(min, Math.min(24, String(s || '').split('\n').length + Math.floor(String(s || '').length / 60)));
  const busyImg = (j) => ['queued', 'prompting', 'draw', 'drawing'].includes(j.img);

  // tabs
  const tab = (name) => {
    document.querySelectorAll('.hs-seg button').forEach((b) => b.classList.toggle('on', b.dataset.tab === name));
    document.getElementById('tab-lib').hidden = name !== 'lib';
    document.getElementById('tab-jobs').hidden = name !== 'jobs';
    history.replaceState(null, '', name === 'jobs' ? '#jobs' : location.pathname + location.search);
  };
  document.querySelectorAll('.hs-seg button').forEach((b) => b.addEventListener('click', () => tab(b.dataset.tab)));
  if (location.hash.startsWith('#j')) tab('jobs');

  // library
  document.querySelectorAll('.hs-post').forEach((el) => {
    const body = el.querySelector('.hs-body'), more = el.querySelector('.hs-more');
    if (body.scrollHeight <= body.clientHeight + 4) more.hidden = true;
    more.addEventListener('click', () => { body.classList.toggle('open'); more.textContent = body.classList.contains('open') ? '접기' : '펼치기'; });
    el.querySelectorAll('[data-act]').forEach((b) => b.addEventListener('click', async () => {
      const act = b.dataset.act, id = el.dataset.post;
      b.disabled = true;
      try {
        const r = await post('/post/' + id + '/' + act, act === 'make' ? { note: el.querySelector('[data-note]').value } : {});
        if (!r.ok) { toast(r.error, true); return; }
        toast(r.msg);
        if (act === 'make') { put(r.job, true); el.querySelector('[data-note]').value = ''; }
        if (act === 'pick') b.textContent = r.picked ? '선택 해제' : '선택';
        if (act === 'hide') el.classList.add('gone');
      } catch (err) { toast('요청 실패: ' + err.message, true); } finally { b.disabled = false; }
    }));
  });

  // jobs
  const card = (j) => {
    const done = j.status === 'done', sent = j.draft !== 0;
    let h = `<div class="hs-meta"><span class="ck-badge ${j.cls}">${esc(j.label)}</span><b>#${j.id}</b><span>${esc(j.when)}</span>`
      + (j.src ? `<span>· ${esc(j.src.lang)} · <a href="${esc(j.src.url)}" target="_blank" rel="noopener noreferrer">${esc(j.src.title)}</a></span>` : '')
      + (sent ? `<span class="ck-badge ok">${j.draft > 0 ? '초안 #' + j.draft : '초안으로 보내는 중'}</span>` : '') + '</div>';
    if (j.status === 'queued' || j.status === 'running') return h + `<p class="hs-wait">${j.status === 'running' ? '쓰는 중입니다...' : '차례를 기다립니다...'}${j.note ? ' (요청: ' + esc(j.note) + ')' : ''}</p>`;
    if (j.status === 'failed') return h + `<p class="hs-err">${esc(j.error || '실패')}</p><div class="hs-acts"><button class="btn sm secondary" data-j="redo">다시 쓰기</button><button class="btn sm secondary" data-j="delete">삭제</button></div>`;
    const img = j.imgUrl && j.img === 'done' ? `<a href="${esc(j.imgUrl)}" target="_blank"><img src="${esc(j.imgUrl)}" alt="${esc(j.imgScene)}"></a>`
      : `<div class="ph">${busyImg(j) ? esc(j.imgLabel) + '...' : j.img === 'failed' ? esc(j.imgError || '이미지 실패') : '아직 이미지가 없습니다'}</div>`;
    const opts = Object.entries(STYLES).map(([k, v]) => `<option value="${k}" ${k === j.imgStyle ? 'selected' : ''}>${esc(v)}</option>`).join('');
    h += j.notes.map((n) => `<p class="hs-note">${esc(n)}</p>`).join('')
      + `<div class="hs-grid"><div>`
      + `<label class="lb">첫 줄 (훅)</label><textarea data-f="title" rows="${rows(j.title, 2)}">${esc(j.title)}</textarea>`
      + `<label class="lb">본문</label><textarea data-f="body" rows="${rows(j.body, 6)}">${esc(j.body)}</textarea>`
      + `<label class="lb">결말 (답글로 보내면 본문 아래 답글)</label><textarea data-f="reply" rows="${rows(j.reply, 2)}">${esc(j.reply)}</textarea>`
      + `</div><div class="hs-img">${img}`
      + (sent ? '' : `<select class="input" data-style>${opts}</select><button class="btn sm tinted" data-j="image" ${busyImg(j) ? 'disabled' : ''} style="width:100%">${j.img === 'done' ? '이미지 다시 생성' : '이미지 생성'}</button>`)
      + (j.imgPrompt ? `<details><summary>프롬프트</summary>${esc(j.imgScene)}<br>${esc(j.imgPrompt)}</details>` : '')
      + `</div></div><div class="hs-acts">`
      + `<button class="btn sm secondary" data-j="copy">복사</button>`
      + (sent ? '' : `<button class="btn sm secondary" data-j="save">저장</button><button class="btn sm" data-j="draft" data-with="1">초안으로 (결말은 답글)</button><button class="btn sm secondary" data-j="draft" data-with="0">초안으로 (한 글)</button><button class="btn sm secondary" data-j="redo">다시 쓰기</button>`)
      + `<button class="btn sm secondary" data-j="delete">삭제</button></div>`;
    return h;
  };
  const texts = (el) => Object.fromEntries([...el.querySelectorAll('textarea[data-f]')].map((t) => [t.dataset.f, t.value]));
  const put = (j, first) => {
    jobs.set(j.id, j);
    let el = document.getElementById('j' + j.id);
    if (!el) { el = document.createElement('article'); el.className = 'hs-card'; el.id = 'j' + j.id; first ? box.prepend(el) : box.append(el); }
    const keep = j.status === 'done' && el.querySelector('textarea[data-f]') ? texts(el) : null;   // edits not saved yet survive a poll refresh
    el.innerHTML = card(j);
    if (keep) el.querySelectorAll('textarea[data-f]').forEach((t) => { if (keep[t.dataset.f] !== undefined) t.value = keep[t.dataset.f]; });
    empty.hidden = true;
    document.getElementById('hsJobN').textContent = jobs.size;
    el.querySelectorAll('[data-j]').forEach((b) => b.addEventListener('click', async () => {
      const act = b.dataset.j;
      if (act === 'copy') {
        const t = texts(el);
        await navigator.clipboard.writeText([t.title, t.body, t.reply].filter(Boolean).join('\n\n'));
        return toast('복사했습니다.');
      }
      if (act === 'delete' && !confirm('이 썰을 삭제할까요?')) return;
      const data = ['save', 'draft', 'image'].includes(act) ? texts(el) : {};
      if (act === 'draft') data.with = b.dataset.with;
      if (act === 'image') data.style = el.querySelector('[data-style]').value;
      b.disabled = true;
      try {
        const r = await post('/job/' + j.id + '/' + act, data);
        if (!r.ok) { toast(r.error, true); return; }
        toast(r.msg);
        if (act === 'delete') { el.remove(); jobs.delete(j.id); document.getElementById('hsJobN').textContent = jobs.size; return; }
        if (r.job) put(r.job);
      } catch (err) { toast('요청 실패: ' + err.message, true); } finally { b.disabled = false; }
    }));
  };
  [...jobs.values()].forEach((j) => put(j));
  if (location.hash.startsWith('#j') && location.hash.length > 2) document.querySelector(location.hash)?.scrollIntoView();

  setInterval(async () => {
    const ids = [...jobs.values()].filter((j) => j.status === 'queued' || j.status === 'running' || busyImg(j) || j.draft === -1).map((j) => j.id);
    if (!ids.length || document.hidden) return;
    try {
      const r = await (await fetch(U + '/status?ids=' + ids.join(','), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
      for (const j of r.jobs) {
        const o = jobs.get(j.id);
        if (o && (o.status !== j.status || o.img !== j.img || o.draft !== j.draft)) put(j);
      }
    } catch (err) { /* next round */ }
  }, 4000);
})();
</script>
<?= $this->endSection() ?>
