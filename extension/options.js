const $ = (id) => document.getElementById(id);

chrome.storage.local.get(['server', 'token'], (s) => {
  $('server').value = s.server || 'https://mvcut.blackout.kr';
  $('token').value = s.token || '';
});

$('save').onclick = async () => {
  const server = $('server').value.trim().replace(/\/+$/, '') || 'https://mvcut.blackout.kr';
  const token = $('token').value.trim();
  if (!/^https?:\/\//.test(server)) { $('msg').textContent = '서버 주소는 http(s)://로 시작해야 합니다.'; return; }
  await chrome.storage.local.set({ server, token });
  $('msg').textContent = '확인 중...';
  try {
    const res = await fetch(server + '/xapi/status', { headers: { Authorization: 'Bearer ' + token } });
    if (res.status === 401) throw new Error('토큰이 올바르지 않습니다.');
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const st = await res.json();
    await chrome.storage.local.set({ status: st });
    if (st.device) await chrome.storage.local.set({ device: st.device });
    $('msg').textContent = '연결됨' + (st.handle ? ': @' + st.handle : ' (서버에서 X 아이디를 먼저 저장하세요)');
    chrome.runtime.sendMessage({ type: 'poll' });
    devices();
  } catch (e) {
    $('msg').textContent = '실패: ' + e.message + (/^http:\/\/localhost/.test(server) || /mvcut\.blackout\.kr/.test(server) ? '' : ' (manifest의 host_permissions에 없는 주소입니다)');
  }
};

$('clear').onclick = async () => {
  await chrome.storage.local.remove(['posts', 'local']);
  $('msg').textContent = '이 브라우저의 기록을 지웠습니다 (서버 기록은 그대로).';
};

// The actions of this browser, and on the main browser those of every browser. Only the main one may change them:
// another browser could otherwise switch itself back on.
const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
async function call(path, body) {
  const s = await chrome.storage.local.get(['server', 'token']);
  const res = await fetch((s.server || 'https://mvcut.blackout.kr').replace(/\/+$/, '') + path, {
    method: body ? 'POST' : 'GET', body: body ? JSON.stringify(body) : undefined,
    headers: { Authorization: 'Bearer ' + (s.token || ''), 'Content-Type': 'application/json', 'X-Ext-Version': chrome.runtime.getManifest().version } });
  const j = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(j.error || 'HTTP ' + res.status);
  return j;
}
function draw(r) {
  $('devNote').textContent = r.main ? '이 브라우저가 메인입니다. 모든 브라우저의 동작을 여기서 켜고 끌 수 있습니다.'
    : '켜고 끄는 것은 메인 브라우저의 이 화면이나 MV Cut > X 관리 > 크롬 확장 연결에서 합니다.';
  $('devices').innerHTML = r.devices.map((d) => `<div class="dev" data-id="${d.id}"><b>${esc(d.name)}</b>${d.id === r.me ? ' (이 브라우저)' : ''}${d.main ? ' · 메인' : ''}
    <span class="muted small">${d.seen ? ' · 마지막 접속 ' + new Date(d.seen * 1000).toLocaleString('ko-KR', { month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : ''}${d.version ? ' · 확장 ' + esc(d.version) : ''}</span>
    ${Object.entries(r.features).map(([k, f]) => `<label class="feat" title="${esc(f.about)}"><input type="checkbox" data-feat="${k}"${d.features[k] ? ' checked' : ''}${r.main ? '' : ' disabled'}> ${esc(f.name)}<span class="muted small"> - ${esc(f.about)}</span></label>`).join('')}</div>`).join('');
  const me = r.devices.find((d) => d.id === r.me);
  if (me) chrome.storage.local.set({ device: me });
}
async function devices() {
  try { draw(await call('/xapi/devices')); } catch (e) { $('devices').textContent = ''; $('devNote').textContent = '동작 목록을 받지 못했습니다: ' + e.message; }
}
$('devices').addEventListener('change', async (e) => {
  const c = e.target.closest('input[data-feat]'); if (!c) return;
  try { draw(await call('/xapi/devices/' + c.closest('.dev').dataset.id, { features: { [c.dataset.feat]: c.checked } })); }
  catch (err) { c.checked = !c.checked; $('devNote').textContent = '저장하지 못했습니다: ' + err.message; }
});
devices();
