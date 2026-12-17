// Tells the page the extension is here, and forwards its "send to X" requests.
// Injected by the manifest at document_start and again by bg.js when a MV Cut tab finishes loading
// (a belt-and-braces for tabs where the manifest injection did not happen); the second run stops here.
// Everything sits in one function: a second run in the same world would otherwise fail on the top-level const before any guard ran.
(() => {
if (window.__mvcutLive) return;
window.__mvcutLive = true;
document.documentElement.dataset.mvcutX = '1';
document.documentElement.dataset.mvcutXMulti = '1';   // send-to-x takes files[] (up to 4 photos)
document.documentElement.dataset.mvcutXVersion = chrome.runtime.getManifest().version;
document.documentElement.dataset.mvcutXReload = '1';   // the page may ask the extension to reload itself from its folder (ext-reload, 1.12.0)
document.documentElement.dataset.mvcutXAvcode = '1';   // 품번 검색: this browser reads missav and avdbs for the page (1.14.0)
document.documentElement.dataset.mvcutXAvactor = '1';   // 배우 관리: one actor from avdbs by name (1.16.0)

// After an extension reload this copy of the script is orphaned (no chrome.runtime.id, chrome.* throws
// "Extension context invalidated"): it stays quiet, the live copy bg.js re-injects answers instead, and a page
// that gets no ack at all tells the user to reload it.
const orphan = () => !(chrome.runtime && chrome.runtime.id);
const ack = (d, ok, error) => window.postMessage({ source: 'mvcut-ext', type: 'send-to-x-ack', ok, error: error || '', req: d.req || '' }, location.origin);

// 게시물 정리: the page asks (start / stop), progress comes back from the X tab through the service worker
chrome.runtime.onMessage.addListener((m) => {
  if (m && m.type === 'x-purge-progress') window.postMessage({ source: 'mvcut-ext', ...m }, location.origin);
});

window.addEventListener('message', (e) => {
  if (e.source !== window || e.origin !== location.origin || orphan()) return;
  const d = e.data;
  if (d && d.source === 'mvcut' && d.type === 'x-purge') {
    try {
      chrome.runtime.sendMessage({ type: 'x-purge', action: d.action === 'stop' ? 'stop' : 'start', job: String(d.job || ''), mode: d.mode,
                                   handle: String(d.handle || ''), kinds: Array.isArray(d.kinds) ? d.kinds.map(String) : ['post', 'reply'],
                                   from: Number(d.from) || 0, to: Number(d.to) || 0, query: String(d.query || '').slice(0, 500) })
        .then((r) => { if (r && !r.ok) window.postMessage({ source: 'mvcut-ext', type: 'x-purge-progress', job: String(d.job || ''), done: true, status: 'error', error: r.error }, location.origin); })
        .catch(() => {});
    } catch (err) {
      window.postMessage({ source: 'mvcut-ext', type: 'x-purge-progress', job: String(d.job || ''), done: true, status: 'error',
                           error: '확장이 새로고침되어 이 페이지와 연결이 끊겼습니다. 페이지를 새로고침하세요.' }, location.origin);
    }
    return;
  }
  if (d && d.source === 'mvcut' && d.type === 'avactor') {   // one actor from avdbs by name (1.16.0)
    const back = (o) => window.postMessage({ source: 'mvcut-ext', type: 'avactor-result', req: String(d.req || ''), ...o }, location.origin);
    try { chrome.runtime.sendMessage({ type: 'avactor', name: String(d.name || '') }).then((r) => back(r || { error: '응답 없음' })).catch((e) => back({ error: String(e.message || e) })); }
    catch (err) { back({ error: '확장이 새로고침되어 연결이 끊겼습니다. 페이지를 새로고침하세요.' }); }
    return;
  }
  if (d && d.source === 'mvcut' && d.type === 'avcode') {
    const back = (o) => window.postMessage({ source: 'mvcut-ext', type: 'avcode-result', req: String(d.req || ''), ...o }, location.origin);
    try {
      chrome.runtime.sendMessage({ type: 'avcode', code: String(d.code || ''), only: String(d.only || '') }).then((r) => {
        const m = (r && r.missav) || { error: '응답 없음' };
        if (m.html) {   // parsed here (the service worker has no DOMParser): title, description, "label: value" rows
          const doc = new DOMParser().parseFromString(m.html, 'text/html');
          const meta = (n) => ((doc.querySelector('meta[property="' + n + '"],meta[name="' + n + '"]') || {}).content || '').trim();
          const info = {};
          doc.querySelectorAll('div.text-secondary').forEach((e) => {
            const x = e.textContent.replace(/\s+/g, ' ').trim().match(/^([^:：]{1,12})[:：]\s*(.+)$/);
            if (x && !(x[1] in info)) info[x[1]] = x[2];
          });
          const title = ((doc.querySelector('h1') || {}).textContent || '').trim() || meta('og:title');
          back({ missav: { url: m.url, title, description: meta('og:description'), info, found: !!(title || Object.keys(info).length) }, avdbs: (r && r.avdbs) || null });
        } else back({ missav: m, avdbs: (r && r.avdbs) || null });
      }).catch((e) => back({ missav: { error: String(e.message || e) }, avdbs: null }));
    } catch (err) { back({ missav: { error: '확장이 새로고침되어 연결이 끊겼습니다. 페이지를 새로고침하세요.' }, avdbs: null }); }
    return;
  }
  if (d && d.source === 'mvcut' && d.type === 'ext-reload') {   // an unpacked extension reads its files again: an update without chrome://extensions
    try { chrome.runtime.sendMessage({ type: 'ext-reload' }).catch(() => {}); } catch (err) { /* orphaned copy */ }
    return;
  }
  if (!d || d.source !== 'mvcut' || d.type !== 'send-to-x' || (typeof d.url !== 'string' && !Array.isArray(d.files))) return;
  try {
    chrome.runtime.sendMessage({
      type: 'send-to-x',
      url: String(d.url || ''),
      note: String(d.note || '').slice(0, 300),
      at: Number(d.at) || 0,   // schedule time (unix): content-x.js sets it in the composer's schedule screen
      filename: String(d.filename || 'video.mp4'),
      mime: String(d.mime || 'application/octet-stream'),
      text: String(d.text || ''),
      // a thread: the posts under the first one (content-x.js adds a post box for each); submit = press "예약하기" too (1.12.0)
      parts: Array.isArray(d.parts) ? d.parts.slice(0, 24).map((p) => String(p || '')).filter((p) => p.trim() !== '') : [],
      submit: d.submit === true,
      files: Array.isArray(d.files) ? d.files.slice(0, 20).filter((f) => f && typeof f.url === 'string')
        .map((f) => ({ url: f.url, filename: String(f.filename || 'file'), mime: String(f.mime || 'application/octet-stream') })) : null,
    }).then((r) => ack(d, !r || r.ok !== false, r && r.error)).catch(() => ack(d, true));   // off for this browser: the page says so
  } catch (err) {
    ack(d, false, '확장이 새로고침되어 이 페이지와 연결이 끊겼습니다. 페이지를 새로고침한 뒤 다시 누르세요.');
  }
});
})();
