<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<style>
main.wide.settings.ffc { max-width: 980px; }
.fc-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px 12px; }
.fc-grid .two { grid-column: span 2; } .fc-grid .wide { grid-column: 1 / -1; }
.fc-grid input.input, .fc-grid select.input, .fc-grid textarea { width: 100%; }
.ffc textarea { font: inherit; font-size: 14px; line-height: 1.55; border: 1px solid var(--separator); border-radius: 10px; padding: 8px 10px; background: var(--bg); color: var(--label); resize: vertical; width: 100%; }
.fc-item { background: var(--bg); border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; box-shadow: inset 0 0 0 1px var(--separator); }
.fc-item summary { cursor: pointer; font-weight: 600; display: flex; gap: 8px; align-items: center; }
.fc-item summary span { font-weight: 400; color: var(--label2); font-size: 13px; }
.fc-item[open] summary { margin-bottom: 10px; }
.fc-bar { position: sticky; bottom: 56px; display: flex; gap: 10px; align-items: center; background: var(--bg-elev); border-radius: 14px; padding: 10px 14px; box-shadow: var(--shadow-md); margin-top: 16px; z-index: 5; }
.fc-bar .spacer { flex: 1; }
.fc-hint { font-size: 13px; color: var(--label2); margin: 0 0 10px; line-height: 1.6; }
@media (max-width: 700px) { .fc-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
<main class="wide settings ffc">
  <h1>팬픽 썰 설정</h1>
  <p class="muted small" style="margin-top:-6px"><a href="<?= site_url('fanfic') ?>">팬픽 썰</a>에서 모델이 따르는 지시서입니다. 저장하면 다음에 쓰는 글부터 적용됩니다.</p>
  <p class="fc-hint">여기서 무엇을 바꿔도 그대로인 것: 실존 인물/그룹/소속사 이름 검사, 수위(15세) 검사, 미성년/학교 검사, 멤버 나이 20세 이상. 멤버나 그룹 이름이 실존 이름과 겹치면 글을 쓰지 않고 알려 줍니다.</p>

  <section class="set-card"><h2>그룹</h2><div class="fc-grid" id="fcGroup"></div></section>
  <section class="set-card"><h2>인물 <button class="btn sm secondary" type="button" id="fcAddM">추가</button></h2><p class="fc-hint">남성 인물은 HL(여주 상대)과 BL의 주인공, 여성 인물은 GL의 주인공이 됩니다. 여성 인물의 "포지션, 소속"에는 소속까지 적어 주세요.</p><div id="fcMembers"></div></section>
  <section class="set-card"><h2>장르와 출발 상황 <button class="btn sm secondary" type="button" id="fcAddT">추가</button></h2>
    <p class="fc-hint">출발 상황은 한 줄에 하나. 요청할 때 상황을 비우면 그 장르의 상황 중 하나로 씁니다.</p><div id="fcTropes"></div></section>
  <section class="set-card"><h2>형식 지시</h2><div id="fcForms"></div></section>
  <section class="set-card"><h2>쓰는 법 (문체)</h2><textarea id="fcStyle" rows="12"></textarea></section>
  <section class="set-card"><h2>지켜야 하는 선</h2><textarea id="fcRules" rows="9"></textarea></section>

  <div class="fc-bar"><button class="btn" type="button" id="fcSave">저장</button><span class="muted small" id="fcMsg"></span><span class="spacer"></span>
    <button class="btn sm ghost" type="button" id="fcReset" style="color:var(--red)">처음 설정으로</button></div>
</main>
<script>
(() => {
  const U = <?= json_encode(rtrim(site_url('fanfic'), '/')) ?>, FORMS = <?= json_encode($forms, JSON_UNESCAPED_UNICODE) ?>;
  let cfg = <?= json_encode($cfg ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const $ = (id) => document.getElementById(id);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const key = (p) => p + Math.random().toString(36).slice(2, 9);
  const inp = (f, label, v, cls = '', type = 'text') => `<div class="${cls}"><label>${label}</label><input class="input" type="${type}" data-f="${f}" value="${esc(v)}"></div>`;
  const ta = (f, label, v, rows) => `<div class="wide"><label>${label}</label><textarea data-f="${f}" rows="${rows}">${esc(v)}</textarea></div>`;
  const member = (k, m, open) => `<details class="fc-item" data-k="${k}"${open ? ' open' : ''}><summary>${esc(m.name || '새 멤버')} <span>${esc(m.age || '')} · ${esc(m.role || '')}</span></summary>
    <div class="fc-grid">${inp('name', '이름', m.name)}<div><label>성별</label><select class="input" data-f="gender"><option value="m"${m.gender === 'f' ? '' : ' selected'}>남</option><option value="f"${m.gender === 'f' ? ' selected' : ''}>여</option></select></div>${inp('age', '나이 (20 이상)', m.age, '', 'number')}${inp('role', '포지션, 소속', m.role)}
    ${ta('char', '성격', m.char, 2)}${ta('voice', '말투', m.voice, 2)}${ta('habit', '버릇', m.habit, 2)}
    <div class="wide"><button class="btn sm ghost" type="button" data-del style="color:var(--red)">이 멤버 삭제</button></div></div></details>`;
  const trope = (k, t, open) => `<details class="fc-item" data-k="${k}"${open ? ' open' : ''}><summary>${esc(t.label || '새 장르')} <span>상황 ${(t.seeds || []).length}개</span></summary>
    <div class="fc-grid">${inp('label', '이름', t.label, 'two')}${ta('guide', '이 장르에서 쓸 것', t.guide, 2)}${ta('seeds', '출발 상황 (한 줄에 하나)', (t.seeds || []).join('\n'), Math.max(4, (t.seeds || []).length + 1))}
    <div class="wide"><button class="btn sm ghost" type="button" data-del style="color:var(--red)">이 장르 삭제</button></div></div></details>`;
  const draw = () => {
    const g = cfg.group || {};
    $('fcGroup').innerHTML = inp('name', '그룹 이름', g.name) + inp('en', '영문 표기', g.en) + inp('agency', '소속사', g.agency) + inp('fandom', '팬덤 이름', g.fandom) + inp('year', '데뷔 연차', g.year, '', 'number');
    $('fcMembers').innerHTML = Object.entries(cfg.members || {}).map(([k, m]) => member(k, m)).join('');
    $('fcTropes').innerHTML = Object.entries(cfg.tropes || {}).map(([k, t]) => trope(k, t)).join('');
    $('fcForms').innerHTML = Object.entries(FORMS).map(([k, label]) => `<label style="display:block;margin:8px 0 4px;font-size:13px;color:var(--label2)">${esc(label)}</label><textarea data-form="${k}" rows="7">${esc((cfg.forms || {})[k] || '')}</textarea>`).join('');
    $('fcStyle').value = cfg.style || ''; $('fcRules').value = cfg.rules || '';
  };
  const read = () => {
    const vals = (el) => Object.fromEntries([...el.querySelectorAll('[data-f]')].map((x) => [x.dataset.f, x.value]));
    const out = { group: vals($('fcGroup')), members: {}, tropes: {}, forms: {}, style: $('fcStyle').value, rules: $('fcRules').value };
    $('fcMembers').querySelectorAll('.fc-item').forEach((el) => { out.members[el.dataset.k] = vals(el); });
    $('fcTropes').querySelectorAll('.fc-item').forEach((el) => { const v = vals(el); out.tropes[el.dataset.k] = { label: v.label, guide: v.guide, seeds: v.seeds.split('\n').map((x) => x.trim()).filter(Boolean) }; });
    document.querySelectorAll('[data-form]').forEach((x) => { out.forms[x.dataset.form] = x.value; });
    return out;
  };
  const send = async (data) => {
    const c = MV.csrf(), b = new FormData();
    for (const [k, v] of Object.entries(data)) b.append(k, v);
    if (c) b.append(c.name, c.hash);
    return (await fetch(U + '/config', { method: 'POST', body: b, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
  };
  const say = (r) => { $('fcMsg').textContent = r.ok ? r.msg : r.error; $('fcMsg').style.color = r.ok ? '' : 'var(--red)'; if (r.ok && r.cfg) { cfg = r.cfg; draw(); } };
  draw();
  $('fcAddM').addEventListener('click', () => { $('fcMembers').insertAdjacentHTML('beforeend', member(key('m'), { age: 24 }, true)); });
  $('fcAddT').addEventListener('click', () => { $('fcTropes').insertAdjacentHTML('beforeend', trope(key('t'), { seeds: [] }, true)); });
  document.addEventListener('click', (e) => { const d = e.target.closest('button[data-del]'); if (d && confirm('삭제할까요? 저장을 눌러야 반영됩니다.')) d.closest('.fc-item').remove(); });
  $('fcSave').addEventListener('click', async () => { try { say(await send({ config: JSON.stringify(read()) })); } catch (err) { say({ ok: false, error: '저장에 실패했습니다: ' + err.message }); } });
  $('fcReset').addEventListener('click', async () => { if (!confirm('그룹, 멤버, 장르, 상황, 문체를 모두 처음 설정으로 되돌릴까요?')) return; try { say(await send({ reset: '1' })); } catch (err) { say({ ok: false, error: err.message }); } });
})();
</script>
<?= $this->endSection() ?>
