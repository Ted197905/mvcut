// Service worker part for the server connection: the key and the actions switched on for this browser (asked every
// 5 minutes), and the SAVE button's requests. The X account watch (posts, checks, badge, alerts) is gone since 1.18.0.
const DEFAULT_SERVER = 'https://mvcut.blackout.kr';

const get = (keys) => new Promise((r) => chrome.storage.local.get(keys, r));
const set = (obj) => new Promise((r) => chrome.storage.local.set(obj, r));

async function settings() {
  const s = await get(['server', 'token']);
  return { server: (s.server || DEFAULT_SERVER).replace(/\/+$/, ''), token: (s.token || '') };
}

async function api(path, opts = {}) {
  const { server, token } = await settings();
  if (!token) throw new Error('no token');
  const res = await fetch(server + path, Object.assign({}, opts, {
    headers: Object.assign({ Authorization: 'Bearer ' + token, 'Content-Type': 'application/json', 'X-Ext-Version': chrome.runtime.getManifest().version }, opts.headers || {})
  }));
  if (res.status === 401) throw new Error('토큰이 올바르지 않습니다');
  if (res.status === 403) { const j = await res.json().catch(() => ({})); throw new Error(j.error || 'HTTP 403'); }
  if (!res.ok) throw new Error('HTTP ' + res.status);
  return res.json();
}

// The actions of this browser (MV Cut > 설정 > 크롬 확장 연결, or the main browser's options page): the server sends
// them with every status (status.device.features). Until one has arrived, and with an older server, everything is on.
async function feat(key) {
  const { device } = await get(['device']);
  return !(device && device.features && device.features[key] === false);
}

async function poll() {
  try {
    const st = await api('/xapi/status');
    await set({ status: st, lastSync: Date.now(), lastError: '' });
    if (st.device) await set({ device: st.device });
  } catch (e) {
    await set({ lastError: String(e.message || e) });
  }
}

chrome.runtime.onMessage.addListener((msg, _sender, reply) => {
  // SAVE button on a post page: MV Cut downloads the link into the library
  if (msg && msg.type === 'save-post') {
    feat('save').then((on) => { if (!on) throw new Error('이 브라우저에서는 SAVE를 꺼 두었습니다.'); return api('/xapi/import', { method: 'POST', body: JSON.stringify({ url: msg.url, title: msg.title || '', images: msg.images || [], video: !!msg.video, text: msg.text || '' }) }); })
      .then((j) => reply(j)).catch((e) => reply({ ok: false, error: e.message }));
    return true;
  }
  if (msg && msg.type === 'save-status') {
    api('/xapi/jobs/' + encodeURIComponent(msg.job)).then((j) => reply(Object.assign({ ok: true }, j)))
      .catch((e) => reply({ ok: false, error: e.message }));
    return true;
  }
  if (msg && msg.type === 'poll') { poll().then(() => reply({ ok: true })); return true; }
  return false;
});

// After an install, update or reload, x.com tabs that were already open keep a dead copy of
// the content script that can no longer reach this worker; give them a live one.
async function injectOpenTabs() {
  for (const t of await chrome.tabs.query({ url: ['https://www.tiktok.com/*', 'https://www.youtube.com/*', 'https://www.instagram.com/*'] })) {
    try { await chrome.scripting.executeScript({ target: { tabId: t.id }, files: ['content-save.js'] }); } catch (e) { /* ignore */ }
  }
  for (const t of await chrome.tabs.query({ url: ['https://x.com/*', 'https://twitter.com/*'] })) {
    try { await chrome.scripting.executeScript({ target: { tabId: t.id }, files: ['content-save-x.js'] }); } catch (e) { /* ignore */ }
  }
  for (const t of await chrome.tabs.query({ url: ['https://www.threads.com/*', 'https://www.threads.net/*'] })) {
    try { await chrome.scripting.executeScript({ target: { tabId: t.id }, files: ['content-save-threads.js'] }); } catch (e) { /* ignore */ }
  }
  for (const t of await chrome.tabs.query({ url: ['https://www.facebook.com/*'] })) {
    try { await chrome.scripting.executeScript({ target: { tabId: t.id }, files: ['content-save-fb.js'] }); } catch (e) { /* ignore */ }
  }
  // MV Cut pages: Send to X goes through content-mvcut.js; the orphaned copy stays silent (2026-11-02)
  for (const t of await chrome.tabs.query({ url: ['https://mvcut.blackout.kr/*'] })) {
    try { await chrome.scripting.executeScript({ target: { tabId: t.id }, files: ['content-mvcut.js'] }); } catch (e) { /* ignore */ }
  }
}

// A MV Cut page that finished loading without the manifest's content-mvcut.js (seen 2026-11-05: "확장이 필요합니다"
// on every other post until the extension was reloaded) gets it injected here; a copy already running steps aside.
chrome.tabs.onUpdated.addListener((tabId, info, tab) => {
  if (info.status !== 'complete' || !tab.url || !tab.url.startsWith('https://mvcut.blackout.kr/')) return;
  chrome.scripting.executeScript({ target: { tabId }, files: ['content-mvcut.js'] }).catch(() => {});
});

chrome.runtime.onInstalled.addListener(() => {
  injectOpenTabs();
  chrome.alarms.create('poll', { periodInMinutes: 5 });
  // left by versions before 1.18.0: the alarms, the badge and what was kept about the X account
  for (const a of ['badge', 'sched', 'queue']) chrome.alarms.clear(a);
  chrome.action.setBadgeText({ text: '' });
  chrome.storage.local.remove(['posts', 'local', 'notified', 'viewer', 'queued', 'purges', 'schedQid', 'schedAt']);
  poll();
});
chrome.runtime.onStartup.addListener(() => { poll(); });
chrome.alarms.onAlarm.addListener((a) => { if (a.name === 'poll') poll(); });
