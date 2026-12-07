/* MV Cut editor: timeline (split/trim/delete), screen crop & masks, output & job submission. */
(function () {
  'use strict';
  const D = window.EDITOR_DATA;
  const $ = (id) => document.getElementById(id);
  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const escHtml = (v) => String(v).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const FPS = D.fps > 0 ? D.fps : 30;
  const FRAME = 1 / FPS;
  let DUR = D.duration;   // length of the sequence (the clips of the top track end to end); reflow() keeps it
  const MIN_SEG = Math.max(FRAME, 0.04);
  const snapFrame = (t) => clamp(Math.round(t * FPS) / FPS, 0, DUR);
  const MAX_LAYERS = 5;
  // clip transitions (ffmpeg xfade names, EditParams::TRANSITIONS) and layer effects (EditParams::EFFECTS)
  const TRANSITIONS = { fade: '디졸브', fadeblack: '블랙', fadewhite: '화이트 플래시', slideleft: '왼쪽 밀기', slideright: '오른쪽 밀기',
    slideup: '위로 밀기', slidedown: '아래로 밀기', wipeleft: '왼쪽 닦기', wiperight: '오른쪽 닦기', circleopen: '원형 열기',
    circleclose: '원형 닫기', zoomin: '줌 인', hblur: '블러', pixelize: '픽셀' };
  const EFFECTS = { shake: '흔들림', zoomin: '줌 인', zoomout: '줌 아웃', pulse: '비트 줌', flash: '화이트 플래시', blackin: '블랙 인',
    blackout: '블랙 아웃', bw: '흑백', sepia: '빈티지', invert: '반전', blur: '블러', glitch: '글리치', vhs: 'VHS', vignette: '비네팅' };

  /* ---------- timecode ---------- */
  function tc(t, withFrames = true) {
    t = Math.max(0, t || 0);
    const totalFrames = Math.round(t * FPS);
    const f = totalFrames % Math.round(FPS);
    const s = Math.floor(totalFrames / FPS);
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    const p = (n, w = 2) => String(n).padStart(w, '0');
    return `${p(h)}:${p(m)}:${p(sec)}` + (withFrames ? `:${p(f)}` : '');
  }
  function parseTc(str) {
    str = String(str || '').trim();
    if (!str) return null;
    if (/^\d+(\.\d+)?$/.test(str)) return parseFloat(str);
    const m = str.match(/^(?:(\d+):)?(?:(\d+):)?(\d+)(?:[:.](\d+))?$/);
    if (!m) return null;
    const parts = [m[1], m[2], m[3]].filter(v => v !== undefined).map(Number);
    let sec = 0;
    if (parts.length === 3) sec = parts[0] * 3600 + parts[1] * 60 + parts[2];
    else if (parts.length === 2) sec = parts[0] * 60 + parts[1];
    else sec = parts[0];
    if (m[4] !== undefined) {
      const sepIsDot = str.lastIndexOf('.') > str.lastIndexOf(':');
      sec += sepIsDot ? parseFloat('0.' + m[4]) : Number(m[4]) / FPS;
    }
    return sec;
  }

  /* ---------- state ---------- */
  const state = {
    // the top track: clips in play order. m = library video, s/e = in/out in that video, start/end = place in the
    // sequence (reflow). The bin below holds clips that are loaded or parked but not in the result.
    segments: [{ m: D.id, s: 0, e: D.duration, start: 0, end: D.duration, removed: false }],
    bin: [],
    selected: 0,
    markIn: null, markOut: null,
    transform: { rotate: 0, flipH: false, flipV: false },   // applied before everything else
    crop: null,               // {x,y,w,h} in rotated-source px, null = off
    cropAR: 'free',
    masks: [],                // {x,y,w,h,style}
    selectedMask: -1,
    watermark: null,          // {text,font,size,color,opacity,x,y,anchor,style}
    speed: 1, keepAudio: true,
    enhance: { sharpen: 'off', denoise: true },
    smooth: 'off',
    restore: { mode: 'off', model: 'general' },
    expand: { w: 1, h: 1 },
    erase: { quality: 'normal' },
    facetrack: null,          // {x,y,at,aspect,zoom,smooth,edge}, x/y in rotated-source px
    subtitles: [],            // layers (1..MAX_LAYERS): {template,font,size,color,anchor,x,y,cues:[]}; a cue is text or {kind:'fx'}
    subLayer: 0,
    subCue: -1,
    output: { format: 'mp4', audio: 'auto', height: 0, quality: 'high', bgm: 0 },
  };
  // the videos clips can come from: this one, and the ones brought in from the library (D.pool on a reopened edit)
  const pool = new Map();
  pool.set(D.id, { id: D.id, title: D.title || '', duration: D.duration, hasAudio: D.hasAudio, playUrl: null, stripUrl: D.stripUrl });
  (D.pool || []).forEach((m) => pool.set(m.id, m));
  const mediaDur = (m) => (pool.get(m) || {}).duration || 0;
  // a clip's transition (tr: {t, d}) overlaps it with the clip before by td seconds: at most half of either
  // clip, never on the first one (EditParams::normalize uses the same rule)
  function reflow() {
    let t = 0;
    state.segments.forEach((c, i) => {
      const len = c.e - c.s;
      let d = 0;
      if (i > 0 && c.tr && c.tr.t) {
        const p = state.segments[i - 1];
        d = Math.round(Math.min(clamp(c.tr.d || 0.5, 0.1, 2), 0.5 * Math.min(len, p.e - p.s)) * 1000) / 1000;
        if (d < 0.05) d = 0;
      }
      c.td = d; c.start = t - d; t = c.start + len; c.end = t; c.removed = false;
    });
    DUR = Math.max(MIN_SEG, t);
    state.selected = clamp(state.selected, 0, state.segments.length - 1);
    if (state.markIn !== null) state.markIn = Math.min(state.markIn, DUR);
    if (state.markOut !== null) state.markOut = Math.min(state.markOut, DUR);
    const tot = document.getElementById('tcTotal'); if (tot) tot.textContent = '/ ' + tc(DUR);
  }
  const undoStack = [], redoStack = [];
  function snapshot() { return JSON.stringify({ segments: state.segments, bin: state.bin, crop: state.crop, masks: state.masks, speed: state.speed, watermark: state.watermark, subtitles: state.subtitles, transform: state.transform, facetrack: state.facetrack }); }
  function commit() { undoStack.push(snapshot()); if (undoStack.length > 100) undoStack.shift(); redoStack.length = 0; updateUndoButtons(); }
  function restore(json) { const s = JSON.parse(json); pause(); state.segments = s.segments; state.bin = s.bin || []; reflow(); playhead = Math.min(playhead, DUR); state.crop = s.crop; state.masks = s.masks; state.speed = s.speed; state.watermark = s.watermark; if (s.transform) state.transform = s.transform; if (s.subtitles) { state.subtitles = s.subtitles; state.subLayer = clamp(state.subLayer, 0, state.subtitles.length - 1); state.subCue = -1; } state.facetrack = s.facetrack || null; syncFace(); state.selected = clamp(state.selected, 0, state.segments.length - 1); state.selectedMask = -1; layoutTimeline(); renderAll(); seek(playhead); }
  function undo() { if (!undoStack.length) return; redoStack.push(snapshot()); restore(undoStack.pop()); updateUndoButtons(); }
  function redo() { if (!redoStack.length) return; undoStack.push(snapshot()); restore(redoStack.pop()); updateUndoButtons(); }
  function updateUndoButtons() { $('btnUndo').disabled = !undoStack.length; $('btnRedo').disabled = !redoStack.length; }

  // restore previous params (re-edit)
  if (D.params && D.params.output && ! D.params.keep) state.output = Object.assign({ audio: 'auto', bgm: 0 }, D.params.output);
  const known = (c) => c && pool.has(c.m) && c.e - c.s >= MIN_SEG;
  const clipOf = (c) => Object.assign({ m: c.m, s: Math.max(0, +c.s), e: Math.min(mediaDur(c.m), +c.e) }, c.tr && TRANSITIONS[c.tr.t] ? { tr: { t: c.tr.t, d: +c.tr.d || 0.5 } } : {});
  if (D.params && (D.params.clips || D.params.keep)) {
    if (D.params.clips) {
      state.segments = D.params.clips.filter(known).map(clipOf);
      state.bin = (D.params.bin || []).filter(known).map(clipOf);
      if (D.params.subtitles) state.subtitles = D.params.subtitles.filter(Boolean).slice(0, MAX_LAYERS);
    } else {
      // an edit saved before clips existed: kept ranges of this video in order, the cut-out ranges go to the bin,
      // and the subtitle times move from the video's clock to the sequence's
      const keep = D.params.keep, bin = []; let cur = 0;
      keep.forEach(([a, b]) => { if (a > cur + 0.001) bin.push({ m: D.id, s: cur, e: a }); cur = b; });
      if (cur < D.duration - 0.001) bin.push({ m: D.id, s: cur, e: D.duration });
      state.segments = keep.map(([a, b]) => ({ m: D.id, s: a, e: b }));
      state.bin = bin;
      const pos = (t) => { let o = 0; for (const [a, b] of keep) { if (t <= a) return o; if (t < b) return o + (t - a); o += b - a; } return o; };
      if (D.params.subtitles) state.subtitles = D.params.subtitles.filter(Boolean).slice(0, MAX_LAYERS).map((sub) => {
        sub.cues = (sub.cues || []).map((c) => Object.assign({}, c, { start: +pos(c.start).toFixed(3), end: +pos(c.end).toFixed(3) })).filter((c) => c.end - c.start >= 0.05);
        return sub;
      });
    }
    if (!state.segments.length) state.segments = [{ m: D.id, s: 0, e: D.duration }];
    reflow();
    state.crop = D.params.crop || null;
    state.masks = D.params.masks || [];
    state.speed = D.params.speed || 1;
    state.watermark = D.params.watermark || null;
    state.keepAudio = D.params.keepAudio !== false;
    if (D.params.output) state.output = Object.assign({ audio: 'auto', bgm: 0 }, D.params.output);
    if (D.params.transform) state.transform = Object.assign({ rotate: 0, flipH: false, flipV: false }, D.params.transform);
    if (D.params.facetrack) state.facetrack = D.params.facetrack;
    if (D.params.cropAR) state.cropAR = D.params.cropAR;
    if (D.params.enhance) state.enhance = Object.assign(state.enhance, D.params.enhance);
    if (D.params.smooth) state.smooth = D.params.smooth;
    if (D.params.restore) state.restore = Object.assign(state.restore, D.params.restore);
    if (D.params.expand) state.expand = Object.assign(state.expand, D.params.expand);
    if (D.params.erase) state.erase = Object.assign(state.erase, D.params.erase);
  }

  /* ---------- clip ops ---------- */
  function segAt(t) { for (let i = 0; i < state.segments.length; i++) { const s = state.segments[i]; if (t >= s.start && t < s.end) return i; } return state.segments.length - 1; }
  const cutAt = (c, t) => [Object.assign({ m: c.m, s: c.s, e: c.s + (t - c.start) }, c.tr ? { tr: c.tr } : {}), { m: c.m, s: c.s + (t - c.start), e: c.e }];   // t on the sequence clock
  function changed(sel) { reflow(); if (sel !== undefined) state.selected = clamp(sel, 0, state.segments.length - 1); playhead = Math.min(playhead, DUR); layoutTimeline(); renderAll(); seek(playhead); }
  function split(t) {
    t = snapFrame(t);
    const i = segAt(t); const s = state.segments[i];
    if (t - s.start < MIN_SEG || s.end - t < MIN_SEG) return false;
    pause(); commit();
    state.segments.splice(i, 1, ...cutAt(s, t));
    changed(i + 1); return true;
  }
  // "delete" parks the clip in the bin below: nothing is lost, it can be dragged back up
  function toggleSeg(i) {
    if (i < 0 || i >= state.segments.length) return;
    if (state.segments.length === 1) { flash('마지막 남은 클립은 내릴 수 없습니다.'); return; }
    pause(); commit();
    const [c] = state.segments.splice(i, 1);
    state.bin.push({ m: c.m, s: c.s, e: c.e });
    changed(Math.min(i, state.segments.length - 1));
  }
  const joined = (a, b) => a.m === b.m && Math.abs(a.e - b.s) < 0.002;   // two pieces of one cut, still in order
  function mergeBoundary(i) { // merge clips i and i+1 when they are the two sides of a cut
    if (i < 0 || i + 1 >= state.segments.length) return;
    const a = state.segments[i], b = state.segments[i + 1];
    if (!joined(a, b)) { flash('같은 영상에서 이어지는 클립만 합칠 수 있습니다.'); return; }
    pause(); commit();
    state.segments.splice(i, 2, Object.assign({ m: a.m, s: a.s, e: b.e }, a.tr ? { tr: a.tr } : {}));
    changed(i);
  }
  // one edge of clip i dragged by `d` seconds from where the drag began (o = the clip then): the front edge moves
  // the in point, the back edge the out point; the clips after it follow (ripple)
  function trimClip(i, side, d, o, live) {
    const c = state.segments[i]; if (!c) return;
    const snap = (v) => Math.round(v * FPS) / FPS;
    if (side === 'l') c.s = clamp(snap(o.s + d), 0, c.e - MIN_SEG);
    else c.e = clamp(snap(o.e + d), c.s + MIN_SEG, mediaDur(c.m));
    reflow();
    if (live) renderSegments(); else { layoutTimeline(); renderAll(); }
  }
  function applyMarks(mode) { // 'keep' or 'cut'
    if (state.markIn === null || state.markOut === null || state.markOut - state.markIn < MIN_SEG) { flash('In / Out 마크를 먼저 지정하세요.'); return; }
    pause(); commit();
    const a = snapFrame(state.markIn), b = snapFrame(state.markOut);
    const doSplit = (t) => { const i = segAt(t); const s = state.segments[i]; if (t - s.start >= MIN_SEG && s.end - t >= MIN_SEG) { state.segments.splice(i, 1, ...cutAt(s, t)); reflow(); } };
    doSplit(a); doSplit(b);
    const inside = (s) => s.start >= a - 0.0005 && s.end <= b + 0.0005;
    const stay = state.segments.filter((s) => (mode === 'keep') === inside(s));
    if (stay.length && stay.length < state.segments.length) {
      state.segments.filter((s) => !stay.includes(s)).forEach((c) => state.bin.push({ m: c.m, s: c.s, e: c.e }));
      state.segments = stay;
    }
    state.markIn = state.markOut = null;
    changed(0);
  }
  // bin <-> track. `at` is the place among the clips (0 = before the first)
  function liftClip(bi, at) {
    const c = state.bin[bi]; if (!c) return;
    pause(); commit();
    state.bin.splice(bi, 1);
    at = clamp(at, 0, state.segments.length);
    state.segments.splice(at, 0, { m: c.m, s: c.s, e: c.e });
    changed(at); seek(state.segments[at].start);
  }
  function moveClip(i, at) {   // reorder on the track; `at` counted before the clip is taken out
    if (at === i || at === i + 1) return;
    pause(); commit();
    const [c] = state.segments.splice(i, 1);
    const to = at > i ? at - 1 : at;
    state.segments.splice(to, 0, c);
    changed(to); seek(state.segments[to].start);
  }
  function liftAtPlayhead(bi) {   // double click in the bin: into the track at the playhead, cutting the clip there
    const i = segAt(playhead), s = state.segments[i];
    const mid = playhead - s.start >= MIN_SEG && s.end - playhead >= MIN_SEG;
    const c = state.bin[bi]; if (!c) return;
    pause(); commit();
    state.bin.splice(bi, 1);
    const at = mid ? i + 1 : (playhead - s.start < MIN_SEG ? i : i + 1);
    if (mid) state.segments.splice(i, 1, ...cutAt(s, playhead));
    state.segments.splice(at, 0, { m: c.m, s: c.s, e: c.e });
    changed(at); seek(state.segments[at].start);
  }
  function dropBin(bi) { if (!state.bin[bi]) return; commit(); state.bin.splice(bi, 1); renderBin(); }
  function clipList(list, top) { return list.map((c) => Object.assign({ m: c.m, s: round3(c.s), e: round3(c.e) }, top && c.td > 0 && c.tr ? { tr: { t: c.tr.t, d: c.td } } : {})); }
  const round3 = (v) => Math.round(v * 1000) / 1000;
  function outputDuration() { return DUR / state.speed; }

  /* ---------- video / playhead ---------- */
  // one <video> per library video in use; the one under the playhead is shown, the rest wait hidden. The others
  // sit in the same box as the first, fitted inside it with black bars, as the export pads them.
  const video = $('video');
  // two slots per library video: neighbouring clips always use different elements, so a transition can show
  // both at once. The others sit in the same box as the first, fitted inside it with black bars, as the export pads them.
  const vids = new Map([[D.id + '|0', video]]);
  let cur = video, rate = 1;
  let playhead = 0, playing = false, rafId = 0, playIdx = 0;
  function vidFor(m, slot) {
    const key = m + '|' + (slot || 0);
    let v = vids.get(key);
    if (!v) {
      v = document.createElement('video');
      v.src = m === D.id ? video.currentSrc || video.src : pool.get(m).playUrl;
      v.preload = 'auto'; v.playsInline = true;
      if (m !== D.id) v.className = 'ed-vid-extra';
      v.style.visibility = 'hidden';
      video.after(v);
      v.addEventListener('seeked', () => renderSubs());
      vids.set(key, v); layoutStage();
    }
    return v;
  }
  const clipVid = (i) => vidFor(state.segments[i].m, i % 2);
  function locate(t) { const i = segAt(t), c = state.segments[i]; return { i, c, t: clamp(c.s + (t - c.start), c.s, c.e) }; }
  // the clip after i while the playhead is inside its transition
  function incoming(i, t) { const n = state.segments[i + 1]; return n && n.td > 0 && t >= n.start ? n : null; }
  function seek(t, fromVideo) {
    playhead = clamp(t, 0, DUR);
    if (!fromVideo) {
      const L = locate(playhead), v = clipVid(L.i);
      if (cur !== v) cur.pause();
      cur = v; playIdx = L.i;
      if (Math.abs(v.currentTime - L.t) > 0.001) v.currentTime = L.t;
      const n = incoming(L.i, playhead);
      if (n) { const b = clipVid(L.i + 1), bt = n.s + (playhead - n.start); if (Math.abs(b.currentTime - bt) > 0.001) b.currentTime = bt; }
    }
    // the subtitle preview follows the playhead, not the video's seeked event, which
    // does not fire while the media is still loading
    renderPlayhead(); renderSubs();
  }
  function startClip(i, t) {
    playIdx = i;
    const v = clipVid(i);
    if (cur !== v) cur.pause();
    cur = v;
    if (Math.abs(v.currentTime - t) > 0.03) v.currentTime = t;
    v.playbackRate = rate; v.volume = 1;
    v.play().catch(() => {});
  }
  function play() {
    if (playing) return;
    if (playhead >= DUR - 0.02) playhead = 0;
    const L = locate(playhead);
    playing = true; $('btnPlay').innerHTML = window.ICONS.pause;
    startClip(L.i, L.t);
    loop();
  }
  function pause() {
    vids.forEach((v) => v.pause());
    if (!playing) return;
    playing = false; $('btnPlay').innerHTML = window.ICONS.play; cancelAnimationFrame(rafId);
    renderPlayhead();
  }
  video.addEventListener('loadedmetadata', () => layoutStage());
  video.addEventListener('seeked', () => renderSubs());
  function loop() {
    if (!playing) return;
    const c = state.segments[playIdx];
    if (!c) { pause(); return; }
    const t = cur.currentTime, n = state.segments[playIdx + 1];
    if (t >= c.e - 0.015 || cur.ended) {   // this clip is through: the next one, or the end
      if (!n) { pause(); seek(DUR); return; }
      const b = clipVid(playIdx + 1);
      if (n.td > 0 && !b.paused) {         // already running under the transition: it simply takes over
        cur.pause(); cur = b; cur.volume = 1; playIdx++;
        playhead = n.start + clamp(b.currentTime - n.s, 0, n.e - n.s);
      } else {
        playhead = n.start;
        startClip(playIdx + 1, n.s);
      }
    } else {
      playhead = c.start + clamp(t - c.s, 0, c.e - c.s);
      if (n && n.td > 0 && playhead >= n.start) {   // inside the transition: both clips run, the sound crossfades
        const b = clipVid(playIdx + 1);
        if (b.paused) { b.currentTime = n.s + (playhead - n.start); b.playbackRate = rate; b.play().catch(() => {}); }
        const p = clamp((playhead - n.start) / n.td, 0, 1);
        cur.volume = 1 - p; b.volume = p;
      }
    }
    renderPlayhead(); keepPlayheadVisible(); renderSubs();
    rafId = requestAnimationFrame(loop);
  }
  function stepFrames(n) { pause(); seek(snapFrame(playhead + n * FRAME)); }
  let jkl = 0;
  function shuttle(dir) { // J/K/L
    if (dir === 0) { pause(); rate = 1; jkl = 0; return; }
    if (dir > 0) { jkl = jkl > 0 ? Math.min(jkl * 2, 8) : 1; rate = jkl; cur.playbackRate = rate; play(); }
    else { pause(); stepFrames(-Math.round(FPS / 4)); } // no native reverse playback: step back 1/4 s
  }

  /* ---------- timeline geometry ---------- */
  const tlScroll = $('tlScroll'), tlInner = $('tlInner'), ruler = $('ruler'), track = $('track'), stripEl = $('strip'), segLayer = $('segments'), markLayer = $('marks'), playheadEl = $('playhead');
  let zoom = 1;
  const trackWidth = () => Math.max(10, tlScroll.clientWidth * zoom);
  let ppsLock = 0;   // while a clip edge is dragged the scale stays put although the length changes
  const pps = () => ppsLock || trackWidth() / DUR; // px per second
  const xOf = (t) => t * pps();
  const tOf = (x) => x / pps();
  function setZoom(z, anchorT) {
    const viewX = anchorT !== undefined ? xOf(anchorT) - tlScroll.scrollLeft : null;
    zoom = clamp(z, 1, 60); $('zoom').value = zoom;
    layoutTimeline();
    if (viewX !== null) tlScroll.scrollLeft = xOf(anchorT) - viewX;
  }
  function layoutTimeline() {
    const w = trackWidth();
    tlInner.style.width = w + 'px';
    $('binLane').style.width = tlScroll.clientWidth + 'px';
    ruler.width = Math.floor(w * devicePixelRatio); ruler.height = Math.floor(28 * devicePixelRatio);
    ruler.style.width = w + 'px';
    drawRuler(); renderSegments(); renderMarks(); renderCueTrack(true); renderPlayhead(); renderBin();
  }
  function drawRuler() {
    const ctx = ruler.getContext('2d'); const dpr = devicePixelRatio; const w = ruler.width / dpr, h = 28;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, w, h); ctx.fillStyle = '#1a1a1d'; ctx.fillRect(0, 0, w, h);
    const p = pps();
    const steps = [FRAME, FRAME * 5, 0.5, 1, 2, 5, 10, 15, 30, 60, 120, 300, 600];
    let major = steps.find(s => s * p >= 90) || 600;
    const minor = major / (major === FRAME ? 1 : (major <= FRAME * 5 ? 5 : (major === 0.5 ? 5 : (major === 1 ? 4 : (major === 2 ? 4 : (major === 5 ? 5 : (major === 10 ? 5 : (major === 15 ? 3 : (major === 30 ? 6 : 6)))))))));
    ctx.strokeStyle = '#4a4a50'; ctx.fillStyle = '#9a9aa2'; ctx.font = '10px -apple-system, "SF Mono", Menlo, monospace'; ctx.textBaseline = 'top';
    const start = Math.floor(tOf(tlScroll.scrollLeft) / minor) * minor, end = Math.min(DUR, tOf(tlScroll.scrollLeft + tlScroll.clientWidth) + minor);
    ctx.beginPath();
    for (let t = start; t <= end + 1e-6; t += minor) {
      const x = Math.round(xOf(t)) + 0.5; const isMajor = Math.abs(t / major - Math.round(t / major)) < 1e-6;
      ctx.moveTo(x, isMajor ? 14 : 21); ctx.lineTo(x, 28);
      if (isMajor) ctx.fillText(tc(t, major < 1), x + 3, 3);
    }
    ctx.stroke();
    ctx.strokeStyle = '#333338'; ctx.beginPath(); ctx.moveTo(0, 27.5); ctx.lineTo(w, 27.5); ctx.stroke();
  }
  function renderPlayhead() {
    playheadEl.style.left = xOf(playhead) + 'px';
    $('tcCurrent').value = tc(playhead);
    if (!$('segStart').matches(':focus')) syncSegFields();
  }
  function keepPlayheadVisible() { const x = xOf(playhead); const l = tlScroll.scrollLeft, r = l + tlScroll.clientWidth; if (x < l || x > r - 20) tlScroll.scrollLeft = x - tlScroll.clientWidth * 0.2; }
  // a piece of a video's filmstrip as the background of an element `w` px wide showing s..e of it
  function stripStyle(el, c, w) {
    const m = pool.get(c.m); if (!m || !m.stripUrl || !m.duration) return;
    const full = w * m.duration / Math.max(0.001, c.e - c.s);
    el.style.backgroundImage = `url("${m.stripUrl}")`;
    el.style.backgroundSize = full + 'px 100%';
    el.style.backgroundPosition = (-c.s / m.duration * full) + 'px 0';
  }
  const lenText = (d) => tc(d, false) + (d < 60 ? '.' + String(Math.round((d % 1) * 100)).padStart(2, '0') : '');
  function renderSegments() {
    segLayer.innerHTML = '';
    state.segments.forEach((s, i) => {
      const el = document.createElement('div');
      // clips joined by a transition overlap: each is drawn up to the middle of the overlap
      const n = state.segments[i + 1];
      const L = s.start + (s.td || 0) / 2, R = s.end - (n && n.td ? n.td / 2 : 0);
      const w = Math.max(1, xOf(R) - xOf(L));
      el.className = 'seg clip' + (i === state.selected ? ' selected' : '') + (s.m !== D.id ? ' other' : '');
      el.style.left = (xOf(L) + 1) + 'px'; el.style.width = Math.max(1, w - 2) + 'px';
      stripStyle(el, s, w);
      const len = document.createElement('span'); len.className = 'len'; len.textContent = lenText(s.end - s.start);
      el.appendChild(len);
      const grip = document.createElement('span'); grip.className = 'grip'; grip.title = '끌어서 순서 바꾸기 / 아래 보관 칸으로 내리기'; grip.textContent = '\u2630';
      el.appendChild(grip);
      // both ends can be dragged: shorter, or longer again up to what the video has
      for (const side of ['l', 'r']) { const h = document.createElement('span'); h.className = 'trim ' + side; h.dataset.side = side; h.title = side === 'l' ? '앞쪽 줄이기/늘리기' : '뒤쪽 줄이기/늘리기'; el.appendChild(h); }
      el.dataset.i = i;
      segLayer.appendChild(el);
    });
    // a button on every cut: the transition into the clip after it
    state.segments.forEach((s, i) => {
      if (!i) return;
      const mk = document.createElement('button');
      mk.type = 'button'; mk.className = 'trmark' + (s.td > 0 ? ' on' : '') + (i === state.selected && activeTab() === 'segments' ? ' sel' : '');
      mk.style.left = xOf(s.start + (s.td || 0) / 2) + 'px'; mk.dataset.i = i;
      mk.title = s.td > 0 ? '전환: ' + TRANSITIONS[s.tr.t] + ' ' + s.td.toFixed(2) + '초' : '전환 효과 넣기';
      mk.textContent = s.td > 0 ? '\u25C6' : '+';
      segLayer.appendChild(mk);
    });
    renderSegList();
  }
  // the bin: clips brought in from the library or parked from the track; not part of the result
  function renderBin() {
    const lane = $('binItems'); if (!lane) return;
    lane.innerHTML = '';
    state.bin.forEach((c, i) => {
      const m = pool.get(c.m) || {};
      const el = document.createElement('div');
      const w = clamp((c.e - c.s) * 24, 72, 220);
      el.className = 'binclip' + (c.m !== D.id ? ' other' : '');
      el.style.width = w + 'px'; el.dataset.i = i;
      el.title = (m.title || '') + ' · ' + tc(c.s) + ' - ' + tc(c.e) + ' · 끌어서 위 트랙에 올리기, 더블클릭: 재생 위치에 넣기';
      stripStyle(el, c, w);
      el.innerHTML = '<span class="len"></span><button type="button" class="x" title="보관 칸에서 지우기">\u00d7</button>';
      el.querySelector('.len').textContent = lenText(c.e - c.s);
      lane.appendChild(el);
    });
    $('binEmpty').hidden = state.bin.length > 0;
  }
  function renderMarks() {
    markLayer.innerHTML = '';
    if (state.markIn !== null && state.markOut !== null) { const r = document.createElement('div'); r.className = 'markrange'; r.style.left = xOf(state.markIn) + 'px'; r.style.width = (xOf(state.markOut) - xOf(state.markIn)) + 'px'; markLayer.appendChild(r); }
    if (state.markIn !== null) { const m = document.createElement('div'); m.className = 'mark in'; m.style.left = xOf(state.markIn) + 'px'; markLayer.appendChild(m); }
    if (state.markOut !== null) { const m = document.createElement('div'); m.className = 'mark out'; m.style.left = (xOf(state.markOut) - 2) + 'px'; markLayer.appendChild(m); }
    $('markIn').value = state.markIn === null ? '' : tc(state.markIn);
    $('markOut').value = state.markOut === null ? '' : tc(state.markOut);
  }
  function renderSegList() {
    const list = $('segList'); list.innerHTML = '';
    state.segments.forEach((s, i) => {
      const el = document.createElement('div'); el.className = 'segitem' + (i === state.selected ? ' selected' : '');
      el.innerHTML = `<span class="dot"></span><span>${tc(s.start)} - ${tc(s.end)}${s.m !== D.id ? ' · ' + escHtml(((pool.get(s.m) || {}).title || '').slice(0, 14)) : ''}</span><span class="len">${s.td > 0 ? '\u25C6 ' : ''}${(s.end - s.start).toFixed(2)}s</span>`;
      el.addEventListener('click', () => { state.selected = i; pause(); seek(s.start); renderSegments(); });
      list.appendChild(el);
    });
    $('keepSummary').textContent = `클립 ${state.segments.length}개, 총 ${outputDuration().toFixed(2)}s` + (state.bin.length ? ` · 보관 ${state.bin.length}개` : '');
    $('outDuration').value = tc(outputDuration());
    syncSegFields();
  }
  function syncSegFields() { const s = state.segments[state.selected]; if (!s) return; $('segStart').value = tc(s.start); $('segEnd').value = tc(s.end); syncTrFields(); }
  /* ---------- transitions: from the clip before into the selected one ---------- */
  function syncTrFields() {
    const i = state.selected, s = state.segments[i]; if (!s) return;
    const first = i === 0;
    $('trFirst').hidden = !first; $('trPick').hidden = first; $('trRow').hidden = first;
    if (first) return;
    const t = s.td > 0 ? s.tr.t : '';
    document.querySelectorAll('#trPick button').forEach(b => b.classList.toggle('active', b.dataset.tr === t));
    if (document.activeElement !== $('trDur')) $('trDur').value = (s.td > 0 ? s.td : (s.tr && s.tr.d) || 0.5).toFixed(1);
    $('trNote').textContent = s.td > 0 && s.tr.d > s.td + 0.01 ? '클립이 짧아 ' + s.td.toFixed(2) + '초로 줄었습니다' : '';
  }
  function openTransition(i) {
    pause();
    state.selected = i;
    const tab = document.querySelector('.tab[data-tab=segments]');
    if (activeTab() !== 'segments') tab.click(); else openSheet();
    const s = state.segments[i];
    seek(Math.max(0, s.start - 0.4));
    renderSegments();
    const sec = $('trSec'); sec.scrollIntoView({ block: 'nearest' }); sec.classList.add('pulse'); setTimeout(() => sec.classList.remove('pulse'), 700);
  }
  $('trPick').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-tr]'); if (!b) return;
    const i = state.selected, s = state.segments[i]; if (!s || !i) return;
    pause(); commit();
    if (b.dataset.tr) s.tr = { t: b.dataset.tr, d: clamp(+$('trDur').value || 0.5, 0.1, 2) }; else delete s.tr;
    changed(i); seek(Math.max(0, state.segments[i].start - 0.4));
  });
  $('trDur').addEventListener('change', () => {
    const i = state.selected, s = state.segments[i]; if (!s || !i || !s.tr) { syncTrFields(); return; }
    commit(); s.tr.d = clamp(+$('trDur').value || 0.5, 0.1, 2); changed(i);
  });
  $('btnTrAll').addEventListener('click', () => {
    if (state.segments.length < 2) { flash('클립이 2개 이상일 때 쓸 수 있습니다.'); return; }
    const s = state.segments[state.selected];
    const t = s && s.td > 0 ? s.tr.t : 'fade', d = clamp(+$('trDur').value || 0.5, 0.1, 2);
    pause(); commit();
    state.segments.forEach((c, i) => { if (i) c.tr = { t, d }; });
    changed(state.selected); flash('모든 클립 경계에 "' + TRANSITIONS[t] + '" 전환을 넣었습니다.');
  });
  $('btnTrNone').addEventListener('click', () => {
    if (!state.segments.some(c => c.tr)) return;
    pause(); commit(); state.segments.forEach(c => delete c.tr); changed(state.selected);
  });

  /* ---------- timeline interactions ---------- */
  function snapTime(t, exclude) { // snap to boundaries / playhead / marks within 8px
    const tol = 8 / pps(); let best = t, bd = tol;
    const cands = [0, DUR, playhead];
    state.segments.forEach((s, i) => { if (i !== exclude) cands.push(s.end); if (i - 1 !== exclude) cands.push(s.start); });
    if (state.markIn !== null) cands.push(state.markIn); if (state.markOut !== null) cands.push(state.markOut);
    cands.forEach(c => { const d = Math.abs(c - t); if (d < bd) { bd = d; best = c; } });
    return best;
  }
  const localX = (e) => e.clientX - tlInner.getBoundingClientRect().left;
  // ruler / track scrub
  function startScrub(e) {
    if (e.button !== 0) return;
    pause();
    const move = (ev) => { const t = snapFrame(tOf(clamp(localX(ev), 0, trackWidth()))); seek(ev.altKey ? t : snapTime(t, -1)); };
    move(e);
    const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  }
  ruler.addEventListener('pointerdown', startScrub);
  segLayer.addEventListener('pointerdown', (e) => {
    const mk = e.target.closest('.trmark');
    if (mk) { e.preventDefault(); e.stopPropagation(); openTransition(+mk.dataset.i); return; }
    const tr = e.target.closest('.trim');
    if (tr) { startTrim(+tr.parentNode.dataset.i, tr.dataset.side, e, tr); return; }
    const grip = e.target.closest('.grip');
    if (grip) { startClipDrag('top', +grip.parentNode.dataset.i, e); return; }
    const seg = e.target.closest('.seg');
    if (seg) { state.selected = +seg.dataset.i; renderSegments(); }
    // with a mouse the clip's body drags it too; a plain click moves the playhead there. Touch scrolls the timeline,
    // so there the grip is the handle.
    if (seg && e.pointerType === 'mouse' && e.button === 0) { startClipDrag('top', +seg.dataset.i, e, () => seek(snapFrame(tOf(clamp(localX(e), 0, trackWidth()))))); return; }
    startScrub(e);
  });
  segLayer.addEventListener('dblclick', (e) => {
    // a cut between two pieces that still follow each other is undone by a double click on its edge
    const tr = e.target.closest('.trim'); if (!tr) return;
    const i = +tr.parentNode.dataset.i;
    mergeBoundary(tr.dataset.side === 'l' ? i - 1 : i);
  });
  function startTrim(i, side, e, el) {
    e.stopPropagation(); e.preventDefault(); pause();
    commit();
    state.selected = i;
    ppsLock = pps();
    const o = { s: state.segments[i].s, e: state.segments[i].e }, x0 = localX(e);
    const move = (ev) => {
      trimClip(i, side, (localX(ev) - x0) / ppsLock, o, true);
      const c = state.segments[i];
      seek(side === 'l' ? c.start : Math.max(c.start, c.end - FRAME));   // the frame the edge now lands on
    };
    const up = () => { ppsLock = 0; window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); layoutTimeline(); renderAll(); };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  }
  // a clip dragged by its grip (track) or body (bin): onto the track = placed at the nearest clip edge,
  // onto the bin = parked. A line shows where it lands.
  function startClipDrag(from, idx, e, onClick) {
    if (e.button !== 0) return;
    e.preventDefault(); e.stopPropagation(); pause();
    const src = from === 'top' ? state.segments[idx] : state.bin[idx]; if (!src) return;
    const ghost = document.createElement('div'); ghost.className = 'clipghost'; ghost.textContent = lenText(src.e - src.s);
    const line = document.createElement('div'); line.className = 'dropline'; line.hidden = true;
    ghost.hidden = true;
    document.body.appendChild(ghost); tlInner.appendChild(line);
    const binBox = $('binLane');
    let target = null, moved = false;
    const edges = () => [0].concat(state.segments.map((s) => s.end));
    const move = (ev) => {
      moved = moved || Math.abs(ev.clientX - e.clientX) + Math.abs(ev.clientY - e.clientY) > 6;
      if (!moved) return;
      ghost.hidden = false;
      ghost.style.left = ev.clientX + 8 + 'px'; ghost.style.top = ev.clientY + 8 + 'px';
      const tr = track.getBoundingClientRect(), br = binBox.getBoundingClientRect();
      target = null; line.hidden = true; binBox.classList.remove('drop');
      if (ev.clientY >= tr.top - 30 && ev.clientY <= tr.bottom) {
        const t = tOf(clamp(localX(ev), 0, xOf(DUR)));
        let at = 0, best = Infinity;
        edges().forEach((x, k) => { const d = Math.abs(x - t); if (d < best) { best = d; at = k; } });
        target = { top: at };
        line.hidden = false; line.style.left = xOf(edges()[at]) + 'px';
      } else if (ev.clientY > tr.bottom && ev.clientY <= br.bottom + 20) {
        target = { bin: true }; binBox.classList.add('drop');
      }
    };
    const up = () => {
      window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up);
      ghost.remove(); line.remove(); binBox.classList.remove('drop');
      if (!moved) { if (onClick) onClick(); return; }
      if (!target) return;
      if (from === 'top' && target.bin) toggleSeg(idx);
      else if (from === 'top' && target.top !== undefined) moveClip(idx, target.top);
      else if (from === 'bin' && target.top !== undefined) liftClip(idx, target.top);
    };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  }
  $('binLane').addEventListener('pointerdown', (e) => {
    if (e.target.closest('.x') || e.target.closest('#btnBinLoad')) return;
    const el = e.target.closest('.binclip'); if (el) startClipDrag('bin', +el.dataset.i, e);
  });
  $('binLane').addEventListener('click', (e) => { const x = e.target.closest('.x'); if (x) dropBin(+x.parentNode.dataset.i); });
  $('binLane').addEventListener('dblclick', (e) => { const el = e.target.closest('.binclip'); if (el && !e.target.closest('.x')) liftAtPlayhead(+el.dataset.i); });

  // 불러오기: a library video joins the bin whole
  async function openPicker() {
    let box = document.getElementById('poolPicker');
    if (!box) {
      box = document.createElement('div'); box.id = 'poolPicker'; box.className = 'pool-picker';
      box.innerHTML = '<div class="pp-box"><div class="pp-head"><b>라이브러리에서 영상 불러오기</b><input type="search" id="ppQ" placeholder="제목 검색"><button type="button" class="tb" id="ppClose">\u00d7</button></div><div class="pp-list" id="ppList"></div></div>';
      document.body.appendChild(box);
      box.addEventListener('click', (e) => { if (e.target === box || e.target.closest('#ppClose')) box.hidden = true; });
      let timer = 0;
      box.querySelector('#ppQ').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadPicker, 250); });
      box.querySelector('#ppList').addEventListener('click', (e) => {
        const it = e.target.closest('.pp-item'); if (!it) return;
        const m = JSON.parse(it.dataset.m);
        pool.set(m.id, m);
        commit(); state.bin.push({ m: m.id, s: 0, e: m.duration }); renderBin(); renderSegList();
        box.hidden = true; flash('아래 보관 칸에 넣었습니다. 끌어서 위 트랙의 원하는 자리에 올리세요.');
      });
    }
    box.hidden = false; loadPicker();
  }
  async function loadPicker() {
    const list = document.getElementById('ppList'); list.textContent = '불러오는 중...';
    try {
      const r = await fetch(D.poolUrl + '?q=' + encodeURIComponent(document.getElementById('ppQ').value.trim()), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      const j = await r.json();
      list.innerHTML = '';
      (j.items || []).forEach((m) => {
        const el = document.createElement('button'); el.type = 'button'; el.className = 'pp-item'; el.dataset.m = JSON.stringify(m);
        el.innerHTML = (m.thumb ? '<img src="' + escHtml(m.thumb) + '" alt="" loading="lazy">' : '<span class="noimg"></span>') + '<span class="t"></span><span class="d"></span>';
        el.querySelector('.t').textContent = m.title; el.querySelector('.d').textContent = tc(m.duration, false) + ' · ' + m.width + 'x' + m.height;
        list.appendChild(el);
      });
      if (!list.children.length) list.textContent = '영상이 없습니다.';
    } catch (err) { list.textContent = '불러오지 못했습니다: ' + err.message; }
  }
  $('btnBinLoad').addEventListener('click', openPicker);

  tlScroll.addEventListener('wheel', (e) => {
    if (e.ctrlKey || e.metaKey) { e.preventDefault(); const t = tOf(localX(e)); setZoom(zoom * (e.deltaY < 0 ? 1.15 : 1 / 1.15), t); }
    else if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) { tlScroll.scrollLeft += e.deltaY; }
  }, { passive: false });
  tlScroll.addEventListener('scroll', drawRuler);
  // pinch to zoom (touch)
  let pinch = null;
  tlScroll.addEventListener('touchstart', (e) => {
    if (e.touches.length !== 2) return;
    const [a, b] = e.touches;
    const cx = (a.clientX + b.clientX) / 2 - tlInner.getBoundingClientRect().left;
    pinch = { d: Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY), z: zoom, t: tOf(cx) };
  }, { passive: true });
  tlScroll.addEventListener('touchmove', (e) => {
    if (!pinch || e.touches.length !== 2) return;
    e.preventDefault();
    const [a, b] = e.touches;
    const d = Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
    setZoom(pinch.z * (d / pinch.d), pinch.t);
  }, { passive: false });
  tlScroll.addEventListener('touchend', () => { pinch = null; });
  $('zoom').addEventListener('input', (e) => setZoom(+e.target.value, tOf(tlScroll.scrollLeft + tlScroll.clientWidth / 2)));
  $('btnFit').addEventListener('click', () => setZoom(1));
  window.addEventListener('resize', () => { layoutTimeline(); layoutStage(); });
  window.addEventListener('orientationchange', () => setTimeout(() => { layoutTimeline(); layoutStage(); }, 250));

  /* ---------- transport / keyboard ---------- */
  $('btnPlay').addEventListener('click', () => playing ? pause() : play());
  $('btnStart').addEventListener('click', () => { pause(); seek(0); });
  $('btnEnd').addEventListener('click', () => { pause(); seek(DUR); });
  $('btnPrevFrame').addEventListener('click', () => stepFrames(-1));
  $('btnNextFrame').addEventListener('click', () => stepFrames(1));
  $('btnSplit').addEventListener('click', () => split(playhead));
  $('btnSplit2').addEventListener('click', () => split(playhead));
  // the frame the preview shows right now, as a file (the preview video's own picture, no re-encode on the server)
  $('btnStill').addEventListener('click', () => {
    if (!cur.videoWidth) { flash('아직 화면이 준비되지 않았습니다'); return; }
    const cv = document.createElement('canvas'); cv.width = cur.videoWidth; cv.height = cur.videoHeight;
    try {
      cv.getContext('2d').drawImage(cur, 0, 0);
      cv.toBlob((blob) => {
        if (!blob) { flash('이미지를 만들지 못했습니다'); return; }
        const a = document.createElement('a'); a.href = URL.createObjectURL(blob);
        a.download = 'still-' + D.id + '-' + tc(playhead).replace(/:/g, '') + '.jpg';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 5000);
      }, 'image/jpeg', 0.95);
    } catch (e) { flash('이미지를 만들지 못했습니다'); }
  });
  $('btnToggleSeg').addEventListener('click', () => toggleSeg(state.selected));
  $('btnDelete').addEventListener('click', () => toggleSeg(state.selected));
  $('btnMarkIn').addEventListener('click', markIn); $('btnMarkOut').addEventListener('click', markOut);
  $('btnKeepMark').addEventListener('click', () => applyMarks('keep'));
  $('btnCutMark').addEventListener('click', () => applyMarks('cut'));
  $('btnMarkAll').addEventListener('click', markAll);
  $('btnClearMark').addEventListener('click', () => { state.markIn = state.markOut = null; renderMarks(); });
  $('btnUndo').addEventListener('click', undo); $('btnRedo').addEventListener('click', redo);
  /** In at the very start, Out at the very end. */
  function markAll() { state.markIn = 0; state.markOut = DUR; renderMarks(); flash('전체 구간을 선택했습니다.'); }
  function markIn() { state.markIn = snapFrame(playhead); if (state.markOut !== null && state.markOut <= state.markIn) state.markOut = null; renderMarks(); }
  function markOut() { state.markOut = snapFrame(playhead); if (state.markIn !== null && state.markIn >= state.markOut) state.markIn = null; renderMarks(); }
  $('tcCurrent').addEventListener('keydown', (e) => { if (e.key === 'Enter') { const t = parseTc(e.target.value); if (t !== null) { pause(); seek(snapFrame(t)); } e.target.blur(); } if (e.key === 'Escape') e.target.blur(); });
  $('tcCurrent').addEventListener('blur', () => renderPlayhead());
  $('markIn').addEventListener('change', (e) => { const t = parseTc(e.target.value); if (t !== null) { state.markIn = snapFrame(t); } renderMarks(); });
  $('markOut').addEventListener('change', (e) => { const t = parseTc(e.target.value); if (t !== null) { state.markOut = snapFrame(t); } renderMarks(); });
  $('segStart').addEventListener('change', (e) => { const t = parseTc(e.target.value); const c = state.segments[state.selected]; if (t !== null && c) { pause(); commit(); trimClip(state.selected, 'l', t - c.start, { s: c.s, e: c.e }); seek(state.segments[state.selected].start); } else syncSegFields(); });
  $('segEnd').addEventListener('change', (e) => { const t = parseTc(e.target.value); const c = state.segments[state.selected]; if (t !== null && c) { pause(); commit(); trimClip(state.selected, 'r', t - c.end, { s: c.s, e: c.e }); } else syncSegFields(); });

  document.addEventListener('keydown', (e) => {
    const tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'select' || tag === 'textarea') return;
    const k = e.key;
    if ((e.ctrlKey || e.metaKey) && k.toLowerCase() === 'z') { e.preventDefault(); e.shiftKey ? redo() : undo(); return; }
    if ((e.ctrlKey || e.metaKey) && k.toLowerCase() === 'y') { e.preventDefault(); redo(); return; }
    if ((e.ctrlKey || e.metaKey) && k.toLowerCase() === 's') { e.preventDefault(); submit(); return; }
    if ((e.ctrlKey || e.metaKey) && k.toLowerCase() === 'a') { e.preventDefault(); markAll(); return; }
    switch (k) {
      case ' ': e.preventDefault(); playing ? pause() : play(); break;
      case 'ArrowLeft': e.preventDefault(); e.shiftKey ? (pause(), seek(snapFrame(playhead - 1))) : stepFrames(-1); break;
      case 'ArrowRight': e.preventDefault(); e.shiftKey ? (pause(), seek(snapFrame(playhead + 1))) : stepFrames(1); break;
      case 'Home': e.preventDefault(); pause(); seek(0); break;
      case 'End': e.preventDefault(); pause(); seek(DUR); break;
      case 'i': case 'I': markIn(); break;
      case 'o': case 'O': markOut(); break;
      case 's': case 'S': split(playhead); break;
      case 'Delete': case 'Backspace': e.preventDefault();
        if (state.selectedMask >= 0 && activeTab() === 'screen') removeMask(state.selectedMask);
        else if (activeTab() === 'subtitle' && curSub() && curSub().cues[state.subCue]) removeCue(state.subLayer, state.subCue);
        else toggleSeg(state.selected); break;
      case 'j': case 'J': shuttle(-1); break;
      case 'k': case 'K': shuttle(0); break;
      case 'l': case 'L': shuttle(1); break;
      case '[': { pause(); const prev = state.segments.map(s => s.start).filter(t => t < playhead - 0.001).pop(); seek(prev ?? 0); break; }
      case ']': { pause(); const next = state.segments.map(s => s.end).find(t => t > playhead + 0.001); seek(next ?? DUR); break; }
      case '=': case '+': setZoom(zoom * 1.25, playhead); break;
      case '-': setZoom(zoom / 1.25, playhead); break;
      case 'Escape': state.markIn = state.markOut = null; renderMarks(); break;
      default: return;
    }
  });

  /* ---------- tabs ---------- */
  const activeTab = () => document.querySelector('.tab.active').dataset.tab;
  const inspector = document.querySelector('.ed-inspector');
  const isSheet = () => matchMedia('(max-width: 900px)').matches;
  $('tabs').addEventListener('click', (e) => {
    const b = e.target.closest('.tab'); if (!b) return;
    const wasActive = b.classList.contains('active');
    document.querySelectorAll('.tab').forEach(t => t.classList.toggle('active', t === b));
    document.querySelectorAll('.panel').forEach(p => p.classList.toggle('active', p.dataset.panel === b.dataset.tab));
    if (isSheet()) inspector.classList.toggle('open', !(wasActive && inspector.classList.contains('open')));
    renderOverlay();
  });
  function openSheet() { if (isSheet()) inspector.classList.add('open'); }
  function setSheet(open) {
    inspector.classList.toggle('open', open);
    $('sheetBtn').setAttribute('aria-label', open ? '메뉴 접기' : '메뉴 펼치기');
    renderOverlay();
  }
  $('sheetBtn').addEventListener('click', (e) => { e.stopPropagation(); setSheet(!inspector.classList.contains('open')); });
  // swipe the tab bar down to fold the sheet, up to unfold it
  let swipeY = null;
  $('tabs').addEventListener('touchstart', (e) => { swipeY = e.touches.length === 1 ? e.touches[0].clientY : null; }, { passive: true });
  $('tabs').addEventListener('touchend', (e) => {
    if (swipeY === null || !isSheet()) return;
    const dy = e.changedTouches[0].clientY - swipeY; swipeY = null;
    if (Math.abs(dy) < 30) return;
    setSheet(dy < 0);
    e.preventDefault(); // not a tab tap
  });

  /* ---------- stage / crop / masks ---------- */
  const stage = $('stage'), overlay = $('overlay'), cropRect = $('cropRect'), maskLayer = $('maskLayer');
  let scale = 1; // stage px per source px
  // every coordinate in the editor is measured on the rotated frame, like the export
  const turned = () => state.transform.rotate === 90 || state.transform.rotate === 270;
  const SW = () => (turned() ? D.height : D.width);
  const SH = () => (turned() ? D.width : D.height);
  function layoutStage() {
    const wrap = $('previewWrap');
    const cs = getComputedStyle(wrap);
    const aw = wrap.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
    const ah = wrap.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
    if (aw <= 0 || ah <= 0) return;
    const ar = SW() / SH(); let w = aw, h = w / ar; if (h > ah) { h = ah; w = h * ar; }
    stage.style.width = w + 'px'; stage.style.height = h + 'px';
    // the file itself is not rotated: size the element unrotated, then turn it about its
    // centre. Turned, its box is (h x w) and it fills the (w x h) stage exactly.
    vw = turned() ? h : w; vh = turned() ? w : h; stageW = w; stageH = h;
    const t = state.transform;
    // right to left: rotate, then mirror what is now on screen, then centre it
    baseTf = 'translate(-50%,-50%) scale(' + (t.flipH ? -1 : 1) + ',' + (t.flipV ? -1 : 1) + ') rotate(' + t.rotate + 'deg)';
    vids.forEach((el) => { el.style.width = vw + 'px'; el.style.height = vh + 'px'; });
    scale = w / SW(); renderOverlay();
  }
  let vw = 0, vh = 0, stageW = 0, stageH = 0, baseTf = 'translate(-50%,-50%)';
  // a move / zoom about the stage centre in front of the element's own turn and mirror. The element's origin is its
  // centre before the transform, which sits half its size right and down of the stage centre.
  function tfOf(tx, ty, z) {
    let pre = '';
    if (tx || ty) pre += 'translate(' + tx + 'px,' + ty + 'px) ';
    if (z !== 1) pre += 'translate(' + (-vw / 2) + 'px,' + (-vh / 2) + 'px) scale(' + z + ') translate(' + (vw / 2) + 'px,' + (vh / 2) + 'px) ';
    return pre + baseTf;
  }
  /** What a transition looks like at progress p (0 = all outgoing a, 1 = all incoming b); follows ffmpeg xfade. */
  function trStyle(t, p) {
    const W = stageW, H = stageH, r = { a: {}, b: {}, white: 0, aTop: false };
    switch (t) {
      case 'fadeblack': r.a.op = Math.max(0, 1 - 2 * p); r.b.op = Math.max(0, 2 * p - 1); break;
      case 'fadewhite': r.white = 1 - Math.abs(2 * p - 1); r.a.op = p < 0.5 ? 1 : 0; r.b.op = p < 0.5 ? 0 : 1; break;
      case 'slideleft': r.a.tx = -p * W; r.b.tx = (1 - p) * W; break;
      case 'slideright': r.a.tx = p * W; r.b.tx = -(1 - p) * W; break;
      case 'slideup': r.a.ty = -p * H; r.b.ty = (1 - p) * H; break;
      case 'slidedown': r.a.ty = p * H; r.b.ty = -(1 - p) * H; break;
      case 'wipeleft': r.b.clip = 'inset(0 0 0 ' + (1 - p) * 100 + '%)'; break;
      case 'wiperight': r.b.clip = 'inset(0 ' + (1 - p) * 100 + '% 0 0)'; break;
      case 'circleopen': r.b.clip = 'circle(' + p * 75 + '% at 50% 50%)'; break;
      case 'circleclose': r.aTop = true; r.a.clip = 'circle(' + (1 - p) * 75 + '% at 50% 50%)'; break;
      case 'zoomin': r.aTop = true; r.a.z = 1 + p; r.a.op = 1 - p; break;
      case 'hblur': case 'pixelize': {
        const bl = Math.sin(Math.PI * p) * (t === 'pixelize' ? 6 : 14);
        r.a.filter = r.b.filter = 'blur(' + bl.toFixed(1) + 'px)'; r.b.op = p; break;
      }
      default: r.b.op = p;   // fade
    }
    return r;
  }
  /** Layer effects running at t, as CSS: a filter, a move / zoom, and a veil laid over the picture. */
  function fxStyle(t) {
    const r = { filter: '', tx: 0, ty: 0, z: 1, veil: '' };
    state.subtitles.forEach((sub) => sub && sub.cues.forEach((c) => {
      if (c.kind !== 'fx' || t < c.start || t > c.end) return;
      const d = Math.max(0.05, c.end - c.start), u = clamp((t - c.start) / d, 0, 1);
      switch (c.fx) {
        case 'shake': r.z *= 1.08; r.tx -= Math.sin(t * 41) * stageW * 0.04; r.ty -= Math.cos(t * 37) * stageH * 0.04; break;
        case 'zoomin': r.z *= 1 + 0.3 * u; break;
        case 'zoomout': r.z *= 1.3 - 0.3 * u; break;
        case 'pulse': r.z *= 1 + 0.12 * Math.abs(Math.sin(Math.PI * 2 * (t - c.start))); break;
        case 'flash': r.veil = 'rgba(255,255,255,' + (0.9 * Math.max(0, 1 - (t - c.start) / Math.min(d, 0.6))).toFixed(3) + ')'; break;
        case 'blackin': r.veil = 'rgba(0,0,0,' + (1 - u).toFixed(3) + ')'; break;
        case 'blackout': r.veil = 'rgba(0,0,0,' + u.toFixed(3) + ')'; break;
        case 'bw': r.filter += ' grayscale(1)'; break;
        case 'sepia': r.filter += ' sepia(1)'; break;
        case 'invert': r.filter += ' invert(1)'; break;
        case 'blur': r.filter += ' blur(' + Math.max(2, 9 * scale).toFixed(1) + 'px)'; break;
        case 'glitch': r.filter += ' saturate(1.8) contrast(1.15)'; r.tx += (Math.random() - 0.5) * stageW * 0.02; break;
        case 'vhs': r.filter += ' saturate(1.5) contrast(1.08) blur(0.6px)'; r.veil = 'radial-gradient(ellipse at center, transparent 50%, rgba(0,0,0,.6) 100%)'; break;
        case 'vignette': r.veil = 'radial-gradient(ellipse at center, transparent 45%, rgba(0,0,0,.75) 100%)'; break;
      }
    }));
    return r;
  }
  /** Shows the video(s) under the playhead with the transition and effects of this moment. */
  function paintVideos() {
    if (!state.segments.length) return;
    const i = segAt(playhead), a = clipVid(i), n = incoming(i, playhead), b = n ? clipVid(i + 1) : null;
    const tr = n ? trStyle(n.tr.t, clamp((playhead - n.start) / n.td, 0, 1)) : null;
    const fx = fxStyle(playhead);
    vids.forEach((v) => {
      const on = v === a || v === b;
      v.style.visibility = on ? 'visible' : 'hidden';
      if (!on) return;
      const o = tr ? (v === b ? tr.b : tr.a) : {};
      v.style.zIndex = tr ? ((v === b) !== tr.aTop ? 2 : 1) : 1;
      v.style.opacity = o.op === undefined ? '' : o.op;
      v.style.clipPath = o.clip || '';
      v.style.filter = ((o.filter || '') + fx.filter).trim();
      v.style.transform = tfOf((o.tx || 0) + fx.tx, (o.ty || 0) + fx.ty, (o.z || 1) * fx.z);
    });
    const veil = tr && tr.white ? 'rgba(255,255,255,' + tr.white.toFixed(3) + ')' : fx.veil;
    fxVeil.style.background = veil; fxVeil.hidden = !veil;
  }
  const fxVeil = $('fxVeil');
  function placeRect(el, r) { el.style.left = r.x * scale + 'px'; el.style.top = r.y * scale + 'px'; el.style.width = r.w * scale + 'px'; el.style.height = r.h * scale + 'px'; }
  function renderOverlay() {
    const screenTab = activeTab() === 'screen';
    overlay.classList.toggle('active', screenTab || activeTab() === 'watermark');
    cropRect.hidden = !state.crop; if (state.crop) placeRect(cropRect, state.crop);
    cropRect.style.pointerEvents = screenTab ? 'auto' : 'none';
    maskLayer.innerHTML = '';
    state.masks.forEach((m, i) => {
      if (m.style === 'track') {
        const dot = document.createElement('div');
        dot.className = 'trackdot';
        dot.style.left = m.x * scale + 'px'; dot.style.top = m.y * scale + 'px';
        dot.title = '대상 추적 지우기';
        maskLayer.appendChild(dot);
        return;
      }
      const el = document.createElement('div'); el.className = 'rect mask ' + m.style + (i === state.selectedMask ? ' selected' : '');
      el.innerHTML = '<div class="rect-label">' + ({ blur: 'BLUR', fill: 'FILL', ai: 'AI' }[m.style] || 'BLACK') + '</div>' + (i === state.selectedMask ? '<i data-h="nw"></i><i data-h="n"></i><i data-h="ne"></i><i data-h="e"></i><i data-h="se"></i><i data-h="s"></i><i data-h="sw"></i><i data-h="w"></i>' : '');
      el.dataset.i = i; placeRect(el, m); el.style.pointerEvents = screenTab ? 'auto' : 'none'; maskLayer.appendChild(el);
    });
    renderFace();
    renderWatermark(); renderSubs();
    syncCropFields(); renderMaskList();
  }

  /* ---------- layers: text and effects ---------- */
  // up to MAX_LAYERS layers, each a timeline lane of items that never overlap: styled text, or an effect
  // ({kind:'fx', fx}) on everything under it. A higher layer is drawn over a lower one.
  const subEls = [];
  for (let i = 0; i < MAX_LAYERS; i++) {
    const el = document.createElement('div'); el.className = 'wm sub'; el.hidden = true; el.dataset.layer = i;
    el.appendChild(document.createElement('span')); $('subPreviews').appendChild(el); subEls.push(el);
  }
  // preview of the server side designs; keys match EditParams::TEMPLATES
  const TPL = {
    outline:   { stroke: 0.06 },
    heavy:     { stroke: 0.13 },
    plain:     { shadow: 0.05 },
    box:       { box: 'rgba(0,0,0,.55)' },
    blackbox:  { box: '#000000' },
    whitebox:  { color: '#111111', box: '#ffffff' },
    grayline:  { stroke: 0.05, strokeColor: '#8a8a8a' },
    highlight: { color: '#ffd60a', stroke: 0.06 },
    glow:      { stroke: 0.13, glow: 0.20 },
    softglow:  { glow: 0.28 },
    yellowline:{ color: '#ffd60a', stroke: 0.13 },
    invert:    { color: '#111111', stroke: 0.13, strokeColor: '#fff' },
    softbox:   { color: '#111111', box: 'rgba(255,255,255,.78)' },
    drop:      { shadow: 0.12 },
    neon:      { color: '#ffffff', glow: 0.30, glowLayer: true },
  };
  const STYLE_KEYS = ['template', 'font', 'size', 'color', 'anchor', 'x', 'y'];
  /** A copy of the style keys, so lines never share one object. */
  function styleOf(src) {
    const o = {}; STYLE_KEYS.forEach(k => o[k] = src[k]); return o;
  }
  // an item is text unless it has a kind: 'fx' (an effect on the picture under it) or 'asset' (an uploaded picture / clip)
  const isFx = (c) => !!c && !!c.kind;            // anything that is not text
  const isEffect = (c) => !!c && c.kind === 'fx';
  const isAsset = (c) => !!c && c.kind === 'asset';
  const ASSETS = new Map((D.assets || []).map((a) => [a.id, a]));
  const assetName = (c) => (ASSETS.get(c.a) || {}).name || '(삭제된 에셋)';
  const itemLabel = (c) => isEffect(c) ? (EFFECTS[c.fx] || c.fx) : assetName(c);
  /**
   * What the design panel edits: the selected text, or - with nothing selected -
   * the layer's defaults. Null when an effect is selected.
   */
  function styleTarget() {
    const sub = curSub(); if (!sub) return null;
    const c = sub.cues[state.subCue];
    if (!c) return sub;
    if (isFx(c)) return null;
    if (!c.style) c.style = styleOf(sub);   // lines saved before per-line styling
    return c.style;
  }
  /** The layer's look with the line's overrides applied, for drawing. */
  function cueView(sub, cue) {
    return cue && cue.style ? Object.assign({}, sub, cue.style) : sub;
  }
  // the design (template, font, colour, size) of the text made or edited last: new text starts from it.
  // Kept across visits, the size as a fraction of the frame height.
  let lastStyle = null;
  try { lastStyle = JSON.parse(localStorage.getItem('mvcut.lastText') || 'null'); } catch (e) { lastStyle = null; }
  function rememberStyle(st) {
    if (!st) return;
    lastStyle = { template: st.template, font: st.font, color: st.color, size: +(st.size / wmBox().h).toFixed(5) };
    try { localStorage.setItem('mvcut.lastText', JSON.stringify(lastStyle)); } catch (e) {}
  }
  function newTextStyle(sub) {
    const st = styleOf(sub);
    if (lastStyle && TPL[lastStyle.template]) {
      st.template = lastStyle.template;
      if (window.FONTS[lastStyle.font]) st.font = lastStyle.font;
      if (/^#[0-9a-f]{6}$/i.test(lastStyle.color || '')) st.color = lastStyle.color;
      if (lastStyle.size > 0) st.size = clamp(Math.round(lastStyle.size * wmBox().h), 8, 400);
    }
    return st;
  }
  function defaultSub() {
    const b = wmBox();
    const sub = { template: 'outline', font: Object.keys(window.FONTS)[0] || 'pretendard',
      size: Math.max(16, Math.round(b.h * 0.045)), color: '#ffffff',
      anchor: 's', x: Math.round(b.w / 2), y: Math.round(b.h * 0.88), cues: [] };
    return Object.assign(sub, newTextStyle(sub));
  }
  const curSub = () => state.subtitles[state.subLayer];
  const textAt = (sub, t) => (sub ? sub.cues.find(c => !isFx(c) && t >= c.start && t <= c.end) || null : null);
  function renderSubs() {
    paintVideos();
    const t = playhead, tab = activeTab(), canPick = tab !== 'screen' && tab !== 'watermark';
    subEls.forEach((el, i) => {
      const sub = state.subtitles[i], span = el.firstElementChild;
      // the preview follows the playhead, so what is on screen is what the item block says
      const cue = textAt(sub, t);
      el.hidden = !cue;
      if (!cue) return;
      el.dataset.ci = sub.cues.indexOf(cue);
      const v = cueView(sub, cue);
      ensureFont(v.font);
      const b = wmBox(), tpl = TPL[v.template] || TPL.outline;
      span.textContent = cue.text;
      el.style.left = (b.x + v.x) * scale + 'px';
      el.style.top = (b.y + v.y) * scale + 'px';
      const tx = v.anchor.includes('e') ? '-100%' : (['n', 's', 'c'].includes(v.anchor) ? '-50%' : '0');
      const ty = v.anchor.startsWith('s') ? '-100%' : (['w', 'e', 'c'].includes(v.anchor) ? '-50%' : '0');
      el.style.transform = 'translate(' + tx + ',' + ty + ')';
      el.style.fontFamily = '"wm-' + v.font + '", sans-serif';
      el.style.fontSize = (v.size * scale) + 'px';
      el.style.color = tpl.color || v.color;
      el.style.zIndex = 10 + i;
      el.style.pointerEvents = canPick ? 'auto' : 'none';
      el.classList.toggle('sel', tab === 'subtitle' && i === state.subLayer && sub.cues[state.subCue] === cue);
      span.style.cssText = '';
      if (tpl.stroke) { span.style.webkitTextStroke = Math.max(1, v.size * scale * tpl.stroke) + 'px ' + (tpl.strokeColor || '#000'); span.style.paintOrder = 'stroke fill'; }
      if (tpl.shadow) { const sw = Math.max(1, v.size * scale * tpl.shadow); span.style.textShadow = sw + 'px ' + sw + 'px 0 rgba(0,0,0,.7)'; }
      if (tpl.glow) { const g = Math.max(2, v.size * scale * tpl.glow), c = tpl.glowLayer ? v.color : (tpl.color || v.color);
        span.style.textShadow = '0 0 ' + g + 'px ' + c + ', 0 0 ' + (g / 2) + 'px ' + c; }
      if (tpl.box) { span.style.background = tpl.box; span.style.padding = Math.max(2, v.size * scale * 0.18) + 'px ' + Math.max(3, v.size * scale * 0.3) + 'px'; }
    });
    renderAssets(t, canPick, tab);
    syncSubFields(); renderCueTrack();
  }
  /* ---------- assets on layers ---------- */
  let pickSpot = false, trackBusy = false;   // picking the spot an asset follows / the analysis running
  const assetEls = [];
  for (let i = 0; i < MAX_LAYERS; i++) {
    const el = document.createElement('div'); el.className = 'assetel'; el.hidden = true; el.dataset.layer = i;
    $('assetPreviews').appendChild(el); assetEls.push(el);
  }
  /** Where the asset's centre is at t, in frame px from the corner of the visible (cropped) frame. */
  function assetPos(c, t) {
    const tr = c.track;
    if (!tr || !tr.pts || tr.pts.length < 2) return { x: c.x, y: c.y };
    const pts = tr.pts, dt = t - c.start, b = wmBox();
    let lo = 0, hi = pts.length - 1;
    if (dt <= pts[0][0]) hi = 0; else if (dt >= pts[hi][0]) lo = hi;
    else { while (hi - lo > 1) { const mid = (lo + hi) >> 1; if (pts[mid][0] <= dt) lo = mid; else hi = mid; } }
    const a = pts[lo], z = pts[hi], u = z[0] > a[0] ? clamp((dt - a[0]) / (z[0] - a[0]), 0, 1) : 0;
    return { x: a[1] + (z[1] - a[1]) * u - b.x + tr.ox, y: a[2] + (z[2] - a[2]) * u - b.y + tr.oy };
  }
  function renderAssets(t, canPick, tab) {
    assetEls.forEach((el, i) => {
      const sub = state.subtitles[i];
      const c = sub ? sub.cues.find(k => isAsset(k) && t >= k.start && t <= k.end) : null;
      const a = c ? ASSETS.get(c.a) : null;
      el.hidden = !a;
      const old = el.querySelector('video');
      if (!a) { if (old && !old.paused) old.pause(); return; }
      el.dataset.ci = sub.cues.indexOf(c);
      if (el.dataset.a !== String(a.id)) {
        el.innerHTML = '';
        const m = document.createElement(a.kind === 'video' ? 'video' : 'img');
        if (a.kind === 'video') { m.muted = true; m.loop = true; m.playsInline = true; m.preload = 'auto'; }
        m.draggable = false; m.src = a.url;
        el.appendChild(m);
        const h = document.createElement('i'); h.className = 'rs'; h.title = '크기'; el.appendChild(h);
        el.dataset.a = a.id;
      }
      const p = assetPos(c, t), b = wmBox(), hgt = c.w * a.height / Math.max(1, a.width);
      el.style.left = (b.x + p.x - c.w / 2) * scale + 'px';
      el.style.top = (b.y + p.y - hgt / 2) * scale + 'px';
      el.style.width = c.w * scale + 'px'; el.style.height = hgt * scale + 'px';
      el.style.opacity = c.opacity;
      el.style.mixBlendMode = c.blend === 'screen' ? 'screen' : c.blend === 'add' ? 'plus-lighter' : '';
      el.style.zIndex = 10 + i;
      el.style.pointerEvents = canPick && !pickSpot ? 'auto' : 'none';
      el.classList.toggle('sel', tab === 'subtitle' && i === state.subLayer && sub.cues[state.subCue] === c);
      const v = el.firstChild;
      if (a.kind === 'video' && a.duration > 0) {
        // the clip runs from the item's start and loops; while playing it runs by itself and is only pulled back when it drifts
        const want = (t - c.start) % a.duration;
        if (playing) { if (v.paused) v.play().catch(() => {}); if (Math.abs(v.currentTime - want) > 0.35) v.currentTime = want; }
        else { if (!v.paused) v.pause(); if (Math.abs(v.currentTime - want) > 0.04) v.currentTime = want; }
      }
    });
  }
  // an asset on screen is dragged to place it (pinned to a spot: the drag changes how far from the spot it sits),
  // its corner handle sizes it
  assetEls.forEach((el) => el.addEventListener('pointerdown', (e) => {
    const li = +el.dataset.layer, ci = +el.dataset.ci, sub = state.subtitles[li], c = sub && sub.cues[ci];
    const tab = activeTab();
    if (!isAsset(c) || e.button !== 0 || tab === 'screen' || tab === 'watermark' || pickSpot) return;
    e.preventDefault(); e.stopPropagation(); pause();
    if (state.subLayer !== li || state.subCue !== ci || tab !== 'subtitle') selectCue(li, ci);
    commit();
    const sx = e.clientX, sy = e.clientY, size = e.target.classList.contains('rs');
    const o = c.track ? { x: c.track.ox, y: c.track.oy } : { x: c.x, y: c.y }, w0 = c.w, b = wmBox();
    const move = (ev) => {
      const dx = (ev.clientX - sx) / scale, dy = (ev.clientY - sy) / scale;
      if (size) c.w = Math.round(clamp(w0 + dx * 2, 8, b.w * 4));
      else if (c.track) { c.track.ox = Math.round(o.x + dx); c.track.oy = Math.round(o.y + dy); }
      else { c.x = Math.round(o.x + dx); c.y = Math.round(o.y + dy); }
      renderSubs();
    };
    const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  }));
  function syncAssetFields(c) {
    const on = isAsset(c);
    $('assetSel').hidden = !on;
    if (!on) return;
    const b = wmBox();
    $('assetName').textContent = assetName(c);
    if (document.activeElement !== $('assetW')) $('assetW').value = Math.round(c.w / b.w * 100);
    if (document.activeElement !== $('assetOp')) $('assetOp').value = Math.round(c.opacity * 100);
    $('assetBlend').value = c.blend;
    $('btnAssetUntrack').hidden = !c.track;
    $('btnAssetTrack').textContent = pickSpot ? '취소' : (c.track ? '스팟 다시 찍기' : '스팟 찍어 따라가기');
    if (!pickSpot && !trackBusy) $('assetTrackHint').textContent = c.track ? '찍은 지점을 따라 움직입니다. 끌면 지점에서 떨어진 거리가 바뀝니다.' : '';
  }
  const curAsset = () => { const sub = curSub(), c = sub && sub.cues[state.subCue]; return isAsset(c) ? c : null; };
  $('assetW').addEventListener('input', (e) => { const c = curAsset(); if (!c) return; c.w = Math.round(clamp(+e.target.value || 10, 2, 400) / 100 * wmBox().w); renderSubs(); });
  $('assetOp').addEventListener('input', (e) => { const c = curAsset(); if (!c) return; c.opacity = clamp((+e.target.value || 100) / 100, 0.05, 1); renderSubs(); });
  $('assetBlend').addEventListener('change', (e) => { const c = curAsset(); if (!c) return; commit(); c.blend = e.target.value; renderSubs(); });

  // the library: tiles to put on a layer at the playhead, upload, delete
  function renderAssetGrid() {
    const box = $('assetGrid'); box.innerHTML = '';
    if (!ASSETS.size) { box.innerHTML = '<p class="hint">올린 에셋이 없습니다. png, gif, mp4 같은 효과 파일을 올려 레이어에 얹을 수 있습니다.</p>'; return; }
    [...ASSETS.values()].sort((a, b) => b.id - a.id).forEach((a) => {
      const el = document.createElement('button'); el.type = 'button'; el.className = 'asset-tile'; el.dataset.id = a.id;
      el.title = a.name + ' · ' + a.width + 'x' + a.height + (a.duration ? ' · ' + a.duration.toFixed(1) + '초' : '');
      el.innerHTML = '<img src="' + a.thumb + '" alt="" loading="lazy"><span class="k">' + ({ image: 'IMG', gif: 'GIF', video: 'MP4' }[a.kind] || '') + '</span><span class="x" title="삭제">&#x2715;</span>';
      box.appendChild(el);
    });
  }
  $('assetGrid').addEventListener('click', async (e) => {
    const tile = e.target.closest('.asset-tile'); if (!tile) return;
    const id = +tile.dataset.id, a = ASSETS.get(id);
    if (e.target.classList.contains('x')) {
      const used = state.subtitles.some(s => s.cues.some(c => isAsset(c) && c.a === id));
      if (!confirm('에셋 "' + a.name + '"을 지웁니다.' + (used ? ' 이 편집에 쓰인 것도 함께 빠집니다.' : ''))) return;
      const csrf = MV.csrf(), body = new FormData(); if (csrf) body.append(csrf.name, csrf.hash);
      const res = await fetch(D.assetsUrl + '/' + id + '/delete', { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!res.ok) { flash('지우지 못했습니다.'); return; }
      ASSETS.delete(id);
      state.subtitles.forEach(s => { s.cues = s.cues.filter(c => !(isAsset(c) && c.a === id)); });
      state.subCue = -1; renderAssetGrid(); renderSubs(); renderCueTrack(true);
      return;
    }
    placeItem({ asset: id });
  });
  $('assetFile').addEventListener('change', async (e) => {
    const files = [...e.target.files]; e.target.value = '';
    for (const f of files) {
      $('assetStatus').textContent = '올리는 중: ' + f.name;
      const csrf = MV.csrf(), body = new FormData(); body.append('file', f); if (csrf) body.append(csrf.name, csrf.hash);
      try {
        const res = await fetch(D.assetsUrl, { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        let j = {}; try { j = await res.json(); } catch (err) {}
        if (MV.expired(res.status, j)) return;
        if (!res.ok || !j.ok) throw new Error(j.error || MV.httpError(res.status));
        ASSETS.set(j.item.id, j.item); renderAssetGrid();
        $('assetStatus').textContent = '';
      } catch (err) { $('assetStatus').textContent = f.name + ': ' + err.message; }
    }
  });
  renderAssetGrid();

  /* a spot on the picture, followed through the clip under it: the asset is pinned to it */
  // frame px (rotated, uncropped) <-> fractions of a clip's own stored frame. The other videos of the track are fitted
  // inside this video's frame with bars, then everything is turned and mirrored together.
  function fitOf(m) {
    const o = pool.get(m);
    if (m === D.id || !o || !o.width || !o.height) return { k: 1, ox: 0, oy: 0, w: D.width, h: D.height };
    const k = Math.min(D.width / o.width, D.height / o.height);
    return { k, ox: (D.width - o.width * k) / 2, oy: (D.height - o.height * k) / 2, w: o.width, h: o.height };
  }
  function toRaw(X, Y, m) {
    let U = X / SW(), V = Y / SH(), u, v; const t = state.transform;
    if (t.flipH) U = 1 - U; if (t.flipV) V = 1 - V;
    if (t.rotate === 90) { u = V; v = 1 - U; } else if (t.rotate === 180) { u = 1 - U; v = 1 - V; } else if (t.rotate === 270) { u = 1 - V; v = U; } else { u = U; v = V; }
    const f = fitOf(m);
    return { u: (u * D.width - f.ox) / (f.w * f.k), v: (v * D.height - f.oy) / (f.h * f.k) };
  }
  function fromRaw(u2, v2, m) {
    const f = fitOf(m), t = state.transform;
    const u = (f.ox + u2 * f.w * f.k) / D.width, v = (f.oy + v2 * f.h * f.k) / D.height;
    let U, V;
    if (t.rotate === 90) { U = 1 - v; V = u; } else if (t.rotate === 180) { U = 1 - u; V = 1 - v; } else if (t.rotate === 270) { U = v; V = 1 - u; } else { U = u; V = v; }
    if (t.flipH) U = 1 - U; if (t.flipV) V = 1 - V;
    return { x: U * SW(), y: V * SH() };
  }
  function setPickSpot(on) {
    pickSpot = on; stage.classList.toggle('pickspot', on);
    $('assetTrackHint').textContent = on ? '따라갈 지점을 미리보기에서 클릭하세요. 지금 보이는 프레임이 기준입니다.' : '';
    renderSubs();
  }
  $('btnAssetTrack').addEventListener('click', () => {
    const c = curAsset(); if (!c || trackBusy) return;
    if (!pickSpot && (playhead < c.start || playhead > c.end)) { pause(); seek(c.start); }
    setPickSpot(!pickSpot);
  });
  $('btnAssetUntrack').addEventListener('click', () => {
    const c = curAsset(); if (!c || !c.track) return;
    commit();
    const p = assetPos(c, playhead >= c.start && playhead <= c.end ? playhead : c.start);
    c.x = Math.round(p.x); c.y = Math.round(p.y); delete c.track;   // it stays where it is now
    renderSubs(); renderCueTrack(true);
  });
  stage.addEventListener('click', async (e) => {
    if (!pickSpot) return;
    e.preventDefault(); e.stopPropagation();
    const c = curAsset(); setPickSpot(false);
    if (!c) return;
    pause();
    const r = stage.getBoundingClientRect(), X = (e.clientX - r.left) / scale, Y = (e.clientY - r.top) / scale;
    const at = clamp(playhead, c.start, c.end), loc = locate(at), clip = loc.c;
    // the part of the item that lies on this clip is followed; beyond it the asset stays at the last place
    const from = clip.s + Math.max(0, c.start - clip.start), to = Math.min(clip.e, clip.s + (c.end - clip.start));
    const raw = toRaw(X, Y, clip.m);
    if (raw.u < 0 || raw.u > 1 || raw.v < 0 || raw.v > 1) { flash('영상 바깥입니다. 영상 안의 지점을 클릭하세요.'); return; }
    trackBusy = true; $('btnAssetTrack').disabled = true; $('assetTrackHint').textContent = '영상을 분석하는 중...';
    const csrf = MV.csrf();
    try {
      const res = await fetch(D.trackUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf ? csrf.hash : '' },
        body: JSON.stringify({ m: clip.m, x: raw.u, y: raw.v, at: loc.t, from, to }) });
      let j = {}; try { j = await res.json(); } catch (err) {}
      if (MV.expired(res.status, j)) return;
      if (!res.ok || !j.ok) throw new Error(j.error || MV.httpError(res.status));
      const pts = []; let lost = 0, prev = -1;
      j.pts.forEach((q) => {
        const dt = round3(clip.start + (q[0] - clip.s) - c.start);
        if (dt <= prev) return;
        const xy = fromRaw(q[1], q[2], clip.m);
        pts.push([dt, Math.round(xy.x), Math.round(xy.y)]); prev = dt; if (!q[3]) lost++;
      });
      if (pts.length < 2) throw new Error('추적 결과가 없습니다.');
      commit();
      c.track = { pts, ox: 0, oy: 0 };   // the asset sits on the spot; drag it to offset
      trackBusy = false;
      $('assetTrackHint').textContent = '';
      flash((j.engine === 'sam2' ? '대상을 ' : '지점을 ') + pts.length + '프레임 따라갔습니다.' + (lost > pts.length * 0.2 ? ' 놓친 구간이 많습니다: 무늬가 뚜렷한 곳을 찍으면 잘 따라갑니다.' : ''));
      renderSubs(); renderCueTrack(true);
    } catch (err) { $('assetTrackHint').textContent = '실패: ' + err.message; }
    trackBusy = false; $('btnAssetTrack').disabled = false; syncSubFields();
  }, true);
  let layerSig = '';
  function renderLayerTabs() {
    const sig = state.subtitles.length + ':' + state.subLayer;
    if (sig === layerSig) return;
    layerSig = sig;
    const box = $('subLayerTabs'); box.innerHTML = '';
    state.subtitles.forEach((_, i) => {
      const b = document.createElement('button'); b.type = 'button'; b.dataset.layer = i;
      b.textContent = '레이어 ' + (i + 1); b.classList.toggle('active', i === state.subLayer); box.appendChild(b);
    });
    if (state.subtitles.length < MAX_LAYERS) {
      const b = document.createElement('button'); b.type = 'button'; b.dataset.add = '1'; b.className = 'add';
      b.textContent = '+'; b.title = '레이어 추가 (최대 ' + MAX_LAYERS + '개)'; box.appendChild(b);
    }
    $('btnLayerDel').disabled = state.subtitles.length <= 1;
  }
  function syncSubFields() {
    renderLayerTabs();
    const sub = curSub(); if (!sub) return;
    const c = sub.cues[state.subCue], fx = isFx(c);
    $('subBody').hidden = fx;
    $('fxSel').hidden = !isEffect(c);
    if (isEffect(c)) $('fxType').value = c.fx;
    syncAssetFields(c);
    if (!fx) {
      const st = styleTarget();
      $('styleScope').textContent = st === sub ? '새 텍스트 기본값' : '선택한 텍스트';
      document.querySelectorAll('#subTemplate button').forEach(b => b.classList.toggle('active', b.dataset.t === st.template));
      document.querySelectorAll('#subPos button').forEach(b => b.classList.toggle('active', b.dataset.a === st.anchor));
      $('subFont').value = st.font; $('subSize').value = st.size; $('subColor').value = st.color;
      $('subX').value = Math.round(st.x); $('subY').value = Math.round(st.y);
    }
    renderCueList();
  }
  function renderCueList() {
    const sub = curSub(), list = $('cueList'); list.innerHTML = '';
    if (!sub) return;
    sub.cues.forEach((c, i) => {
      const el = document.createElement('div');
      el.className = 'cueitem' + (i === state.subCue ? ' selected' : '') + (isFx(c) ? ' fx' : '');
      el.innerHTML = `<span class="t">${tc(c.start, false)}</span><span class="x2">${isFx(c) ? '<b class="fxtag">' + (isAsset(c) ? '에셋' : '효과') + '</b> ' + escHtml(itemLabel(c)) : escHtml(c.text)}</span><span class="x" title="삭제">&#x2715;</span>`;
      el.addEventListener('click', (e) => {
        if (e.target.classList.contains('x')) { removeCue(state.subLayer, i); return; }
        selectCue(state.subLayer, i); pause(); seek(c.start);
      });
      list.appendChild(el);
    });
    const c = sub.cues[state.subCue], fx = isFx(c);
    $('cueFields').hidden = !c; $('cueTextField').hidden = !c || fx;
    $('btnStyleAll').disabled = !c || fx || sub.cues.filter(k => !isFx(k)).length < 2;
    if (c) {
      if (document.activeElement !== $('cueStart')) $('cueStart').value = tc(c.start, false);
      if (document.activeElement !== $('cueEnd')) $('cueEnd').value = tc(c.end, false);
      if (!fx) {
        if (document.activeElement !== $('cueText')) $('cueText').value = c.text;
        $('cueSrc').hidden = !c.src; $('cueSrc').textContent = c.src ? '원문: ' + c.src : '';
      }
    }
  }
  /* ---------- layer lanes on the timeline ---------- */
  const lanesBox = $('layerLanes');
  const MIN_CUE = 0.1;
  let cueSig = '';
  // rebuilding runs on every frame through renderSubs(), so skip it when nothing moved
  function renderCueTrack(force) {
    const sig = JSON.stringify([state.subtitles.map(s => s.cues.map(c => [c.start, c.end, c.text, c.fx, c.a, !!c.track, !!c.style])),
                                state.subLayer, state.subCue, Math.round(trackWidth())]);
    if (!force && sig === cueSig) return;
    cueSig = sig;
    while (lanesBox.children.length > state.subtitles.length) lanesBox.lastChild.remove();
    while (lanesBox.children.length < state.subtitles.length) {
      const tr = document.createElement('div'); tr.className = 'subtrack'; tr.dataset.layer = lanesBox.children.length;
      tr.innerHTML = '<span class="tl-label"></span><div class="cues"></div>';
      lanesBox.appendChild(tr);
    }
    state.subtitles.forEach((sub, li) => {
      const tr = lanesBox.children[li];
      tr.classList.toggle('current', li === state.subLayer);
      tr.firstChild.textContent = '레이어 ' + (li + 1);
      const layer = tr.lastChild; layer.innerHTML = '';
      sub.cues.forEach((c, ci) => {
        const el = document.createElement('div');
        el.className = 'cue' + (isFx(c) ? ' fx' : '') + (isAsset(c) ? ' asset' : '') + (li === state.subLayer && ci === state.subCue ? ' selected' : '');
        el.style.left = xOf(c.start) + 'px';
        el.style.width = Math.max(4, xOf(c.end) - xOf(c.start)) + 'px';
        el.dataset.i = ci;
        el.innerHTML = '<span></span><i data-h="s"></i><i data-h="e"></i>';
        el.firstChild.textContent = isAsset(c) ? '▣ ' + itemLabel(c) + (c.track ? ' · 추적' : '') : isFx(c) ? '✨ ' + itemLabel(c) : c.text;
        layer.appendChild(el);
      });
    });
    $('btnLayerAdd').disabled = state.subtitles.length >= MAX_LAYERS;
    // the timeline panel grows a lane per layer (up to 40% of the screen; past that it scrolls), and the preview
    // above gives up the room
    const add = Math.min((state.subtitles.length - 1) * 32, Math.max(0, innerHeight * 0.4 - 296)) + 'px';
    if (edRoot.style.getPropertyValue('--tl-add') !== add) { edRoot.style.setProperty('--tl-add', add); requestAnimationFrame(layoutStage); }
  }
  const edRoot = document.querySelector('.ed');
  function removeCue(li, ci) {
    const sub = state.subtitles[li]; if (!sub || !sub.cues[ci]) return;
    commit(); sub.cues.splice(ci, 1); state.subCue = -1; renderSubs(); renderCueTrack(true);
  }
  function selectCue(li, ci) {
    state.subLayer = li; state.subCue = ci;
    const tab = document.querySelector('.tab[data-tab=subtitle]');
    if (tab && activeTab() !== 'subtitle') tab.click();
    // move into the item, otherwise it would not be on screen to look at
    const c = state.subtitles[li] && state.subtitles[li].cues[ci];
    if (c && (playhead < c.start || playhead > c.end)) { pause(); seek(c.start); }
    renderSubs(); renderCueTrack(true);
  }
  function addLayer(silent) {
    if (state.subtitles.length >= MAX_LAYERS) { flash('레이어는 ' + MAX_LAYERS + '개까지입니다.'); return false; }
    if (!silent) commit();
    state.subtitles.push(defaultSub());
    state.subLayer = state.subtitles.length - 1; state.subCue = -1;
    renderSubs(); renderCueTrack(true);
    return true;
  }
  function delLayer() {
    if (state.subtitles.length <= 1) return;
    const sub = curSub();
    if (sub.cues.length && !confirm('레이어 ' + (state.subLayer + 1) + '의 항목 ' + sub.cues.length + '개를 함께 지웁니다. 계속할까요?')) return;
    commit();
    state.subtitles.splice(state.subLayer, 1);
    state.subLayer = Math.min(state.subLayer, state.subtitles.length - 1); state.subCue = -1;
    renderSubs(); renderCueTrack(true);
  }
  const freeAt = (sub, t) => !sub.cues.some(c => t >= c.start - 0.001 && t <= c.end);
  /** A new text (fx = undefined) or effect at t on layer li; false when the spot is taken or too narrow. */
  function addCueAt(li, t, fx, noCommit) {
    const sub = state.subtitles[li]; if (!sub) return false;
    const at = clamp(t, 0, Math.max(0, DUR - MIN_CUE));
    const hit = sub.cues.findIndex(c => at >= c.start && at <= c.end);
    if (hit >= 0) { if (!fx) selectCue(li, hit); return false; }   // the spot is taken: just select what is there
    const asset = fx && fx.asset ? ASSETS.get(fx.asset) : null;
    if (fx && fx.asset && !asset) return false;
    // a clip runs once through by default (it loops when the block is stretched), a picture stays 3 seconds
    let end = Math.min(DUR, at + (asset ? (asset.kind === 'image' ? 3 : clamp(asset.duration || 3, 0.5, 30)) : fx ? 1 : 2));
    sub.cues.forEach(c => { if (c.start > at && c.start < end) end = c.start; });
    if (end - at < MIN_CUE) { flash('넣을 자리가 좁습니다.'); return false; }
    if (!noCommit) commit();
    const box = wmBox();
    const cue = asset ? { kind: 'asset', a: asset.id, start: round3(at), end: round3(end), x: Math.round(box.w / 2), y: Math.round(box.h / 2),
                          w: Math.round(Math.min(box.w * 0.5, box.h * 0.5 * asset.width / Math.max(1, asset.height))), opacity: 1,
                          blend: asset.kind === 'video' ? 'screen' : 'normal' }   // an effect clip is usually shot on black
              : fx ? { kind: 'fx', fx, start: round3(at), end: round3(end) }
                   : { start: round3(at), end: round3(end), text: '텍스트', style: newTextStyle(sub) };
    sub.cues.push(cue);
    sub.cues.sort((a, b) => a.start - b.start);
    selectCue(li, sub.cues.indexOf(cue));
    if (!fx) { rememberStyle(cue.style); $('cueText').focus(); $('cueText').select(); }
    return true;
  }
  // at the playhead: the current layer if it is free there, else another free one, else a new layer
  function placeItem(fx) {
    const t = playhead, order = [state.subLayer].concat(state.subtitles.map((_, i) => i).filter(i => i !== state.subLayer));
    const li = order.find(i => freeAt(state.subtitles[i], t));
    if (li !== undefined) return addCueAt(li, t, fx);
    commit();
    if (!addLayer(true)) return false;
    return addCueAt(state.subLayer, t, fx, true);
  }
  function startCueDrag(li, ci, mode, e) {
    e.preventDefault(); e.stopPropagation(); pause(); commit();
    const sub = state.subtitles[li], c = sub.cues[ci];
    const t0 = tOf(localX(e)), s0 = c.start, e0 = c.end;
    // an item may not run into its neighbours on the same layer
    const lo = ci > 0 ? sub.cues[ci - 1].end : 0;
    const hi = ci + 1 < sub.cues.length ? sub.cues[ci + 1].start : DUR;
    const move = (ev) => {
      const d = tOf(clamp(localX(ev), 0, trackWidth())) - t0;
      if (mode === 'move') {
        let st = s0 + d;
        if (!ev.altKey) st = snapTime(st, -1);
        st = clamp(st, lo, hi - (e0 - s0));
        c.start = round3(st); c.end = round3(st + (e0 - s0));
      } else if (mode === 's') {
        let t = ev.altKey ? s0 + d : snapTime(s0 + d, -1);
        c.start = round3(clamp(t, lo, e0 - MIN_CUE));
      } else {
        let t = ev.altKey ? e0 + d : snapTime(e0 + d, -1);
        c.end = round3(clamp(t, s0 + MIN_CUE, hi));
      }
      renderCueTrack(true); renderSubs();
    };
    const up = () => {
      window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up);
      renderCueTrack(true); renderSubs();
    };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  }
  lanesBox.addEventListener('pointerdown', (e) => {
    if (e.button !== 0) return;
    const tr = e.target.closest('.subtrack'); if (!tr) return;
    const li = +tr.dataset.layer, cue = e.target.closest('.cue');
    if (!cue) {
      if (state.subLayer !== li) { state.subLayer = li; state.subCue = -1; renderCueTrack(true); syncSubFields(); }
      startScrub(e); return;
    }
    const ci = +cue.dataset.i;
    selectCue(li, ci);
    startCueDrag(li, ci, e.target.dataset.h || 'move', e);
  });
  lanesBox.addEventListener('dblclick', (e) => {
    const tr = e.target.closest('.subtrack'); if (!tr || e.target.closest('.cue')) return;
    addCueAt(+tr.dataset.layer, tOf(clamp(localX(e), 0, trackWidth())));
  });
  $('btnLayerAdd').addEventListener('click', () => addLayer());
  $('btnLayerDel').addEventListener('click', delLayer);
  $('subLayerTabs').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.add) { addLayer(); return; }
    state.subLayer = +b.dataset.layer; state.subCue = -1; renderSubs(); renderCueTrack(true);
  });
  $('subTemplate').addEventListener('click', (e) => {
    const b = e.target.closest('button'), st = styleTarget(); if (!b || !st) return;
    commit(); st.template = b.dataset.t; rememberStyle(st); renderSubs();
  });
  $('subPos').addEventListener('click', (e) => {
    const b = e.target.closest('button'), st = styleTarget(); if (!b || !st) return;
    commit();
    const box = wmBox(), pad = Math.round(Math.min(box.w, box.h) * 0.06);
    st.anchor = b.dataset.a;
    st.x = st.anchor.includes('w') ? pad : (st.anchor.includes('e') ? box.w - pad : Math.round(box.w / 2));
    st.y = st.anchor.startsWith('n') ? pad : (st.anchor.startsWith('s') ? box.h - pad : Math.round(box.h / 2));
    renderSubs();
  });
  $('subFont').addEventListener('change', (e) => { const st = styleTarget(); if (!st) return; commit(); st.font = e.target.value; rememberStyle(st); renderSubs(); });
  $('subSize').addEventListener('input', (e) => { const st = styleTarget(); if (!st) return; st.size = clamp(+e.target.value || 20, 8, 400); rememberStyle(st); renderSubs(); });
  $('subColor').addEventListener('input', (e) => { const st = styleTarget(); if (!st) return; st.color = e.target.value; rememberStyle(st); renderSubs(); });
  ['subX', 'subY'].forEach(id => $(id).addEventListener('change', () => {
    const st = styleTarget(); if (!st) return; commit();
    st.x = Math.round(+$('subX').value) || 0; st.y = Math.round(+$('subY').value) || 0; renderSubs();
  }));
  // copy the selected text's look onto every text of the layer, and onto new ones
  $('btnStyleAll').addEventListener('click', () => {
    const sub = curSub(), c = sub && sub.cues[state.subCue]; if (!c || !c.style) return;
    commit();
    sub.cues.forEach(other => { if (!isFx(other)) other.style = styleOf(c.style); });
    STYLE_KEYS.forEach(k => sub[k] = c.style[k]);
    renderSubs(); renderCueTrack(true); flash('이 레이어의 모든 텍스트에 적용했습니다.');
  });
  $('btnCueAdd').addEventListener('click', () => placeItem());
  $('fxPick').addEventListener('click', (e) => { const b = e.target.closest('button[data-fx]'); if (b) placeItem(b.dataset.fx); });
  $('fxType').addEventListener('change', (e) => {
    const sub = curSub(), c = sub && sub.cues[state.subCue]; if (!isEffect(c)) return;
    commit(); c.fx = e.target.value; renderSubs(); renderCueTrack(true);
  });
  /* auto subtitles: the server transcribes (two engines) and translates; the Korean lines land in this layer */
  let autosubTimer = 0;
  function autosubState(msg, busy) {
    $('autosubStatus').textContent = msg || '';
    $('btnAutosub').disabled = !!busy; $('autosubLang').disabled = !!busy;
    $('btnAutosub').textContent = busy ? '인식 중...' : '자동자막';
  }
  async function autosubStart() {
    if (!D.aiEnabled) { flash('AI 기능은 관리자 승인이 필요합니다.'); return; }
    if (!D.hasAudio && !confirm('이 영상에는 소리가 없습니다. 화면에 박힌 자막을 읽어서 번역할까요?')) return;
    const li = state.subLayer, cur = state.subtitles[li];
    const nText = cur ? cur.cues.filter(c => !isFx(c)).length : 0;
    if (nText && !confirm('레이어 ' + (li + 1) + '의 텍스트 ' + nText + '개를 자동 자막으로 바꿉니다 (효과는 그대로). 계속할까요?')) return;
    autosubState('요청 중...', true);
    const csrf = MV.csrf();
    try {
      const res = await fetch(D.submitUrl + '/autosub', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf ? csrf.hash : '' }, body: JSON.stringify({ lang: $('autosubLang').value }) });
      let j = {}; try { j = await res.json(); } catch (e) {}
      if (MV.expired(res.status, j)) return;
      if (!res.ok || !j.ok) throw new Error(j.error || MV.httpError(res.status));
      autosubPoll(j.job, li);
    } catch (err) { autosubState('실패: ' + err.message, false); }
  }
  function autosubPoll(jobId, li) {
    clearTimeout(autosubTimer);
    autosubTimer = setTimeout(async () => {
      try {
        const res = await fetch(D.submitUrl + '/autosub/' + jobId, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const j = await res.json();
        if (!res.ok) throw new Error(j.error || MV.httpError(res.status));
        if (j.status === 'failed') { autosubState('실패: ' + (j.error || '알 수 없는 오류'), false); return; }
        if (j.status !== 'done') {
          const step = j.progress < 40 ? '음성 인식' : j.progress < 70 ? (j.source === 'ocr' ? '화면 자막 읽기' : '교차 확인') : '번역';
          autosubState((j.status === 'queued' ? '대기 중' : step) + ' ' + j.progress + '%', true);
          autosubPoll(jobId, li); return;
        }
        const cues = (j.cues || []).filter(c => c.end - c.start >= 0.05 && c.text);
        if (!cues.length) { autosubState(j.source === 'ocr' ? '음성도 화면 자막도 찾지 못했습니다.' : '인식된 문장이 없습니다.', false); return; }
        commit();
        if (!state.subtitles[li]) state.subtitles[li] = defaultSub();
        const sub = state.subtitles[li];
        // the transcript runs on this video's clock: each line goes where the clip holding it sits in the sequence
        const keepFx = sub.cues.filter(isFx);
        sub.cues = [];
        cues.forEach((c) => {
          const clip = state.segments.find((k) => k.m === D.id && +c.start >= k.s - 0.001 && +c.start < k.e);
          if (!clip) return;
          const st = clip.start + (+c.start - clip.s), en = Math.min(clip.end, clip.start + (+c.end - clip.s));
          if (en - st >= 0.05) sub.cues.push({ start: +st.toFixed(3), end: +en.toFixed(3), text: String(c.text).slice(0, 200), src: String(c.src || '').slice(0, 200), style: styleOf(sub) });
        });
        if (!sub.cues.length) { sub.cues = keepFx; autosubState('인식된 문장이 편집 트랙의 클립 밖에 있습니다.', false); return; }
        // the effects stay; a line that would run into one gives way
        sub.cues = sub.cues.filter(c => !keepFx.some(f => c.start < f.end && c.end > f.start)).concat(keepFx);
        sub.cues.sort((a, b) => a.start - b.start);
        state.subCue = sub.cues.findIndex(c => !isFx(c));
        const langName = { en: '영어', ja: '일본어', zh: '중국어', vi: '베트남어', ko: '한국어', th: '태국어', id: '인도네시아어', es: '스페인어' }[j.language] || j.language || '';
        autosubState((j.source === 'ocr' ? '화면 자막 ' : '') + langName + ' ' + cues.length + '문장 · 내용을 확인한 뒤 저장하세요', false);
        renderSubs(); renderCueTrack(true); seek(sub.cues[0].start);
      } catch (e) { autosubState('실패: ' + e.message, false); }
    }, 1500);
  }
  $('btnAutosub').addEventListener('click', autosubStart);
  $('btnCueClear').addEventListener('click', () => {
    const sub = curSub(); if (!sub || !sub.cues.length) return;
    commit(); sub.cues = []; state.subCue = -1; renderSubs();
  });
  $('cueText').addEventListener('input', (e) => {
    const sub = curSub(), c = sub && sub.cues[state.subCue]; if (!c || isFx(c)) return;
    c.text = e.target.value; renderSubs();
  });
  ['cueStart', 'cueEnd'].forEach(id => $(id).addEventListener('change', () => {
    const sub = curSub(), c = sub && sub.cues[state.subCue]; if (!c) return; commit();
    const s = parseTc($('cueStart').value), e2 = parseTc($('cueEnd').value);
    if (s !== null) c.start = clamp(s, 0, DUR);
    if (e2 !== null) c.end = clamp(e2, c.start + 0.1, DUR);
    sub.cues.sort((a, b) => a.start - b.start);
    state.subCue = sub.cues.indexOf(c);
    renderSubs();
  }));

  /* ---------- watermark ---------- */
  const wmEl = $('wmPreview'), wmText = $('wmPreviewText');
  const wmBox = () => state.crop || { x: 0, y: 0, w: SW(), h: SH() };
  function defaultWatermark() {
    const b = wmBox(), pad = Math.round(Math.min(b.w, b.h) * 0.04);
    const base = { text: '', font: Object.keys(window.FONTS)[0] || 'pretendard', size: Math.max(12, Math.round(b.h * 0.05)),
      color: '#ffffff', opacity: 0.85, x: b.w - pad, y: b.h - pad, anchor: 'se', style: 'shadow' };
    // the watermark kept from last time: the size came as a fraction of the frame and
    // the position as an anchor, so it lands sensibly whatever this video's size is
    const pre = D.wmPreset;
    if (!pre || !pre.text) return base;
    const w = Object.assign(base, { text: pre.text, font: window.FONTS[pre.font] ? pre.font : base.font,
      size: clamp(Math.round(pre.sizeRatio * b.h), 8, 400), color: pre.color, opacity: pre.opacity,
      anchor: pre.anchor, style: pre.style });
    return Object.assign(w, anchorPoint(w.anchor));
  }
  // keep the watermark for next time; debounced, because dragging fires constantly
  let wmSaveTimer = 0, wmSaved = '';
  function saveWmPreset() {
    const w = state.watermark, b = wmBox();
    const pre = w && w.text.trim() !== ''
      ? { text: w.text, font: w.font, sizeRatio: +(w.size / b.h).toFixed(5),
          color: w.color, opacity: w.opacity, anchor: w.anchor, style: w.style }
      : null;
    const sig = JSON.stringify(pre);
    if (sig === wmSaved) return;
    clearTimeout(wmSaveTimer);
    wmSaveTimer = setTimeout(() => {
      wmSaved = sig;
      D.wmPreset = pre;
      const t = MV.csrf();
      fetch(D.wmPrefUrl, { method: 'POST', body: JSON.stringify(pre || {}),
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                   'X-CSRF-TOKEN': t ? t.hash : '' } }).catch(() => {});
    }, 800);
  }
  const loadedFonts = new Set();
  function ensureFont(key) {
    if (loadedFonts.has(key)) return;
    loadedFonts.add(key);
    const st = document.createElement('style');
    st.textContent = '@font-face{font-family:"wm-' + key + '";src:url("' + window.FONT_URL + key + '");font-display:swap}';
    document.head.appendChild(st);
  }
  function renderWatermark() {
    const w = state.watermark;
    wmEl.hidden = !w || !w.text;
    if (!w) return;
    ensureFont(w.font);
    const b = wmBox();
    wmText.textContent = w.text;
    wmEl.style.left = (b.x + w.x) * scale + 'px';
    wmEl.style.top = (b.y + w.y) * scale + 'px';
    const tx = w.anchor.includes('e') || ['n', 's', 'c'].includes(w.anchor) ? (w.anchor.includes('e') ? '-100%' : '-50%') : '0';
    const ty = w.anchor.startsWith('s') ? '-100%' : (['w', 'e', 'c'].includes(w.anchor) ? '-50%' : '0');
    wmEl.style.transform = 'translate(' + tx + ',' + ty + ')';
    wmEl.style.fontFamily = '"wm-' + w.font + '", sans-serif';
    wmEl.style.fontSize = (w.size * scale) + 'px';
    wmEl.style.color = w.color;
    wmEl.style.opacity = w.opacity;
    wmEl.style.pointerEvents = activeTab() === 'watermark' ? 'auto' : 'none';
    wmEl.classList.toggle('sel', activeTab() === 'watermark');
    const sw = Math.max(1, w.size * scale * 0.05);
    wmText.style.cssText = '';
    if (w.style === 'shadow') wmText.style.textShadow = sw + 'px ' + sw + 'px 0 rgba(0,0,0,.7)';
    else if (w.style === 'outline') { wmText.style.webkitTextStroke = Math.max(1, w.size * scale * 0.06) + 'px #000'; wmText.style.paintOrder = 'stroke fill'; }
    else if (w.style === 'box') { wmText.style.background = 'rgba(0,0,0,.55)'; wmText.style.padding = Math.max(2, w.size * scale * 0.2) + 'px ' + Math.max(3, w.size * scale * 0.28) + 'px'; }
    syncWmFields(); saveWmPreset();
  }
  function syncWmFields() {
    const w = state.watermark;
    $('wmOn').checked = !!w;
    ['wmText', 'wmFont', 'wmX', 'wmY', 'wmSize', 'wmColor', 'wmOpacity'].forEach(id => $(id).disabled = !w);
    if (!w) return;
    if (document.activeElement !== $('wmText')) $('wmText').value = w.text;
    $('wmFont').value = w.font;
    $('wmX').value = Math.round(w.x); $('wmY').value = Math.round(w.y);
    $('wmSize').value = w.size; $('wmColor').value = w.color;
    $('wmOpacity').value = Math.round(w.opacity * 100);
    $('wmOpacityVal').textContent = Math.round(w.opacity * 100) + '%';
    document.querySelectorAll('#wmPos button').forEach(b => b.classList.toggle('active', b.dataset.a === w.anchor));
    document.querySelectorAll('#wmStyle button').forEach(b => b.classList.toggle('active', b.dataset.s === w.style));
  }
  function anchorPoint(a) {
    const b = wmBox(), pad = Math.round(Math.min(b.w, b.h) * 0.04);
    const x = a.includes('w') ? pad : (a.includes('e') ? b.w - pad : Math.round(b.w / 2));
    const y = a.startsWith('n') ? pad : (a.startsWith('s') ? b.h - pad : Math.round(b.h / 2));
    return { x, y };
  }
  $('wmOn').addEventListener('change', (e) => {
    commit();
    state.watermark = e.target.checked ? defaultWatermark() : null;
    renderOverlay();
    if (e.target.checked) $('wmText').focus();
  });
  $('wmText').addEventListener('input', (e) => { if (!state.watermark) return; state.watermark.text = e.target.value; renderWatermark(); });
  $('wmText').addEventListener('change', () => commit());
  $('wmFont').addEventListener('change', (e) => { if (!state.watermark) return; commit(); state.watermark.font = e.target.value; renderWatermark(); });
  ['wmX', 'wmY', 'wmSize'].forEach(id => $(id).addEventListener('change', () => {
    const w = state.watermark; if (!w) return; commit();
    const b = wmBox();
    w.x = clamp(+$('wmX').value || 0, 0, b.w); w.y = clamp(+$('wmY').value || 0, 0, b.h);
    w.size = clamp(+$('wmSize').value || w.size, 8, 400);
    renderWatermark();
  }));
  $('wmColor').addEventListener('input', (e) => { if (!state.watermark) return; state.watermark.color = e.target.value; renderWatermark(); });
  $('wmColor').addEventListener('change', () => commit());
  $('wmOpacity').addEventListener('input', (e) => { if (!state.watermark) return; state.watermark.opacity = (+e.target.value) / 100; renderWatermark(); });
  $('wmOpacity').addEventListener('change', () => commit());
  $('wmPos').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b || !state.watermark) return;
    commit();
    state.watermark.anchor = b.dataset.a;
    Object.assign(state.watermark, anchorPoint(b.dataset.a));
    renderOverlay();
  });
  $('wmStyle').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b || !state.watermark) return;
    commit(); state.watermark.style = b.dataset.s; renderOverlay();
  });
  wmEl.addEventListener('pointerdown', (e) => {
    const w = state.watermark; if (!w || e.button !== 0) return;
    e.preventDefault(); e.stopPropagation();
    commit();
    const sx = e.clientX, sy = e.clientY, ox = w.x, oy = w.y, b = wmBox();
    const move = (ev) => {
      w.x = clamp(Math.round(ox + (ev.clientX - sx) / scale), 0, b.w);
      w.y = clamp(Math.round(oy + (ev.clientY - sy) / scale), 0, b.h);
      renderWatermark();
    };
    const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  });
  // any text on screen can be picked up and placed (outside the crop / mask and watermark tabs)
  subEls.forEach((el) => el.addEventListener('pointerdown', (e) => {
    const li = +el.dataset.layer, ci = +el.dataset.ci, sub = state.subtitles[li];
    const tab = activeTab();
    if (!sub || !sub.cues[ci] || e.button !== 0 || tab === 'screen' || tab === 'watermark') return;
    e.preventDefault(); e.stopPropagation(); pause();
    if (state.subLayer !== li || state.subCue !== ci || tab !== 'subtitle') selectCue(li, ci);
    commit();
    const target = styleTarget(); if (!target) return;
    const sx = e.clientX, sy = e.clientY, ox = target.x, oy = target.y, b = wmBox();
    const move = (ev) => {
      target.x = clamp(Math.round(ox + (ev.clientX - sx) / scale), 0, b.w);
      target.y = clamp(Math.round(oy + (ev.clientY - sy) / scale), 0, b.h);
      renderSubs();
    };
    const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  }));

  function syncCropFields() {
    $('cropOn').checked = !!state.crop;
    const c = state.crop || { x: 0, y: 0, w: SW(), h: SH() };
    $('cropX').value = c.x; $('cropY').value = c.y; $('cropW').value = c.w; $('cropH').value = c.h;
    [ 'cropX', 'cropY', 'cropW', 'cropH' ].forEach(id => $(id).disabled = !state.crop);
    document.querySelectorAll('#cropPresets button').forEach(b => b.classList.toggle('active', b.dataset.ar === state.cropAR));
  }
  const even = (v) => Math.round(v / 2) * 2;
  function normRect(r) {
    r.w = clamp(even(r.w), 2, SW()); r.h = clamp(even(r.h), 2, SH());
    r.x = clamp(even(r.x), 0, SW() - r.w); r.y = clamp(even(r.y), 0, SH() - r.h);
    return r;
  }
  function arValue(ar) { if (ar === 'src') return SW() / SH(); if (ar === 'free') return null; const [a, b] = ar.split(':').map(Number); return a / b; }
  function applyAR(r, ar, anchor) {
    const v = arValue(ar); if (!v) return normRect(r);
    // keep width, adjust height (or vice versa when it does not fit)
    let w = r.w, h = w / v;
    if (h > SH()) { h = SH(); w = h * v; }
    if (w > SW()) { w = SW(); h = w / v; }
    const cx = anchor ? anchor.x : r.x + r.w / 2, cy = anchor ? anchor.y : r.y + r.h / 2;
    return normRect({ x: cx - w / 2, y: cy - h / 2, w, h });
  }
  function setCropOn(on) {
    commit();
    if (on) { const r = { x: 0, y: 0, w: SW(), h: SH() }; state.crop = applyAR(r, state.cropAR); }
    else state.crop = null;
    renderOverlay();
  }
  $('cropOn').addEventListener('change', (e) => setCropOn(e.target.checked));
  $('cropPresets').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    state.cropAR = b.dataset.ar;
    if (!state.crop) { setCropOn(true); $('cropOn').checked = true; }
    else { commit(); state.crop = applyAR(state.crop, state.cropAR); }
    if (state.cropAR !== 'free' && state.crop) { // maximize within frame while keeping ratio
      const v = arValue(state.cropAR); let w = SW(), h = w / v; if (h > SH()) { h = SH(); w = h * v; }
      state.crop = normRect({ x: (SW() - w) / 2, y: (SH() - h) / 2, w, h });
    }
    renderOverlay();
  });
  ['cropX', 'cropY', 'cropW', 'cropH'].forEach(id => $(id).addEventListener('change', () => {
    if (!state.crop) return; commit();
    let r = { x: +$('cropX').value, y: +$('cropY').value, w: +$('cropW').value, h: +$('cropH').value };
    if (state.cropAR !== 'free') { const v = arValue(state.cropAR); if (id === 'cropH') r.w = r.h * v; else r.h = r.w / v; }
    state.crop = normRect(r); renderOverlay();
  }));
  /* ---------- rotation / flip ---------- */
  // Turning the frame moves every box and point with it, so nothing lands off screen.
  function remapAll(fr, fp) {
    if (state.crop) state.crop = normRect(Object.assign({}, state.crop, fr(state.crop)));
    state.masks = state.masks.map(m => Object.assign({}, m, m.style === 'track' ? fp(m) : fr(m)));
    if (state.watermark) Object.assign(state.watermark, fp(state.watermark));
    if (state.facetrack) Object.assign(state.facetrack, fp(state.facetrack));
    state.subtitles.forEach(sub => {
      if (!sub) return;
      Object.assign(sub, fp(sub));
      sub.cues.forEach(c => { if (c.style) Object.assign(c.style, fp(c.style)); if (c.kind === 'asset') { Object.assign(c, fp(c)); delete c.track; } });
    });
  }
  function turnBy(d) {
    const W = SW(), H = SH();   // the frame as it stands before the turn
    remapAll(
      (r) => d === 90 ? { x: H - r.y - r.h, y: r.x, w: r.h, h: r.w }
           : d === 180 ? { x: W - r.x - r.w, y: H - r.y - r.h }
           : { x: r.y, y: W - r.x - r.w, w: r.h, h: r.w },
      (p) => d === 90 ? { x: H - p.y, y: p.x }
           : d === 180 ? { x: W - p.x, y: H - p.y }
           : { x: p.y, y: W - p.x }
    );
  }
  function mirrorBy(axis) {
    const W = SW(), H = SH();
    remapAll(
      (r) => axis === 'h' ? { x: W - r.x - r.w } : { y: H - r.y - r.h },
      (p) => axis === 'h' ? { x: W - p.x, y: p.y } : { x: p.x, y: H - p.y }
    );
  }
  function syncTransform() {
    document.querySelectorAll('#rotPresets button[data-rot]').forEach(b => b.classList.toggle('active', +b.dataset.rot === state.transform.rotate));
    $('rotVal').textContent = state.transform.rotate + '\uB3C4';
    document.querySelectorAll('#flipBtns button').forEach(b => b.classList.toggle('active', !!state.transform['flip' + b.dataset.flip]));
  }
  $('rotPresets').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    const t = state.transform;
    // a single mirror reverses what a frame turn looks like on screen
    const flipped = t.flipH !== t.flipV;
    const swap = (a) => (flipped && a % 180 ? 360 - a : a);
    // the arrows turn the picture as it stands; only the first button is an absolute reset
    const frame = b.dataset.turn !== undefined ? swap(+b.dataset.turn) : (360 - t.rotate) % 360;
    if (!frame) return;
    commit();
    turnBy(swap(frame));   // coordinates follow the picture, not the frame
    t.rotate = (t.rotate + frame) % 360;
    syncTransform(); layoutStage();
  });
  $('flipBtns').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    const key = 'flip' + b.dataset.flip;
    commit();
    mirrorBy(b.dataset.flip.toLowerCase());
    state.transform[key] = !state.transform[key];
    syncTransform(); layoutStage();
  });

  $('btnCropCenter').addEventListener('click', () => { if (!state.crop) return; commit(); state.crop.x = even((SW() - state.crop.w) / 2); state.crop.y = even((SH() - state.crop.h) / 2); renderOverlay(); });
  $('btnCropReset').addEventListener('click', () => { commit(); state.crop = null; state.cropAR = 'free'; renderOverlay(); });

  function addMask(style) {
    commit();
    const w = even(SW() / 4), h = even(SH() / 4);
    state.masks.push(normRect({ x: (SW() - w) / 2, y: (SH() - h) / 2, w, h, style }));
    state.selectedMask = state.masks.length - 1; renderOverlay();
  }
  function removeMask(i) { commit(); state.masks.splice(i, 1); state.selectedMask = -1; renderOverlay(); }
  $('btnMaskBlack').addEventListener('click', () => addMask('black'));
  $('btnMaskBlur').addEventListener('click', () => addMask('blur'));
  $('eraseQuality').addEventListener('change', (e) => state.erase.quality = e.target.value);
  $('btnMaskFill').addEventListener('click', () => addMask('fill'));
  $('btnMaskAi').addEventListener('click', () => addMask('ai'));
  let pickTrack = false;
  const trackHint = (msg) => { const el = $('trackHint'); el.textContent = msg; el.hidden = !msg; };
  $('btnMaskTrack').addEventListener('click', () => {
    pickTrack = !pickTrack;
    if (pickTrack && pickFace) setPickFace(false);
    $('btnMaskTrack').classList.toggle('active', pickTrack);
    overlay.classList.toggle('picking', pickTrack);
    trackHint(pickTrack ? '지울 대상을 미리보기에서 클릭하세요. 지금 보이는 프레임이 기준입니다.' : '');
  });
  overlay.addEventListener('click', (e) => {
    if (!pickTrack) return;
    e.preventDefault(); e.stopPropagation();
    const r = overlay.getBoundingClientRect();
    commit();
    state.masks.push({
      style: 'track',
      x: Math.round((e.clientX - r.left) / scale),
      y: Math.round((e.clientY - r.top) / scale),
      at: +playhead.toFixed(3),
    });
    pickTrack = false;
    $('btnMaskTrack').classList.remove('active');
    overlay.classList.remove('picking');
    trackHint('');
    state.selectedMask = -1; renderOverlay();
  }, true);
  /* ---------- face track ---------- */
  let pickFace = false;
  const FACE_DEF = { aspect: '9:16', zoom: 1.5, smooth: 0, edge: 'blur', anchor: 'center' };
  const FACE_AR = { '9:16': 9 / 16, '4:5': 4 / 5, '1:1': 1, '16:9': 16 / 9 };
  function setPickFace(on) {
    pickFace = on;
    if (on && pickTrack) $('btnMaskTrack').click();
    $('btnFacePick').classList.toggle('active', on);
    overlay.classList.toggle('picking', on || pickTrack);
    syncFace();
  }
  /** The window as it will sit on the clicked frame, inside the crop when there is one. */
  function faceWindow(f) {
    const b = state.crop || { x: 0, y: 0, w: SW(), h: SH() };
    const ar = FACE_AR[f.aspect] || b.w / b.h;
    let bw = b.w, bh = b.w / ar; if (bh > b.h) { bh = b.h; bw = bh * ar; }
    const w = bw / f.zoom, h = bh / f.zoom;
    let x = f.x - w / 2, y = f.y - h * (f.anchor === 'upper' ? 0.35 : 0.5);
    return { x, y, w, h };
  }
  function renderFace() {
    const f = state.facetrack, show = !!f && activeTab() === 'screen';
    $('faceWin').hidden = $('faceDot').hidden = !show;
    if (!show) return;
    placeRect($('faceWin'), faceWindow(f));
    $('faceDot').style.left = f.x * scale + 'px'; $('faceDot').style.top = f.y * scale + 'px';
  }
  function syncFace() {
    const f = state.facetrack;
    $('btnFaceClear').disabled = !f;
    $('faceOpts').classList.toggle('off', !f);
    const o = f || FACE_DEF;
    document.querySelectorAll('#faceAspect button').forEach(b => b.classList.toggle('active', b.dataset.ar === o.aspect));
    $('faceZoom').value = o.zoom; $('faceZoomVal').textContent = (+o.zoom).toFixed(1) + '\uBC30';
    $('faceSmooth').value = o.smooth; $('faceSmoothVal').textContent = +o.smooth ? o.smooth : '\uACE0\uC815';
    $('faceEdge').value = o.edge === 'black' ? 'black' : 'blur'; $('faceAnchor').value = o.anchor || 'center';
    $('faceStatus').textContent = pickFace ? '따라갈 얼굴을 미리보기에서 클릭하세요. 얼굴이 잘 보이는 프레임을 고르면 정확합니다.'
      : f ? '지정됨: ' + tc(f.at) + ' 프레임의 얼굴. 노란 점선이 이 프레임에서 잘릴 화면입니다.'
      : '따라갈 인물의 얼굴을 지정하면 그 얼굴이 화면 가운데에 오도록 프레임마다 화면을 옮깁니다.';
  }
  function setFace(k, v) { if (!state.facetrack) return; state.facetrack[k] = v; syncFace(); renderFace(); }
  $('btnFacePick').addEventListener('click', () => setPickFace(!pickFace));
  $('btnFaceClear').addEventListener('click', () => { commit(); state.facetrack = null; setPickFace(false); renderFace(); });
  $('faceAspect').addEventListener('click', (e) => { const b = e.target.closest('button'); if (b) setFace('aspect', b.dataset.ar); });
  $('faceZoom').addEventListener('input', (e) => setFace('zoom', +e.target.value));
  $('faceSmooth').addEventListener('input', (e) => setFace('smooth', +e.target.value));
  $('faceEdge').addEventListener('change', (e) => setFace('edge', e.target.value));
  $('faceAnchor').addEventListener('change', (e) => setFace('anchor', e.target.value));
  overlay.addEventListener('click', (e) => {
    if (!pickFace) return;
    e.preventDefault(); e.stopPropagation();
    const r = overlay.getBoundingClientRect();
    commit();
    state.facetrack = Object.assign({}, state.facetrack || FACE_DEF, {
      x: Math.round((e.clientX - r.left) / scale),
      y: Math.round((e.clientY - r.top) / scale),
      at: +playhead.toFixed(3),
    });
    setPickFace(false); renderFace();
  }, true);
  syncFace();

  const MASK_LABEL = { black: '검정', blur: '블러', fill: '배경 채우기', ai: 'AI 지우기', track: '대상 추적' };
  function renderMaskList() {
    const list = $('maskList'); list.innerHTML = '';
    state.masks.forEach((m, i) => {
      const el = document.createElement('div'); el.className = 'maskitem' + (i === state.selectedMask ? ' selected' : '');
      const desc = m.style === 'track'
        ? `${m.x},${m.y} · ${MV.fmtDur(m.at)} 지점`
        : `${m.w}x${m.h} @ ${m.x},${m.y}`;
      el.innerHTML = `<span>${MASK_LABEL[m.style] || m.style} ${desc}</span><span class="x" title="삭제">&#x2715;</span>`;
      el.addEventListener('click', (e) => { if (e.target.classList.contains('x')) removeMask(i); else { state.selectedMask = i; renderOverlay(); } });
      list.appendChild(el);
    });
    const f = $('maskFields');
    f.hidden = state.selectedMask < 0 || state.masks[state.selectedMask]?.style === 'track';
    if (state.selectedMask >= 0) { const m = state.masks[state.selectedMask]; $('maskX').value = m.x; $('maskY').value = m.y; $('maskW').value = m.w; $('maskH').value = m.h; }
  }
  ['maskX', 'maskY', 'maskW', 'maskH'].forEach(id => $(id).addEventListener('change', () => {
    const i = state.selectedMask; if (i < 0 || state.masks[i].style === 'track') return; commit();
    const m = state.masks[i]; state.masks[i] = normRect({ x: +$('maskX').value, y: +$('maskY').value, w: +$('maskW').value, h: +$('maskH').value, style: m.style }); renderOverlay();
  }));

  // rect drag / resize (crop and masks)
  overlay.addEventListener('pointerdown', (e) => {
    const rectEl = e.target.closest('.rect'); if (!rectEl || e.button !== 0) return;
    e.preventDefault(); e.stopPropagation();
    const isCrop = rectEl.classList.contains('crop');
    const idx = isCrop ? -1 : +rectEl.dataset.i;
    if (!isCrop && state.selectedMask !== idx) { state.selectedMask = idx; renderOverlay(); }
    const handle = e.target.dataset.h || null;
    const get = () => isCrop ? state.crop : state.masks[idx];
    const start = { ...get() }; const sx = e.clientX, sy = e.clientY;
    const ar = isCrop ? arValue(state.cropAR) : null;
    commit();
    const move = (ev) => {
      const dx = (ev.clientX - sx) / scale, dy = (ev.clientY - sy) / scale;
      let r = { ...start };
      if (!handle) { r.x = start.x + dx; r.y = start.y + dy; r.w = start.w; r.h = start.h; r.x = clamp(r.x, 0, SW() - r.w); r.y = clamp(r.y, 0, SH() - r.h); }
      else {
        if (handle.includes('e')) r.w = start.w + dx;
        if (handle.includes('s')) r.h = start.h + dy;
        if (handle.includes('w')) { r.x = start.x + dx; r.w = start.w - dx; }
        if (handle.includes('n')) { r.y = start.y + dy; r.h = start.h - dy; }
        r.w = Math.max(16, r.w); r.h = Math.max(16, r.h);
        if (ar) {
          if (handle === 'n' || handle === 's') r.w = r.h * ar; else r.h = r.w / ar;
          if (handle.includes('w')) r.x = start.x + start.w - r.w;
          if (handle.includes('n')) r.y = start.y + start.h - r.h;
        }
        if (r.x < 0) { if (ar) { r.w += r.x; r.h = r.w / ar; } else r.w += r.x; r.x = 0; }
        if (r.y < 0) { if (ar) { r.h += r.y; r.w = r.h * ar; } else r.h += r.y; r.y = 0; }
        if (r.x + r.w > SW()) { r.w = SW() - r.x; if (ar) r.h = r.w / ar; }
        if (r.y + r.h > SH()) { r.h = SH() - r.y; if (ar) r.w = r.h * ar; }
      }
      r = normRect(r); if (!isCrop) r.style = start.style;
      if (isCrop) state.crop = r; else state.masks[idx] = r;
      if (isCrop) placeRect(cropRect, r); else placeRect(rectEl, r);
      syncCropFields(); if (!isCrop) renderMaskList();
    };
    const up = () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up); renderOverlay(); };
    window.addEventListener('pointermove', move); window.addEventListener('pointerup', up);
  });

  /* ---------- output / speed ---------- */
  $('speedPresets').addEventListener('click', (e) => { const b = e.target.closest('button'); if (!b) return; state.speed = +b.dataset.speed; document.querySelectorAll('#speedPresets button').forEach(x => x.classList.toggle('active', x === b)); renderSegList(); });

  $('sharpenPresets').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    state.enhance.sharpen = b.dataset.sharpen;
    document.querySelectorAll('#sharpenPresets button').forEach(x => x.classList.toggle('active', x === b));
    $('denoise').disabled = state.enhance.sharpen === 'off';
    document.querySelectorAll('#smoothPresets button').forEach(x => x.classList.toggle('active', x.dataset.smooth === state.smooth));
    document.querySelectorAll('#restorePresets button').forEach(x => x.classList.toggle('active', x.dataset.restore === state.restore.mode));
    document.querySelectorAll('#expandPresets button').forEach(x => x.classList.toggle('active', +x.dataset.w === state.expand.w && +x.dataset.h === state.expand.h));
    $('eraseQuality').value = state.erase.quality;
    $('restoreModel').value = state.restore.model;
    $('restoreModelRow').hidden = state.restore.mode === 'off';
  });
  $('denoise').addEventListener('change', (e) => state.enhance.denoise = e.target.checked);
  $('restorePresets').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    state.restore.mode = b.dataset.restore;
    document.querySelectorAll('#restorePresets button').forEach(x => x.classList.toggle('active', x === b));
    $('restoreModelRow').hidden = state.restore.mode === 'off';
  });
  $('restoreModel').addEventListener('change', (e) => state.restore.model = e.target.value);
  $('expandPresets').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    state.expand = { w: +b.dataset.w, h: +b.dataset.h };
    document.querySelectorAll('#expandPresets button').forEach(x => x.classList.toggle('active', x === b));
  });
  $('smoothPresets').addEventListener('click', (e) => {
    const b = e.target.closest('button'); if (!b) return;
    state.smooth = b.dataset.smooth;
    document.querySelectorAll('#smoothPresets button').forEach(x => x.classList.toggle('active', x === b));
  });
  $('outFormat').addEventListener('change', (e) => { state.output.format = e.target.value; syncOutputFields(); });
  $('outAudio').addEventListener('change', (e) => { state.output.audio = e.target.value; state.keepAudio = e.target.value !== 'none'; });
  $('outHeight').addEventListener('change', (e) => state.output.height = +e.target.value);
  // background music replaces the source audio; picking one while on 무음 turns audio back on
  function syncBgm() {
    const sel = $('outBgm');
    if (![...sel.options].some(o => +o.value === +state.output.bgm)) state.output.bgm = 0;
    sel.value = String(state.output.bgm || 0);
    const opt = sel.selectedOptions[0], url = opt && opt.dataset.url;
    $('bgmPreviewRow').hidden = !url;
    if (url && $('bgmPreview').getAttribute('src') !== url) { $('bgmPreview').src = url; }
    if (!url) { $('bgmPreview').pause(); $('bgmPreview').removeAttribute('src'); }
  }
  $('outBgm').addEventListener('change', (e) => {
    state.output.bgm = +e.target.value || 0;
    if (state.output.bgm && state.output.audio === 'none') { state.output.audio = 'auto'; state.keepAudio = true; }
    syncOutputFields();
  });
  $('outQuality').addEventListener('change', (e) => state.output.quality = e.target.value);
  // a container takes only some codecs, and a source without sound takes none
  const AUDIO_OK = { mp4: ['auto', 'aac', 'mp3'], webm: ['auto', 'opus'], gif: [] };
  function syncOutputFields() {
    document.querySelectorAll('#speedPresets button').forEach(x => x.classList.toggle('active', +x.dataset.speed === state.speed));
    $('outFormat').value = state.output.format; $('outHeight').value = String(state.output.height); $('outQuality').value = state.output.quality;
    syncBgm();
    const ok = AUDIO_OK[state.output.format] || [];
    const silent = !D.hasAudio || !ok.length;
    if (silent) state.output.audio = 'none';
    else if (!ok.includes(state.output.audio) && state.output.audio !== 'none') state.output.audio = 'auto';
    state.keepAudio = state.output.audio !== 'none';
    document.querySelectorAll('#outAudio option').forEach(o => {
      o.disabled = silent ? o.value !== 'none' : (o.value !== 'none' && !ok.includes(o.value));
    });
    $('outAudio').value = state.output.audio;
    $('outAudio').disabled = silent;
    $('audioHint').textContent = !D.hasAudio ? '원본에 소리가 없어 무음으로 나갑니다.'
      : (state.output.format === 'gif' ? 'GIF에는 소리를 넣을 수 없습니다.'
      : '자동은 MP4면 AAC, WebM이면 Opus로 넣습니다. 속도를 바꾸면 오디오도 피치를 맞춰 따라갑니다. 무음은 소리를 넣지 않습니다.');
    document.querySelectorAll('#sharpenPresets button').forEach(x => x.classList.toggle('active', x.dataset.sharpen === state.enhance.sharpen));
    $('denoise').checked = state.enhance.denoise;
    $('denoise').disabled = state.enhance.sharpen === 'off';
  }

  /* ---------- submit / job polling ---------- */
  let pollTimer = 0;
  function params() { return { clips: clipList(state.segments, true), bin: clipList(state.bin), transform: state.transform, crop: state.crop, cropAR: state.cropAR, masks: state.masks, watermark: state.watermark, speed: state.speed, enhance: state.enhance, subtitles: state.subtitles.filter(l => l && l.cues.length), smooth: state.smooth, restore: state.restore, expand: state.expand, erase: state.erase, facetrack: state.facetrack, keepAudio: state.keepAudio, output: state.output }; }
  async function submit() {
    const csrf = MV.csrf();
    const box = $('jobBox'); box.hidden = false; box.classList.remove('done'); $('jobLinks').hidden = true; $('jobError').hidden = true;
    $('jobStatus').textContent = '요청 중...'; $('jobPct').textContent = ''; $('jobBar').style.width = '0%';
    $('btnSave').disabled = $('btnSave2').disabled = true;
    const outTab = document.querySelector('.tab[data-tab=output]');
    document.querySelectorAll('.tab').forEach(t => t.classList.toggle('active', t === outTab));
    document.querySelectorAll('.panel').forEach(p => p.classList.toggle('active', p.dataset.panel === 'output'));
    openSheet(); renderOverlay();
    try {
      const res = await fetch(D.submitUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf ? csrf.hash : '' }, body: JSON.stringify(params()) });
      let j = {}; try { j = await res.json(); } catch (e) {}
      if (MV.expired(res.status, j)) return;   // session gone: the browser is already leaving
      if (!res.ok || !j.ok) throw new Error(j.error || MV.httpError(res.status));
      poll(j.job.id);
    } catch (err) { showJobError(err.message); }
  }
  function poll(id) {
    clearTimeout(pollTimer);
    pollTimer = setTimeout(async () => {
      try {
        const res = await fetch(D.jobsUrl + '/' + id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const j = (await res.json()).job;
        const label = { queued: '대기 중 (워커 대기)', running: '처리 중', done: '완료', failed: '실패' }[j.status] || j.status;
        $('jobStatus').textContent = label; $('jobPct').textContent = j.progress + '%'; $('jobBar').style.width = j.progress + '%';
        if (j.status === 'done') { $('jobBox').classList.add('done'); $('jobLinks').hidden = false; $('jobResultLink').href = D.libraryUrl + '/' + j.result_media_id; $('btnSave').disabled = $('btnSave2').disabled = false; return; }
        if (j.status === 'failed') { showJobError(j.error || '알 수 없는 오류'); return; }
        poll(id);
      } catch (e) { showJobError(e.message); }
    }, 1000);
  }
  function showJobError(msg) { $('jobStatus').textContent = '실패'; const e = $('jobError'); e.hidden = false; e.textContent = msg; $('btnSave').disabled = $('btnSave2').disabled = false; }
  $('btnSave').addEventListener('click', submit); $('btnSave2').addEventListener('click', submit);

  /* ---------- misc ---------- */
  let flashTimer = 0;
  function flash(msg) { let el = document.getElementById('flash'); if (!el) { el = document.createElement('div'); el.id = 'flash'; el.style.cssText = 'position:fixed;left:50%;bottom:260px;transform:translateX(-50%);background:rgba(0,0,0,.8);color:#fff;padding:8px 14px;border-radius:8px;font-size:13px;z-index:99;pointer-events:none;transition:opacity .3s'; document.body.appendChild(el); } el.textContent = msg; el.style.opacity = 1; clearTimeout(flashTimer); flashTimer = setTimeout(() => el.style.opacity = 0, 1800); }
  function renderAll() { renderSegments(); renderBin(); renderMarks(); renderPlayhead(); renderOverlay(); }

  /* ---------- init ---------- */
  stripEl.hidden = true;   // each clip carries its own piece of filmstrip
  reflow();
  if (!state.subtitles.length) state.subtitles = [defaultSub()];   // one layer to start with; + adds up to MAX_LAYERS
  syncOutputFields();
  // the buttons of a reopened edit (media.last_edit) show what the state holds
  document.querySelectorAll('#sharpenPresets button').forEach(x => x.classList.toggle('active', x.dataset.sharpen === state.enhance.sharpen));
  $('denoise').checked = !!state.enhance.denoise; $('denoise').disabled = state.enhance.sharpen === 'off';
  document.querySelectorAll('#smoothPresets button').forEach(x => x.classList.toggle('active', x.dataset.smooth === state.smooth));
  document.querySelectorAll('#restorePresets button').forEach(x => x.classList.toggle('active', x.dataset.restore === state.restore.mode));
  document.querySelectorAll('#expandPresets button').forEach(x => x.classList.toggle('active', +x.dataset.w === state.expand.w && +x.dataset.h === state.expand.h));
  $('eraseQuality').value = state.erase.quality; $('restoreModel').value = state.restore.model; $('restoreModelRow').hidden = state.restore.mode === 'off';
  syncTransform(); layoutStage(); layoutTimeline(); renderAll();
  if (D.resumed) flash('마지막 편집 상태를 불러왔습니다.');
})();
