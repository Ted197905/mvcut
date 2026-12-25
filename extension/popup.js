// The popup: is this browser's key accepted, and which actions are on for it.
const $ = (id) => document.getElementById(id);
const NAMES = { sendx: 'Send to X', save: 'SAVE 버튼' };

async function render() {
  const s = await chrome.storage.local.get(['token', 'device', 'lastSync', 'lastError', 'server']);
  $('ver').textContent = 'v' + chrome.runtime.getManifest().version;
  $('setup').hidden = !!s.token; $('main').hidden = !s.token;
  if (!s.token) return;
  $('conn').className = 'badge ' + (s.lastError ? 'bad' : 'ok');
  $('conn').textContent = s.lastError ? '실패' : '연결됨';
  const f = (s.device && s.device.features) || {};
  $('feats').textContent = s.lastError ? s.lastError
    : (s.device ? s.device.name + ' · ' : '') + Object.keys(NAMES).map((k) => NAMES[k] + (f[k] === false ? ' 꺼짐' : ' 켜짐')).join(' · ');
  $('sync').textContent = s.lastSync ? '확인 ' + new Date(s.lastSync).toTimeString().slice(0, 5) : '';
}

const server = async () => ((await chrome.storage.local.get(['server'])).server || 'https://mvcut.blackout.kr').replace(/\/+$/, '');
$('openOptions').onclick = () => chrome.runtime.openOptionsPage();
$('opts').onclick = (e) => { e.preventDefault(); chrome.runtime.openOptionsPage(); };
$('dash').onclick = async (e) => { e.preventDefault(); chrome.tabs.create({ url: await server() + '/library' }); };
$('refresh').onclick = (e) => { e.preventDefault(); chrome.runtime.sendMessage({ type: 'poll' }, render); };
render();
