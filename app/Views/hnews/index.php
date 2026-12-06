<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
use App\Controllers\Hnews;
use App\Controllers\Collect;
$qs = static fn (array $over) => site_url('hnews') . '?' . http_build_query(array_filter(array_merge(['q' => $q, 'h' => $hrs, 'only' => $only, 'sort' => $sort], $over), static fn ($v) => $v !== '' && $v !== null));
$pages = (int) ceil($total / $per);
?>
<style>
main.wide.settings.hnews { max-width: 1000px; }
.hn-seg { display: inline-flex; background: var(--fill); border-radius: 9px; padding: 2px; margin-bottom: 14px; }
.hn-seg button { border: 0; background: none; padding: 6px 16px; border-radius: 7px; font: inherit; font-size: 14px; color: var(--label); cursor: pointer; }
.hn-seg button.on { background: var(--bg-elev); box-shadow: var(--shadow-sm); font-weight: 600; }
.hn-bar { display: flex; flex-wrap: wrap; gap: 8px 10px; align-items: center; margin-bottom: 12px; }
.hn-bar .spacer { flex: 1; }
.hn-bar .input { width: auto; flex: 0 1 auto; }
.hn-bar input[type=search] { flex: 1 1 200px; }
.hn-new { display: none; background: var(--blue-tint, rgba(0,122,255,.12)); color: var(--blue); border-radius: 12px; padding: 9px 14px; font-size: 14px; margin-bottom: 12px; cursor: pointer; text-align: center; }
.hn-topic, .hn-card { background: var(--bg-elev); border-radius: 16px; padding: 14px 16px; box-shadow: var(--shadow-sm); margin-bottom: 12px; }
.hn-topic.gone { opacity: .4; }
.hn-meta { display: flex; flex-wrap: wrap; gap: 4px 8px; align-items: center; font-size: 12.5px; color: var(--label2); margin-bottom: 4px; }
.hn-title { font-weight: 600; font-size: 15.5px; margin: 0 0 8px; overflow-wrap: anywhere; }
.hn-items { margin: 0 0 10px; padding: 0; list-style: none; font-size: 13.5px; }
.hn-items li { padding: 5px 0; box-shadow: inset 0 0.5px 0 var(--separator); overflow-wrap: anywhere; }
.hn-items .s { color: var(--label2); font-size: 12px; }
.hn-acts { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.hn-acts input.input { flex: 1; min-width: 160px; font-size: 13px; padding: 6px 10px; }
.hn-card textarea { width: 100%; font: inherit; font-size: 15px; line-height: 1.55; border: 1px solid var(--separator); border-radius: 10px; padding: 10px 12px; background: var(--bg); color: var(--label); resize: vertical; margin-bottom: 8px; }
.hn-card label.lb { display: block; font-size: 12px; color: var(--label2); margin: 2px 0 4px; }
.hn-grid { display: grid; grid-template-columns: minmax(0, 1fr) 240px; gap: 14px; }
.hn-img { width: 240px; }
.hn-img img { width: 240px; height: 240px; object-fit: cover; border-radius: 12px; display: block; background: var(--fill); }
.hn-img .ph { width: 240px; height: 240px; border-radius: 12px; background: var(--fill); display: flex; align-items: center; justify-content: center; text-align: center; font-size: 13px; color: var(--label2); padding: 12px; box-sizing: border-box; }
.hn-img select { width: 100%; margin: 8px 0 6px; }
.hn-img details { font-size: 12px; color: var(--label2); margin-top: 6px; }
.hn-note { font-size: 13px; color: #b26a00; margin: 0 0 8px; }
.hn-err { color: var(--red); font-size: 14px; margin: 0 0 8px; }
.hn-wait { color: var(--label2); font-size: 14px; margin: 0 0 8px; }
.hn-src { font-size: 13px; color: var(--label2); margin: 0 0 10px; }
.hn-src summary { cursor: pointer; color: var(--blue); }
.hn-src ol { margin: 6px 0 0; padding-left: 20px; }
.hn-src li.unused { opacity: .55; }
.hn-off { background: var(--red-tint); color: var(--red); border-radius: 12px; padding: 10px 14px; font-size: 14px; margin-bottom: 14px; }
.hn-pager { display: flex; gap: 6px; justify-content: center; margin: 16px 0; flex-wrap: wrap; }
.hn-count { font-size: 12px; color: var(--label2); font-variant-numeric: tabular-nums; }
@media (max-width: 760px) { .hn-grid { grid-template-columns: minmax(0, 1fr); } .hn-img, .hn-img img, .hn-img .ph { width: 100%; height: auto; aspect-ratio: 1; } }
</style>
<main class="wide settings hnews">
  <h1>한류 뉴스</h1>
  <p class="muted small" style="margin-top:-6px">수집기가 모으는 한류/아이돌 소식(국내외 뉴스 사이트와 웹진, 뉴스 계정, 커뮤니티)을 5분마다 같은 사건끼리 묶어 순위를 매깁니다. 글은 자동으로 쓰지 않고, 고른 이슈만 로컬 모델(Qwen3.6)이 수집된 자료만으로 뉴스 글 또는 사실 기반 썰로 쓴 뒤 한 줄씩 자료와 대조합니다.</p>
  <?php if (! $on['collect']): ?><div class="hn-off">"목록 수집" 스위치가 꺼져 있어 새 소식이 들어오지 않습니다. 설정 &gt; 자동 기능에서 켜 주세요.</div><?php endif ?>
  <?php if (! $on['hnews']): ?><div class="hn-off">"한류 이슈 선정" 스위치가 꺼져 있어 이슈 목록이 갱신되지 않습니다.</div><?php endif ?>
  <?php if (! $on['hnews_ai']): ?><div class="hn-off">"한류 뉴스 작성" 스위치가 꺼져 있어 작성 요청이 대기만 합니다.</div><?php endif ?>

  <div class="hn-seg" role="tablist">
    <button type="button" data-tab="lib" class="on">이슈 <span class="hn-count"><?= number_format($total) ?></span></button>
    <button type="button" data-tab="jobs">만든 글 <span class="hn-count" id="hnJobN"><?= count($jobs) ?></span></button>
  </div>

  <section id="tab-lib">
    <form class="hn-bar" method="get" action="<?= site_url('hnews') ?>">
      <input class="input" type="search" name="q" value="<?= esc($q, 'attr') ?>" placeholder="이슈/아이돌 검색">
      <select class="input" name="h">
        <?php foreach ([6 => '6시간', 24 => '24시간', 48 => '48시간', 96 => '4일'] as $k => $v): ?><option value="<?= $k ?>" <?= $hrs === $k ? 'selected' : '' ?>>최근 <?= $v ?></option><?php endforeach ?>
      </select>
      <select class="input" name="only">
        <?php foreach (['multi' => '2곳 이상 보도', 'hot' => '추천 소재', 'idol' => '키워드 아이돌', 'news' => '기사 있는 것', 'all' => '전체'] as $k => $v): ?><option value="<?= $k ?>" <?= $only === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach ?>
      </select>
      <select class="input" name="sort">
        <option value="score" <?= $sort === 'score' ? 'selected' : '' ?>>점수순</option>
        <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>최신순</option>
      </select>
      <button class="btn sm" type="submit">보기</button>
      <span class="spacer"></span>
      <span class="hn-count">이슈 갱신 <?= esc(Collect::when($last)) ?: '-' ?> · 최근 1시간 수집 <?= number_format((int) ($col['n'] ?? 0)) ?>건 (한류 <?= number_format((int) ($col['rel'] ?? 0)) ?>)</span>
    </form>
    <div class="hn-new" id="hnNew"></div>
    <?php if (! $topics): ?><p class="muted">조건에 맞는 이슈가 없습니다. 수집을 다시 켠 직후에는 글이 쌓이고 번역되는 데 시간이 걸립니다.</p><?php endif ?>
    <?php foreach ($topics as $t): $idols = json_decode((string) $t['idols'], true) ?: []; ?>
      <article class="hn-topic" data-topic="<?= $t['id'] ?>">
        <div class="hn-meta">
          <?php if ($t['hot']): ?><span class="ck-badge ok" title="여러 곳이 다룸 / 속보성 / 키워드 아이돌">추천</span><?php endif ?>
          <?php if ($t['breaking']): ?><span class="ck-badge bad">속보성</span><?php endif ?>
          <?php if ($t['event'] && isset(Hnews::EVENTS[$t['event']])): ?><span class="ck-badge"><?= esc(Hnews::EVENTS[$t['event']]) ?></span><?php endif ?>
          <span>기사 <?= (int) $t['n_news'] ?> · 커뮤니티 <?= (int) $t['n_comm'] ?> · <?= (int) $t['n_src'] ?>곳</span>
          <?php if ($t['langs']): ?><span>· <?= esc($t['langs']) ?></span><?php endif ?>
          <span>· <?= esc(Collect::when($t['last_seen'])) ?></span>
          <span>· 점수 <?= number_format((float) $t['score'], 1) ?></span>
          <?php foreach (array_slice($idols, 0, 4) as $n): ?><span class="ck-badge"><?= esc($n) ?></span><?php endforeach ?>
          <?php foreach ($made[$t['id']] ?? [] as $m): ?><span class="ck-badge ok"><?= esc($m) ?></span><?php endforeach ?>
        </div>
        <p class="hn-title"><?= esc($t['title']) ?></p>
        <ul class="hn-items" hidden></ul>
        <div class="hn-acts">
          <input class="input" type="text" maxlength="500" placeholder="추가 요청 (선택)" data-note>
          <button class="btn sm" type="button" data-act="make" data-kind="news">뉴스 작성</button>
          <button class="btn sm tinted" type="button" data-act="make" data-kind="ssul">AI 썰</button>
          <button class="btn sm secondary" type="button" data-act="items">자료 보기</button>
          <button class="btn sm secondary" type="button" data-act="hide">숨기기</button>
        </div>
      </article>
    <?php endforeach ?>
    <?php if ($pages > 1): ?>
      <nav class="hn-pager">
        <?php for ($i = max(1, $page - 4); $i <= min($pages, $page + 4); $i++): ?>
          <a class="btn sm <?= $i === $page ? '' : 'secondary' ?>" href="<?= esc($qs(['page' => $i]), 'attr') ?>"><?= $i ?></a>
        <?php endfor ?>
      </nav>
    <?php endif ?>
  </section>

  <section id="tab-jobs" hidden>
    <div id="hnJobs"></div>
    <p class="muted" id="hnEmpty" <?= $jobs ? 'hidden' : '' ?>>아직 만든 글이 없습니다. 이슈에서 "뉴스 작성"이나 "AI 썰"을 누르세요.</p>
  </section>
</main>
<script>
(() => {
  const U = <?= json_encode(rtrim(site_url('hnews'), '/')) ?>;
  const STYLES = <?= json_encode(Hnews::STYLES, JSON_UNESCAPED_UNICODE) ?>;
  const DRAWN = <?= json_encode($last) ?>;
  const jobs = new Map(<?= json_encode(array_map(static fn ($j) => [$j['id'], $j], $jobs), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
  const box = document.getElementById('hnJobs'), empty = document.getElementById('hnEmpty');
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
  const get = async (path) => (await fetch(U + path, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
  const rows = (s, min) => Math.max(min, Math.min(30, String(s || '').split('\n').length + Math.floor(String(s || '').length / 60)));
  const busyImg = (j) => ['queued', 'prompting', 'draw', 'drawing'].includes(j.img);
  // X's weighted length: Hangul/CJK 2, the rest 1 (the first 280 show before "더 보기")
  const weight = (s) => [...String(s || '')].reduce((n, ch) => n + (/[ᄀ-ᇿ⺀-鿿가-힯豈-﫿＀-￯]/.test(ch) || ch.codePointAt(0) > 0xffff ? 2 : 1), 0);

  const tab = (name) => {
    document.querySelectorAll('.hn-seg button').forEach((b) => b.classList.toggle('on', b.dataset.tab === name));
    document.getElementById('tab-lib').hidden = name !== 'lib';
    document.getElementById('tab-jobs').hidden = name !== 'jobs';
    history.replaceState(null, '', name === 'jobs' ? '#jobs' : location.pathname + location.search);
  };
  document.querySelectorAll('.hn-seg button').forEach((b) => b.addEventListener('click', () => tab(b.dataset.tab)));
  if (location.hash.startsWith('#j')) tab('jobs');

  // issues
  document.querySelectorAll('.hn-topic').forEach((el) => {
    const id = el.dataset.topic, list = el.querySelector('.hn-items');
    el.querySelectorAll('[data-act]').forEach((b) => b.addEventListener('click', async () => {
      const act = b.dataset.act;
      b.disabled = true;
      try {
        if (act === 'items') {
          if (!list.hidden) { list.hidden = true; b.textContent = '자료 보기'; return; }
          if (!list.dataset.on) {
            const r = await get('/topic/' + id);
            list.innerHTML = r.items.map((i) => `<li><span class="ck-badge ${i.role === 'news' ? 'ok' : ''}">${i.role === 'news' ? '기사' : '커뮤니티'}</span>
              <a href="${esc(i.url)}" target="_blank" rel="noopener noreferrer">${esc(i.title)}</a>
              <span class="s"> · ${esc(i.role === 'news' && i.host ? i.host.replace(/^www\./, '') : i.src)} · ${esc(i.when)}${i.comments ? ' · 댓글 ' + i.comments : ''}${i.views ? ' · 조회 ' + i.views.toLocaleString() : ''}
              · <a href="${esc(i.show)}" target="_blank">수집 글</a></span>${i.orig ? `<br><span class="s">${esc(i.orig)}</span>` : ''}</li>`).join('') || '<li class="s">남은 자료가 없습니다.</li>';
            list.dataset.on = '1';
          }
          list.hidden = false; b.textContent = '자료 접기';
          return;
        }
        const r = await post('/topic/' + id + '/' + act, act === 'make' ? { kind: b.dataset.kind, note: el.querySelector('[data-note]').value } : {});
        if (!r.ok) { toast(r.error, true); return; }
        toast(r.msg);
        if (act === 'make') { put(r.job, true); el.querySelector('[data-note]').value = ''; }
        if (act === 'hide') el.classList.add('gone');
      } catch (err) { toast('요청 실패: ' + err.message, true); } finally { b.disabled = false; }
    }));
  });

  // jobs
  const card = (j) => {
    const done = j.status === 'done', sent = j.draft !== 0, ssul = j.kind === 'ssul';
    let h = `<div class="hn-meta"><span class="ck-badge ${j.cls}">${esc(j.label)}</span><b>#${j.id}</b><span class="ck-badge">${esc(j.kindLabel)}</span><span>${esc(j.when)}</span>`
      + (j.topic ? `<span>· ${esc(j.topic.title)}</span>` : '')
      + (done ? `<span class="ck-badge ${j.checked && !j.notes.length ? 'ok' : 'warn'}">${j.checked ? (j.notes.length ? '확인 필요 ' + j.notes.length : '자료 대조 통과') : '대조 못 함'}</span>` : '')
      + (sent ? `<span class="ck-badge ok">${j.draft > 0 ? '초안 #' + j.draft : '초안으로 보내는 중'}</span>` : '') + '</div>';
    if (j.status === 'queued' || j.status === 'running') return h + `<p class="hn-wait">${j.status === 'running' ? '쓰고 자료와 대조하는 중입니다...' : '차례를 기다립니다...'}${j.note ? ' (요청: ' + esc(j.note) + ')' : ''}</p>`;
    if (j.status === 'failed') return h + `<p class="hn-err">${esc(j.error || '실패')}</p><div class="hn-acts"><button class="btn sm secondary" data-j="redo">다시 쓰기</button><button class="btn sm secondary" data-j="delete">삭제</button></div>`;
    const text = `<label class="lb">${ssul ? '첫 줄 (훅)' : '헤드라인'}</label><textarea data-f="title" rows="${rows(j.title, 2)}">${esc(j.title)}</textarea>`
      + `<label class="lb">본문</label><textarea data-f="body" rows="${rows(j.body, 6)}">${esc(j.body)}</textarea>`
      + `<label class="lb">${ssul ? '맺는 줄' : '팬 반응'}</label><textarea data-f="reply" rows="${rows(j.reply, 2)}">${esc(j.reply)}</textarea>`;
    const img = j.imgUrl && j.img === 'done' ? `<a href="${esc(j.imgUrl)}" target="_blank"><img src="${esc(j.imgUrl)}" alt="${esc(j.imgScene)}"></a>`
      : `<div class="ph">${busyImg(j) ? esc(j.imgLabel) + '...' : j.img === 'failed' ? esc(j.imgError || '이미지 실패') : '이미지 없음: 초안에서 기사 사진을 고릅니다'}</div>`;
    const opts = Object.entries(STYLES).map(([k, v]) => `<option value="${k}" ${k === j.imgStyle ? 'selected' : ''}>${esc(v)}</option>`).join('');
    h += j.notes.map((n) => `<p class="hn-note">${esc(n)}</p>`).join('');
    h += ssul ? `<div class="hn-grid"><div>${text}</div><div class="hn-img">${img}`
        + (sent ? '' : `<select class="input" data-style>${opts}</select><button class="btn sm tinted" data-j="image" ${busyImg(j) ? 'disabled' : ''} style="width:100%">${j.img === 'done' ? '이미지 다시 생성' : '이미지 생성'}</button>`)
        + (j.imgPrompt ? `<details><summary>프롬프트</summary>${esc(j.imgScene)}<br>${esc(j.imgPrompt)}</details>` : '') + '</div></div>'
      : text;
    h += (j.sources.length ? `<details class="hn-src"><summary>${esc(j.mat || '자료')} · 출처 ${j.sources.length}건</summary><ol>` + j.sources.map((s) =>
        `<li class="${s.used ? '' : 'unused'}" value="${s.n}"><span class="ck-badge">${esc(s.kindLabel)}</span> ${s.url ? `<a href="${esc(s.url)}" target="_blank" rel="noopener noreferrer">${esc(s.title)}</a>` : esc(s.title)} <span class="hn-count">${esc(s.site)}${s.at ? ' · ' + esc(s.at) : ''}</span></li>`).join('') + '</ol></details>' : '')
      + `<div class="hn-acts"><span class="hn-count" data-len></span><span style="flex:1"></span><button class="btn sm secondary" data-j="copy">복사</button>`
      + (sent ? '' : `<button class="btn sm secondary" data-j="save">저장</button><button class="btn sm" data-j="draft" data-with="0">초안으로 (한 글)</button><button class="btn sm secondary" data-j="draft" data-with="1">초안으로 (${ssul ? '맺는 줄' : '반응'}은 답글)</button><button class="btn sm secondary" data-j="redo">다시 쓰기</button>`)
      + `<button class="btn sm secondary" data-j="delete">삭제</button></div>`;
    return h;
  };
  const texts = (el) => Object.fromEntries([...el.querySelectorAll('textarea[data-f]')].map((t) => [t.dataset.f, t.value]));
  const count = (el) => {
    const out = el.querySelector('[data-len]'); if (!out) return;
    const t = texts(el), all = [t.title, t.body, t.reply].filter(Boolean).join('\n\n');
    out.textContent = `${[...all].length}자 · 가중치 ${weight(all)} (280까지 보이고 나머지는 "더 보기")`;
  };
  const put = (j, first) => {
    jobs.set(j.id, j);
    let el = document.getElementById('j' + j.id);
    if (!el) { el = document.createElement('article'); el.className = 'hn-card'; el.id = 'j' + j.id; first ? box.prepend(el) : box.append(el); }
    const keep = j.status === 'done' && el.querySelector('textarea[data-f]') ? texts(el) : null;   // edits not saved yet survive a poll refresh
    el.innerHTML = card(j);
    if (keep) el.querySelectorAll('textarea[data-f]').forEach((t) => { if (keep[t.dataset.f] !== undefined) t.value = keep[t.dataset.f]; });
    empty.hidden = true;
    document.getElementById('hnJobN').textContent = jobs.size;
    count(el);
    el.querySelectorAll('textarea[data-f]').forEach((t) => t.addEventListener('input', () => count(el)));
    el.querySelectorAll('[data-j]').forEach((b) => b.addEventListener('click', async () => {
      const act = b.dataset.j;
      if (act === 'copy') {
        const t = texts(el);
        await navigator.clipboard.writeText([t.title, t.body, t.reply].filter(Boolean).join('\n\n'));
        return toast('복사했습니다.');
      }
      if (act === 'delete' && !confirm('이 글을 삭제할까요?')) return;
      const data = ['save', 'draft', 'image'].includes(act) ? texts(el) : {};
      if (act === 'draft') data.with = b.dataset.with;
      if (act === 'image') data.style = el.querySelector('[data-style]').value;
      b.disabled = true;
      try {
        const r = await post('/job/' + j.id + '/' + act, data);
        if (!r.ok) { toast(r.error, true); return; }
        toast(r.msg);
        if (act === 'delete') { el.remove(); jobs.delete(j.id); document.getElementById('hnJobN').textContent = jobs.size; return; }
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
      const r = await get('/status?ids=' + ids.join(','));
      for (const j of r.jobs) {
        const o = jobs.get(j.id);
        if (o && (o.status !== j.status || o.img !== j.img || o.draft !== j.draft)) put(j);
      }
    } catch (err) { /* next round */ }
  }, 4000);

  // new or changed issues since the page was drawn
  const bar = document.getElementById('hnNew');
  bar.addEventListener('click', () => location.reload());
  if (DRAWN) setInterval(async () => {
    if (document.hidden) return;
    try {
      const r = await get('/pulse?after=' + encodeURIComponent(DRAWN));
      if (r.n > 0) { bar.textContent = `새로 들어오거나 바뀐 이슈 ${r.n}건 - 눌러서 새로고침`; bar.style.display = 'block'; }
    } catch (err) { /* next round */ }
  }, 60000);
})();
</script>
<?= $this->endSection() ?>
