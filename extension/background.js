// Opens X's compose modal (not /intent/post: that page rebuilds the composer from its URL
// whenever a sub-screen such as the content warning closes, dropping the edited text and the
// attachment), then hands the text and the file over to the content script.
const pending = new Map();
chrome.runtime.onMessage.addListener((msg, sender, reply) => {
  if (msg && msg.type === 'send-to-x') {
    feat('sendx').then((on) => {
      if (!on) return reply({ ok: false, error: '이 브라우저에서는 Send to X를 꺼 두었습니다 (MV Cut > 설정 > 크롬 확장 연결).' });
      chrome.tabs.create({ url: 'https://x.com/compose/post' }, (tab) => {
      const files = Array.isArray(msg.files) ? msg.files : (msg.url ? [{ url: msg.url, filename: msg.filename, mime: msg.mime }] : []);
      pending.set(tab.id, { files, text: String(msg.text || ''), note: String(msg.note || ''), at: Number(msg.at) || 0,
                            parts: Array.isArray(msg.parts) ? msg.parts : [], submit: msg.submit === true });
        reply({ ok: true });
      });
    });
    return true;
  }
  if (msg && msg.type === 'ext-reload') {   // asked by a MV Cut page (content-mvcut.js): the files on disk are newer than what is loaded
    reply({ ok: true });
    setTimeout(() => chrome.runtime.reload(), 300);
    return true;
  }
  if (msg && msg.type === 'x-done') {   // content-x.js scheduled the post itself (submit): its tab is done
    const id = sender.tab && sender.tab.id;
    if (id != null) setTimeout(() => chrome.tabs.remove(id).catch(() => {}), 2500);
    reply({ ok: true });
    return true;
  }
  if (msg && msg.type === 'x-ready') {
    const id = sender.tab && sender.tab.id;
    const job = id != null ? pending.get(id) : null;
    if (job) pending.delete(id);
    reply(job || null);
    return true;
  }
  // 품번 검색 (MV Cut /avcode): this browser reads the two sites the server cannot (missav: blocked on the server's line;
  // avdbs: its search answers only to a browser that has been on the site). One request each per search, with the
  // browser's own cookies; a check page from either site is reported as it is, not worked around.
  // avdbs' page of one actor: {name, idx, ja, en, img}. img: a data: address, '' when the page shows none, absent when the page could not be read
  const avActor = async (name, idx) => {
    const p = { name: name, idx: idx, ja: '', en: '', img: '' };   // img '': looked, none there
    try {
      const a = await (await fetch('https://www.avdbs.com/menu/actor.php?actor_idx=' + idx, { credentials: 'include' })).text();
      // the heading reads "한글 / 日本語 / English"
      const esc = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      // the English part is not always there. The page's <title> reads "한글 / (a line about the actor) | AVDBS" and comes
      // first: only a match whose second part is written in Japanese is the heading (1.16.1)
      const h = [...a.matchAll(new RegExp('>\\s*' + esc + '\\s*/\\s*([^/<]+?)\\s*(?:/\\s*([^<]+?)\\s*)?<', 'g'))]
        .find((m) => /[\u3040-\u30ff\u4e00-\u9fff]/.test(m[1]) && !/[\uac00-\ud7a3|]/.test(m[1]));
      if (h) { p.ja = h[1].trim(); p.en = /^[\x20-\x7e]*$/.test(h[2] || '') ? (h[2] || '').trim() : ''; }
      if (!p.ja) {   // the page's own data block: "alternateName": [ "篠田ゆう", "Yu Shinoda" ]
        const alt = [...((a.match(/"alternateName"\s*:\s*\[([^\]]*)\]/) || [])[1] || '').matchAll(/"([^"]+)"/g)].map((m) => m[1].trim());
        p.ja = alt.find((x) => /[\u3040-\u30ff\u4e00-\u9fff]/.test(x)) || '';
        if (!p.en) p.en = alt.find((x) => /^[\x20-\x7e]+$/.test(x)) || '';
      }
      p.ja = p.ja.replace(/\s*[（(].*$/, '');   // "晶エリー（新井エリー、大沢佑香）": the other names are not part of it
      p.en = p.en.replace(/\s*\(.*$/, '');
      const og = (a.match(/<meta[^>]+property=["']og:image["'][^>]+content=["']([^"']+)/) || [])[1] || '';
      if (/^https:\/\/[a-z0-9]+\.avdbs\.com\/actor\//.test(og)) {
        const r = await fetch(og);
        const type = (r.headers.get('content-type') || '').split(';')[0];
        const b = r.ok && type.startsWith('image/') ? new Uint8Array(await r.arrayBuffer()) : null;
        if (b && b.length < 3000000) {
          let bin = '';
          for (let i = 0; i < b.length; i += 0x8000) bin += String.fromCharCode.apply(null, b.subarray(i, i + 0x8000));
          p.img = 'data:' + type + ';base64,' + btoa(bin);
        }
      }
    } catch (e) { delete p.img; }   // the page could not be read: nothing is known about the photo
    return p;
  };
  // 배우 관리 (MV Cut /avcode, 1.16.0): one actor by the Korean name - avdbs' search, the actor whose name is exactly that, then its page
  if (msg && msg.type === 'avactor') {
    const name = String(msg.name || '').trim();
    (async () => {
      const AV = 'https://www.avdbs.com', kw = encodeURIComponent(name), opt = { credentials: 'include' };
      let j = null;
      try { j = JSON.parse(await (await fetch(AV + '/w2017/api/iux_kwd_srch_log2.php?op=srch&kwd=' + kw, opt)).text()); } catch (e) { /* the check page, not JSON */ }
      if (!j || !(j.cd > 0) || !j.seq) return { error: 'avdbs 검색 번호를 받지 못함 (크롬에서 avdbs.com을 한 번 연 뒤 다시)' };
      await (await fetch(AV + '/menu/search.php?kwd=' + kw + '&seq=' + j.seq, opt)).text();
      const h = await (await fetch(AV + '/w2017/page/search/search_actor.php?kwd=' + kw + '&seq=' + j.seq, { ...opt, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).text();
      // the Korean name's own line (<p class="k_name">); the part that matched the search is wrapped in a <span>, so tags come off first
      const plain = (t) => t.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
      // a Japanese name (1.21.0): in the line under it, "Eri Akira (Yuka Osawa)(晶エリー（新井エリー、大沢佑香）)"; the main name first, then the others
      if (/[\u3040-\u30ff\u4e00-\u9fff]/.test(name)) {
        const list = [...h.matchAll(/class=["']k_name["'][^>]*>\s*<a[^>]*actor_idx=(\d+)[^>]*>([\s\S]*?)<\/a>[\s\S]*?class=["']e_name[^>]*>([\s\S]*?)<\/a>/g)]
          .map((m) => ({ idx: m[1], ko: plain(m[2]), ja: (plain(m[3]).match(/\(([^()]*[\u3040-\u30ff\u4e00-\u9fff][^()]*)\)$/) || [])[1] || '' }))
          .map((x) => ({ ...x, all: x.ja.split(/[（）、,\/]/).map((t) => t.trim()).filter(Boolean) }));
        const x = list.find((x) => x.all[0] === name) || list.find((x) => x.all.includes(name));
        if (!x) return { error: 'avdbs에 "' + name + '" 이름의 배우 없음' };
        return { person: await avActor(x.ko, x.idx) };
      }
      const hit = [...h.matchAll(/class=["']k_name["'][^>]*>\s*<a[^>]*actor_idx=(\d+)[^>]*>([\s\S]*?)<\/a>/g)]
        .map((m) => [m[0], m[1], m[2].replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim()]).find((m) => m[2] === name);
      if (!hit) return { error: 'avdbs에 "' + name + '" 이름의 배우 없음' };
      return { person: await avActor(name, hit[1]) };
    })().then(reply, (e) => reply({ error: String((e && e.message) || e) }));
    return true;
  }
  if (msg && msg.type === 'avcode') {
    const code = String(msg.code || '').toUpperCase().replace(/[^A-Z0-9-]/g, '');
    const missav = async () => {
      const r = await fetch('https://missav123.com/dm285/ja/' + code.toLowerCase(), { credentials: 'include' });   // /ja/: the Japanese page wherever the browser is
      const html = await r.text();
      if (!r.ok) return { error: 'HTTP ' + r.status + (/Just a moment|cf-chl|challenge-platform/.test(html) ? ' (확인 화면: 크롬에서 missav를 한 번 연 뒤 다시 검색)' : '') };
      return { url: r.url, html: html.slice(0, 800000) };
    };
    // r18.dev: the server gets Cloudflare's check page since 2026-12-26. Asked for here only when the server could not
    // read it (msg.r18). Seen the same day: this request gets the check page too (a tab opened by hand does not);
    // it is reported as it is, not worked around.
    const r18 = async () => {
      const get = async (u) => {
        const r = await fetch(u, { credentials: 'include' });
        const t = await r.text();
        if (!r.ok) return { error: 'HTTP ' + r.status + (/Just a moment|cf-chl|challenge-platform/.test(t) ? ' (r18.dev가 확인 화면을 보냄: 이 브라우저의 요청도 받지 않음)' : '') };
        try { return JSON.parse(t); } catch (e) { return { error: 'r18.dev가 JSON이 아닌 답을 줌' }; }
      };
      let d = await get('https://r18.dev/videos/vod/movies/detail/-/dvd_id=' + encodeURIComponent(code) + '/json');
      if (d.error || !d.content_id) return d;
      const c = await get('https://r18.dev/videos/vod/movies/detail/-/combined=' + encodeURIComponent(d.content_id) + '/json');
      return c.error ? d : Object.assign(d, c);
    };
    const avdbs = async () => {
      const AV = 'https://www.avdbs.com', kw = encodeURIComponent(code.replace(/-/g, '').toLowerCase());   // "SONE-720" finds nothing there, "sone720" does
      const opt = { credentials: 'include' };
      let j = null;
      try { j = JSON.parse(await (await fetch(AV + '/w2017/api/iux_kwd_srch_log2.php?op=srch&kwd=' + kw, opt)).text()); } catch (e) { /* the check page, not JSON */ }
      if (!j || !(j.cd > 0) || !j.seq) return { error: 'avdbs 검색 번호를 받지 못함 (크롬에서 avdbs.com을 한 번 연 뒤 다시 검색)' };
      const search = AV + '/menu/search.php?kwd=' + kw + '&seq=' + j.seq;   // what the site's search button opens
      await (await fetch(search, opt)).text();   // the result list is empty unless the search page was opened first
      const h = await (await fetch(AV + '/w2017/page/search/search_dvd.php?kwd=' + kw + '&seq=' + j.seq, { ...opt, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).text();
      const hits = [...h.matchAll(/dvd_idx\D{1,3}(\d+)/g)];
      if (!hits.length) return { error: '검색 결과 없음', search };
      const mine = hits.find((m) => h.slice(m.index, m.index + 1500).toUpperCase().includes(code)) || hits[0];
      const url = AV + '/menu/dvd.php?dvd_idx=' + mine[1];
      // the work's page: the names under "출연" (<a class='cast ...'>#이름</a>), as avdbs writes them in Korean
      let cast = [];
      const info = {};   // the page's own rows: 출시, 제작사, 레이블, 시리즈, 감독, 재생시간 (1.16.2: they fill what r18.dev and missav lack)
      const people = [];   // each of them from its own page: the name in Japanese and English, the profile photo (1.15.0)
      try {
        const d = await (await fetch(url, opt)).text();
        const links = [...d.matchAll(/<a class=['"]cast[^'"]*['"][^>]*>\s*#?([^<]+)<\/a>/g)].map((m) => ({ name: m[1].trim(), idx: (m[0].match(/actor_idx=(\d+)/) || [])[1] || '' })).filter((c) => c.name);
        cast = [...new Set(links.map((c) => c.name))];
        for (const m of d.matchAll(/<p>\s*<span>([^<:]{1,10}):<\/span>([\s\S]{0,300}?)<\/p>/g)) {
          const v = m[2].replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim().replace(/^#/, '');
          if (v && m[1].trim() !== '출연') info[m[1].trim()] = v;
        }
        for (const c of links.filter((c, i) => c.idx && links.findIndex((x) => x.name === c.name) === i).slice(0, 8)) people.push(await avActor(c.name, c.idx));
      } catch (e) { /* the address is still good */ }
      return { url, search, cast, info, people, count: new Set(hits.map((m) => m[1])).size };
    };
    const safe = (f) => f().catch((e) => ({ error: String((e && e.message) || e) }));
    // only: 'avdbs' (the cast alone, 1.14.2), 'r18' (r18.dev alone, for a record kept with its refusal, 1.20.0)
    Promise.all([msg.only && msg.only !== 'missav' ? null : safe(missav), msg.only === 'r18' || msg.only === 'missav' ? null : safe(avdbs), msg.r18 ? safe(r18) : null]).then(([m, a, r]) => reply({ ok: true, missav: m, avdbs: a, r18: r }));
    return true;
  }
  // fallback path: some pages block the content script's own fetch
  if (msg && msg.type === 'fetch-file') {
    fetch(msg.url)
      .then((r) => (r.ok ? r.arrayBuffer() : Promise.reject(new Error('HTTP ' + r.status))))
      .then((buf) => {
        let s = '';
        const b = new Uint8Array(buf);
        for (let i = 0; i < b.length; i += 0x8000) s += String.fromCharCode.apply(null, b.subarray(i, i + 0x8000));
        reply({ ok: true, b64: btoa(s) });
      })
      .catch((e) => reply({ ok: false, error: e.message }));
    return true;
  }
});

chrome.tabs.onRemoved.addListener((id) => { pending.delete(id); });
