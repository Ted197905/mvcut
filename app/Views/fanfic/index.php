<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php use App\Controllers\Fanfic; ?>
<style>
main.wide.settings.fanfic { max-width: 980px; }
.ff-form { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px 12px; align-items: end; }
.ff-form .wide { grid-column: 1 / -1; }
.ff-form .two { grid-column: span 2; }
.ff-form select.input, .ff-form input.input { width: 100%; }
.ff-card { background: var(--bg-elev); border-radius: 16px; padding: 16px 18px; box-shadow: var(--shadow-sm); margin-bottom: 14px; }
.ff-head { display: flex; flex-wrap: wrap; gap: 6px 8px; align-items: center; margin-bottom: 10px; font-size: 13px; color: var(--label2); }
.ff-head b { color: var(--label); font-size: 15px; }
.ff-card textarea { width: 100%; font: inherit; font-size: 15px; line-height: 1.6; border: 1px solid var(--separator); border-radius: 10px; padding: 10px 12px; background: var(--bg); color: var(--label); resize: vertical; margin-bottom: 8px; }
.ff-card label.lb { display: block; font-size: 12px; color: var(--label2); margin: 2px 0 4px; }
.ff-note { font-size: 13px; color: var(--label2); margin: 0 0 8px; }
.ff-note summary { cursor: pointer; color: var(--blue); }
.ff-warn { font-size: 13px; color: #b26a00; margin: 0 0 8px; }
.ff-err { color: var(--red); font-size: 14px; margin: 0 0 8px; }
.ff-wait { color: var(--label2); font-size: 14px; margin: 0 0 8px; }
.ff-btns { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.ff-btns .spacer { flex: 1; }
.ff-count { font-size: 12px; color: var(--label2); font-variant-numeric: tabular-nums; }
.ff-off { background: var(--red-tint); color: var(--red); border-radius: 12px; padding: 10px 14px; font-size: 14px; margin-bottom: 14px; }
.ff-tr { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; }
.ff-tr h3 { font-size: 15px; margin: 0 0 8px; }
.ff-tb { width: 100%; border-collapse: collapse; font-size: 13px; }
.ff-tb th { text-align: left; color: var(--label2); font-weight: 500; padding: 4px 6px; }
.ff-tb td { padding: 5px 6px; box-shadow: inset 0 0.5px 0 var(--separator); }
.ff-tb .up { color: var(--red); font-weight: 600; }
.ff-sg { display: grid; grid-template-columns: minmax(0, 1fr) 130px auto auto; gap: 6px; align-items: center; font-size: 14px; padding: 6px 0; box-shadow: inset 0 0.5px 0 var(--separator); }
@media (max-width: 700px) { .ff-sg { grid-template-columns: 1fr 1fr; } .ff-sg span { grid-column: 1 / -1; } }
.ff-rules { font-size: 13px; color: var(--label2); line-height: 1.6; margin: 0; padding-left: 18px; }
@media (max-width: 700px) { .ff-form { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
<main class="wide settings fanfic">
  <h1>팬픽 썰</h1>
  <p class="muted small" style="margin-top:-6px">가상 그룹 노바리움(NOVARIUM)과 같은 소속사 인물들의 팬픽을 로컬 모델(Gemma4 / Qwen4)이 씁니다. 인물, 장르, 출발 상황, 문체, 금지선은 미리 정해 둔 지시서를 따르고 모델은 그 안에서만 씁니다.</p>
  <?php if (! $on): ?><div class="ff-off">"팬픽 썰 작성" 스위치가 꺼져 있어 요청이 대기만 합니다. 설정 &gt; 자동 기능에서 켜 주세요.</div><?php endif ?>

  <section class="set-card">
    <h2>새로 쓰기</h2>
    <form class="ff-form" id="ffForm">
      <div class="two"><label>주인공</label><select class="input" id="ffMember"><option value="any">돌아가며</option><?php foreach ($members as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach ?></select></div>
      <div class="two"><label>장르</label><select class="input" id="ffTrope"><option value="any">돌아가며</option><?php foreach ($tropes as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach ?></select></div>
      <div><label>조합</label><select class="input" id="ffPair"><option value="any">돌아가며</option><?php foreach (Fanfic::PAIRS as $k => $v): ?><option value="<?= $k ?>"<?= $k === 'het' ? ' selected' : '' ?>><?= esc($v) ?></option><?php endforeach ?></select></div>
      <div><label>키워드 (비우면 트렌드에서)</label><input class="input" id="ffKw" maxlength="100"></div>
      <div class="two"><label>형식</label><select class="input" id="ffForm2"><?php foreach (Fanfic::FORMS as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach ?></select></div>
      <div><label>모델</label><select class="input" id="ffModel"><?php foreach (Fanfic::MODELS as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach ?></select></div>
      <div><label>편수</label><select class="input" id="ffN"><option>1</option><option>2</option><option>3</option><option>5</option></select></div>
      <div class="wide"><label>출발 상황 (비우면 장르에 준비된 상황 중 하나)</label><input class="input" id="ffSeed" maxlength="300" placeholder="예: 비 오는 날 녹음실 앞, 우산이 하나뿐이다"></div>
      <div class="wide"><label>추가 지시</label><input class="input" id="ffNote" maxlength="500" placeholder="예: 여주는 방송 작가, 마지막은 그의 메시지 한 줄로"></div>
      <div class="wide" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
        <button class="btn" type="submit">쓰기</button>
        <label style="display:flex;gap:6px;align-items:center;font-size:14px;margin:0"><input type="checkbox" id="ffTrend"<?= ! empty($suggest['trend']) ? ' checked' : ' disabled' ?>> 트렌드 반영<?= empty($suggest['trend']) ? ' (정리된 트렌드가 아직 없음)' : '' ?></label>
        <span style="flex:1"></span>
        <a class="btn sm ghost" href="<?= site_url('fanfic/config') ?>">설정 편집 (그룹, 멤버, 장르, 상황, 문체)</a>
      </div>
    </form>
    <details style="margin-top:12px"><summary class="muted small" style="cursor:pointer">지키는 선</summary>
      <ul class="ff-rules">
        <li>가상 인물만: 실존 연예인, 그룹, 소속사, 방송, 노래 이름이 들어가면 한 번 다시 쓰고, 그래도 있으면 저장하지 않습니다. 요청란에 실존 이름을 넣어도 쓰지 않습니다.</li>
        <li>등장인물은 모두 성인(멤버 23~27세, 여주 23~29세), 학교 배경 없음.</li>
        <li>15세 수위: 손잡기, 포옹, 짧은 입맞춤까지. 넘는 표현이 걸리면 같은 방식으로 다시 쓰거나 저장하지 않습니다. BL, GL, 지배와 복종의 텐션 장르도 같은 수위입니다.</li>
        <li>모든 글은 본문을 기승에서 끊고 나머지를 답글로 나눕니다.</li>
        <li>초안으로 보내면 글 끝에 "※ 가상의 인물과 그룹으로 쓴 창작물입니다." 한 줄이 붙습니다.</li>
        <li>자동 검사는 낱말 기준이라 놓칠 수 있습니다. 게시 전에 한 번 읽어 주세요.</li>
      </ul>
    </details>
  </section>

  <section class="set-card">
    <details<?= $trends ? '' : ' open' ?>>
      <summary><b>트렌드</b> <span class="muted small"><?= $trends ? '목록 읽은 때 ' . esc(\App\Libraries\XWatch::kst(strtotime($trends['at'] . ' UTC'), 'n/j H:i')) . ' · ' . array_sum($trends['counts']) . '건' : '아직 읽은 목록이 없습니다' ?><?= $asked ? ' · 다시 읽기 요청됨' : '' ?></span></summary>
      <?php if (! $trendOn): ?><div class="ff-off" style="margin-top:10px">"팬픽 트렌드" 스위치가 꺼져 있어 목록을 읽지 않습니다.</div><?php endif ?>
      <p class="muted small" style="margin:10px 0">팬픽 사이트(FanPlus)의 종합/월간/주간/실시간 베스트와 신작 목록, X의 팬픽 글(좋아요 100+), 커뮤니티 제목을 하루 2번 읽습니다. 저장하는 것은 제목, 작가가 쓴 한 줄 소개, 수치, 링크뿐이고 작품 본문은 읽지 않습니다. 모델에는 실존 인물 이름을 가린 제목과 소개만 넘겨 흐름을 정리하게 합니다.
        <button class="btn sm ghost" type="button" id="ffLearn">지금 다시 읽기</button></p>
      <?php if ($trends): ?>
      <div class="ff-tr">
        <div>
          <h3>무엇을 읽는가 (제목과 소개의 소재)</h3>
          <table class="ff-tb"><tr><th>소재</th><th>종합+월간</th><th>주간+실시간+신작</th><th>예</th></tr>
          <?php foreach ($trends['motifs'] as $m): if ($m['base'] < 0.02 && $m['now'] < 0.02) continue; ?>
            <tr><td><?= esc($m['label']) ?></td><td><?= round($m['base'] * 100) ?>%</td>
              <td><?= round($m['now'] * 100) ?>%<?= $m['now'] - $m['base'] >= 0.03 ? ' <span class="up">+' . round(($m['now'] - $m['base']) * 100) . '</span>' : '' ?></td>
              <td class="muted small"><?php foreach (array_slice($m['examples'], 0, 2) as $e): ?><a href="<?= esc($e['url']) ?>" target="_blank" rel="noopener noreferrer"><?= esc(mb_strimwidth($e['title'], 0, 28, '...')) ?></a> <?php endforeach ?></td></tr>
          <?php endforeach ?></table>
          <?php if (! empty($trends['keywords'])): ?><p style="font-size:13px;line-height:1.9;margin:8px 0"><b>최근 목록에서 늘어난 낱말</b> (트렌드 반영 글에 하나씩 들어감):
            <?php foreach (array_slice($trends['keywords'], 0, 24) as $k): ?><span class="ck-badge" title="<?= (int) $k['n'] ?>건, <?= esc($k['lift']) ?>배"><?= esc($k['kw']) ?></span> <?php endforeach ?></p><?php endif ?>
          <p class="muted small">제목 길이 중앙 <?= (int) $trends['titles']['len'] ?>자 · 문장/대사형 제목 <?= round($trends['titles']['quote'] * 100) ?>% · 베스트 작품의 화 수 중앙 <?= (int) $trends['titles']['episodes'] ?>화 · <?= esc(implode(', ', array_map(static fn ($k, $v) => $k . ' ' . $v, array_keys($trends['counts']), $trends['counts']))) ?></p>
        </div>
        <div>
          <h3>모델이 정리한 흐름<?= ! empty($suggest['at']) ? ' <span class="muted small">' . esc(\App\Libraries\XWatch::kst(strtotime($suggest['at'] . ' UTC'), 'n/j H:i')) . ' · ' . (int) ($suggest['read'] ?? 0) . '작품</span>' : '' ?></h3>
          <?php if (! empty($suggest['trend'])): ?><p style="white-space:pre-wrap;font-size:14px;line-height:1.6;margin:0 0 10px"><?= esc($suggest['trend']) ?></p>
          <?php else: ?><p class="muted small">아직 없습니다. 목록을 읽은 뒤 모델 워커가 정리합니다 (몇 분).</p><?php endif ?>
          <?php if (! empty($suggest['seeds'])): ?>
            <h3>제안된 출발 상황 <span class="muted small">쓸 만한 것만 장르에 추가</span></h3>
            <?php foreach ($suggest['seeds'] as $sd): ?>
              <div class="ff-sg"><span><?= esc($sd['text']) ?></span>
                <select class="input"><?php foreach ($tropes as $k => $v): ?><option value="<?= $k ?>"<?= $sd['trope'] === $k ? ' selected' : '' ?>><?= esc($v) ?></option><?php endforeach ?></select>
                <button class="btn sm secondary" type="button" data-seed="<?= esc($sd['text']) ?>">추가</button>
                <button class="btn sm ghost" type="button" data-use="<?= esc($sd['text']) ?>">이걸로 쓰기</button></div>
            <?php endforeach ?>
          <?php endif ?>
        </div>
      </div>
      <details class="ff-note" style="margin-top:10px"><summary>주간 베스트 <?= count($trends['weekly']) ?> · X <?= count($trends['x']) ?> · 커뮤니티 <?= count($trends['community']) ?></summary>
        <ol class="ff-rules"><?php foreach ($trends['weekly'] as $w): ?><li><a href="<?= esc($w['url']) ?>" target="_blank" rel="noopener noreferrer"><?= esc($w['title']) ?></a> · 조회 <?= number_format((int) $w['views']) ?> · <?= esc($w['summary']) ?></li><?php endforeach ?></ol>
        <ul class="ff-rules"><?php foreach ($trends['x'] as $x): ?><li><a href="<?= esc($x['url']) ?>" target="_blank" rel="noopener noreferrer">X</a> · 조회 <?= number_format((int) $x['views']) ?> · <?= esc($x['text']) ?></li><?php endforeach ?>
          <?php foreach ($trends['community'] as $c): ?><li><a href="<?= esc($c['url']) ?>" target="_blank" rel="noopener noreferrer"><?= esc($c['title']) ?></a></li><?php endforeach ?></ul>
      </details>
      <?php endif ?>
    </details>
  </section>

  <section class="set-card">
    <details<?= (int) $auto['n'] ? ' open' : '' ?>>
      <summary><b>자동 작성</b> <span class="muted small"><?= (int) $auto['n'] ? '매일 0~8시에 ' . (int) $auto['n'] . '편' : '꺼짐' ?></span></summary>
      <form class="ff-form" id="ffAuto" style="margin-top:12px">
        <div><label>하룻밤 편수 (0 = 끔)</label><input class="input" type="number" id="faN" min="0" max="30" value="<?= (int) $auto['n'] ?>"></div>
        <div><label>모델</label><select class="input" id="faModel"><?php foreach (Fanfic::MODELS as $k => $v): ?><option value="<?= $k ?>"<?= $auto['model'] === $k ? ' selected' : '' ?>><?= esc($v) ?></option><?php endforeach ?></select></div>
        <div><label>형식</label><select class="input" id="faForm"><option value="any">돌아가며</option><?php foreach (Fanfic::FORMS as $k => $v): ?><option value="<?= $k ?>"<?= $auto['form'] === $k ? ' selected' : '' ?>><?= esc(explode(' (', $v)[0]) ?></option><?php endforeach ?></select></div>
        <div><label>조합</label><select class="input" id="faPair"><option value="any">돌아가며 (HL, BL, HL, GL)</option><?php foreach (Fanfic::PAIRS as $k => $v): ?><option value="<?= $k ?>"<?= $auto['pairing'] === $k ? ' selected' : '' ?>><?= esc($v) ?></option><?php endforeach ?></select></div>
        <div><button class="btn sm" type="submit">저장</button></div>
        <p class="wide muted small" style="margin:0">0시부터 8시 사이, 기다리는 글이 없을 때 한 편씩 넣습니다. 장르는 최근 2주 동안 가장 적게 쓴 것부터, 주인공은 돌아가며, 트렌드 흐름과 트렌드 키워드를 넣어 씁니다. 쓴 글은 아래 결과에 "자동"으로 쌓이고, 초안으로 보내는 것은 직접 합니다. 채팅 중이면 기다립니다.</p>
      </form>
    </details>
  </section>

  <section>
    <h2>결과</h2>
    <p class="muted" id="ffEmpty" hidden>아직 쓴 글이 없습니다.</p>
    <div id="ffJobs"></div>
  </section>
</main>
<script>
(() => {
  const U = <?= json_encode(rtrim(site_url('fanfic'), '/')) ?>;
  const box = document.getElementById('ffJobs'), empty = document.getElementById('ffEmpty');
  const jobs = new Map(<?= json_encode(array_map(static fn ($j) => [$j['id'], $j], $jobs), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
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
  const rows = (s, min) => Math.max(min, Math.min(30, String(s || '').split('\n').length + Math.floor(String(s || '').length / 60)));
  const card = (j) => {
    const done = j.status === 'done', sent = j.draft !== 0, ssul = j.form === 'ssul';
    const who = j.partner ? ' x ' + esc(j.partner) : '';
    const head = `<div class="ff-head"><span class="ck-badge ${j.cls}">${esc(j.label)}</span><b>${esc(j.member)}${who}</b>
      <span>${j.pairing ? esc(j.pairing) + ' · ' : ''}${esc(j.trope)} · ${esc(j.formName)} · ${esc(j.model)}${j.keyword ? ' · 키워드 ' + esc(j.keyword) : ''}${j.trend ? ' · 트렌드 반영' : ''}${j.auto ? ' · 자동' : ''}${j.parent ? ' · #' + j.parent + '의 다음 화' : ''} · ${esc(j.when)}</span>
      <span class="ck-badge warn" title="가상의 인물과 그룹으로 쓴 창작물">창작</span>${sent ? `<span class="ck-badge ok">${j.draft > 0 ? '초안 #' + j.draft : '초안으로 보내는 중'}</span>` : ''}</div>`;
    let body = '';
    if (j.status === 'queued' || j.status === 'running') body = `<p class="ff-wait">${j.status === 'running' ? '쓰는 중입니다...' : '차례를 기다립니다...'}${j.note ? ' (지시: ' + esc(j.note) + ')' : ''}</p>`;
    if (j.status === 'failed') body = `<p class="ff-err">${esc(j.error || '실패')}</p>`;
    if (done) {
      body = (j.warn ? `<p class="ff-warn">${esc(j.warn)}</p>` : '')
        + `<details class="ff-note"><summary>출발 상황과 구상</summary><p>${esc(j.seed)}${j.note ? '<br>지시: ' + esc(j.note) : ''}</p><p style="white-space:pre-wrap">${esc(j.plan)}</p></details>`
        + `<label class="lb">${ssul ? '첫 줄 (훅)' : '제목'}</label><textarea data-f="title" rows="${rows(j.title, 1)}">${esc(j.title)}</textarea>`
        + `<label class="lb">본문 (기승: 여기서 끊김)</label><textarea data-f="body" rows="${rows(j.body, 8)}">${esc(j.body)}</textarea>`
        + `<label class="lb">답글 (전결: 타래로 보내면 본문 아래 답글)</label><textarea data-f="reply" rows="${rows(j.reply, 3)}">${esc(j.reply)}</textarea>`;
    }
    const btns = `<div class="ff-btns">`
      + (done ? `<button class="btn sm" type="button" data-a="copy">복사</button><button class="btn sm secondary" type="button" data-a="save">저장</button>`
              + (sent ? '' : `<button class="btn sm tinted" type="button" data-a="draft" data-with="0">초안으로 (한 글)</button>`
                           + (j.reply ? `<button class="btn sm tinted" type="button" data-a="draft" data-with="1">초안으로 (타래)</button>` : ''))
              + `<button class="btn sm ghost" type="button" data-a="next" title="같은 인물과 형식으로 이어지는 다음 이야기">다음 화</button><span class="ff-count" data-count></span>` : '')
      + `<span class="spacer"></span>`
      + ((done || j.status === 'failed') && !sent ? `<button class="btn sm ghost" type="button" data-a="redo">다시 쓰기</button>` : '')
      + (j.status !== 'running' ? `<button class="btn sm ghost" type="button" data-a="delete" style="color:var(--red)">삭제</button>` : '') + `</div>`;
    return `<div class="ff-card" id="j${j.id}" data-id="${j.id}">${head}${body}${btns}</div>`;
  };
  const count = (el) => {
    const c = el.querySelector('[data-count]'); if (!c) return;
    c.textContent = [...el.querySelectorAll('textarea')].reduce((a, t) => a + t.value.length, 0).toLocaleString() + '자';
  };
  const put = (j, top) => {
    jobs.set(j.id, j);
    const old = document.getElementById('j' + j.id), t = document.createElement('template');
    t.innerHTML = card(j);
    const el = t.content.firstElementChild;
    if (old) old.replaceWith(el); else if (top) box.prepend(el); else box.append(el);
    count(el); empty.hidden = true;
  };
  [...jobs.values()].sort((a, b) => b.id - a.id).forEach((j) => put(j, false));
  empty.hidden = jobs.size > 0;

  const text = (el) => {
    const v = (f) => (el.querySelector(`textarea[data-f="${f}"]`) || { value: '' }).value.trim();
    return { title: v('title'), body: v('body'), reply: v('reply') };
  };
  box.addEventListener('input', (e) => { const el = e.target.closest('.ff-card'); if (el) count(el); });
  box.addEventListener('click', async (e) => {
    const b = e.target.closest('button[data-a]'); if (!b) return;
    const el = b.closest('.ff-card'), id = +el.dataset.id, a = b.dataset.a;
    try {
      if (a === 'copy') {
        const t = text(el);
        await navigator.clipboard.writeText([t.title, t.body, t.reply].filter(Boolean).join('\n\n'));
        return toast('복사했습니다.');
      }
      if (a === 'delete' && !confirm('이 글을 삭제할까요?')) return;
      let data = {};
      if (a === 'save') data = text(el);
      if (a === 'draft') data = { ...text(el), with: b.dataset.with };
      if (a === 'next') { const n = prompt('다음 화에 대한 지시 (비워도 됩니다)', ''); if (n === null) return; data = { note: n }; }
      b.disabled = true;
      const r = await post('/' + id + '/' + a, data);
      b.disabled = false;
      if (!r.ok) return toast(r.error || '실패했습니다.', true);
      toast(r.msg || '완료');
      if (a === 'delete') { el.remove(); jobs.delete(id); empty.hidden = jobs.size > 0; }
      else if (r.job) put(r.job);
      for (const j of r.jobs || []) put(j, true);
    } catch (err) { b.disabled = false; toast('요청에 실패했습니다: ' + err.message, true); }
  });

  const val = (id) => document.getElementById(id).value;
  document.getElementById('ffForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const r = await post('/jobs', { member: val('ffMember'), trope: val('ffTrope'), form: val('ffForm2'), model: val('ffModel'), n: val('ffN'), seed: val('ffSeed'), note: val('ffNote'), trend: document.getElementById('ffTrend').checked ? '1' : '0', pairing: val('ffPair'), keyword: val('ffKw') });
      if (!r.ok) return toast(r.error || '실패했습니다.', true);
      toast(r.msg);
      for (const j of r.jobs) put(j, true);
    } catch (err) { toast('요청에 실패했습니다: ' + err.message, true); }
  });

  document.getElementById('ffAuto').addEventListener('submit', async (e) => {
    e.preventDefault();
    try { const r = await post('/auto', { n: val('faN'), model: val('faModel'), form: val('faForm'), pairing: val('faPair') }); toast(r.msg || r.error, !r.ok); } catch (err) { toast('요청에 실패했습니다: ' + err.message, true); }
  });
  document.getElementById('ffLearn').addEventListener('click', async (e) => {
    try { const r = await post('/learn', {}); toast(r.msg || r.error, !r.ok); e.target.disabled = true; } catch (err) { toast('요청에 실패했습니다: ' + err.message, true); }
  });
  document.addEventListener('click', async (e) => {
    const a = e.target.closest('button[data-seed]'), u = e.target.closest('button[data-use]');
    if (u) { document.getElementById('ffSeed').value = u.dataset.use; document.getElementById('ffTrope').value = u.parentElement.querySelector('select').value; document.getElementById('ffSeed').scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    if (!a) return;
    try { const r = await post('/seed', { trope: a.parentElement.querySelector('select').value, text: a.dataset.seed }); toast(r.msg || r.error, !r.ok); if (r.ok) a.disabled = true; } catch (err) { toast('요청에 실패했습니다: ' + err.message, true); }
  });

  setInterval(async () => {
    const ids = [...jobs.values()].filter((j) => j.status === 'queued' || j.status === 'running' || j.draft === -1).map((j) => j.id);
    if (!ids.length || document.hidden) return;
    try {
      const r = await (await fetch(U + '/status?ids=' + ids.join(','), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
      for (const j of r.jobs) { const o = jobs.get(j.id); if (o && (o.status !== j.status || o.draft !== j.draft)) put(j); }
    } catch (err) { /* next round */ }
  }, 4000);
})();
</script>
<?= $this->endSection() ?>
