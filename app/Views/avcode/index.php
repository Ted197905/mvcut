<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<style>
main.avc { max-width: none; padding: 16px 20px 80px; }
.avc-bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 12px; }
.avc-bar input { width: 220px; font: inherit; font-size: 16px; padding: 8px 12px; border: 1px solid var(--separator); border-radius: 10px; background: var(--bg-elev); color: var(--label); }
.avc-st { font-size: 13px; color: var(--label2); }
.avc-info { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 12px; margin-bottom: 12px; }
.avc-box { background: var(--bg-elev); box-shadow: var(--shadow-sm); border-radius: 14px; padding: 12px 14px; min-width: 0; }
.avc-box h3 { margin: 0 0 8px; font-size: 13px; color: var(--label2); font-weight: 600; }
.avc-box pre { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; font: inherit; font-size: 14px; line-height: 1.6; max-height: 360px; overflow: auto; }
.avc-tr1 { padding: 2px 10px; font-size: 12px; margin-left: 8px; }
.avc-pick { display: inline-flex; gap: 6px; align-items: center; cursor: pointer; }
.avc-rowwrap { display: flex; align-items: flex-start; gap: 4px; }
.avc-rowwrap > label { flex: 0 0 150px; display: flex; gap: 6px; align-items: center; padding: 9px 0 0 8px; font-size: 11px; color: var(--label2); cursor: pointer; }
.avc-rowwrap > .avc-row { flex: 1; min-width: 0; }
.avc-row b i { font-style: normal; font-weight: 400; font-size: 11px; padding: 0 6px; border-radius: 999px; background: rgba(52,199,89,.18); color: #1f8a3b; }
.avc-edit { border: 0; background: none; color: var(--label2); cursor: pointer; font-size: 12px; text-decoration: underline; white-space: nowrap; padding-top: 10px; }
.avc-hand { flex: 1; display: grid; grid-template-columns: 150px 1fr auto auto; gap: 10px; align-items: start; padding: 8px 10px; }
.avc-hand b { font-weight: 600; font-size: 12px; color: var(--label2); } .avc-hand textarea { width: 100%; font: inherit; font-size: 14px; padding: 6px 8px; }
#avcHist a { cursor: pointer; }
.avc-tabs { display: flex; gap: 6px; margin: -4px 0 14px; }
.avc-tabs button { border: 0; background: rgba(127,127,127,.14); color: var(--label2); border-radius: 8px; padding: 6px 16px; font: inherit; font-size: 14px; cursor: pointer; }
.avc-tabs button.on { background: var(--blue); color: #fff; font-weight: 600; }
[data-body][hidden] { display: none; }
.avc-nfo textarea { width: min(720px, 100%); font: inherit; font-size: 14px; padding: 8px 12px; border: 1px solid var(--separator); border-radius: 10px; background: var(--bg-elev); color: var(--label); }
.lb-r .dp-f { grid-template-columns: 1fr auto auto auto auto auto; }
.lb-sub { font-size: 12px; color: #1f8a3b; overflow-wrap: anywhere; padding: 1px 0; }
.lb-az { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; font-size: 13px; color: var(--label2); margin: 6px 0; }
.lb-az button { border: 1px solid var(--separator); background: none; color: inherit; border-radius: 6px; min-width: 28px; padding: 3px 7px; cursor: pointer; font-size: 13px; }
.lb-az button.on { background: var(--blue); border-color: var(--blue); color: #fff; } .lb-az button:disabled { opacity: .35; cursor: default; }
.lb-r { border-top: 1px solid var(--separator); padding: 8px 2px; display: grid; grid-template-columns: 150px 1fr auto; gap: 4px 12px; font-size: 13px; align-items: baseline; }
.lb-r a { font-weight: 600; font-size: 14px; cursor: pointer; } .lb-r .t { overflow-wrap: anywhere; } .lb-r .a { color: var(--label2); }
.lb-r .f { grid-column: 2 / 4; color: var(--label2); overflow-wrap: anywhere; } .lb-r button { border: 0; background: none; color: var(--label2); cursor: pointer; font-size: 13px; text-decoration: underline; }
.lb-r .tag { font-size: 11px; padding: 0 6px; border-radius: 999px; background: rgba(127,127,127,.15); color: var(--label2); margin-left: 4px; font-weight: 400; }
.dp-sec { font-size: 13px; color: var(--label2); margin: 10px 0 6px; display: flex; gap: 10px; align-items: center; }
.dp-items { display: flex; flex-wrap: wrap; gap: 6px; min-height: 30px; }
.dp-it { display: inline-flex; gap: 8px; align-items: center; background: var(--fill, rgba(127,127,127,.14)); border-radius: 8px; padding: 5px 6px 5px 10px; font-size: 13px; }
.dp-it button { border: 0; background: none; color: var(--label2); cursor: pointer; font-size: 14px; line-height: 1; }
.dp-items em { font-style: normal; font-size: 13px; color: var(--label2); padding: 5px 0; }
.dp-pick { border: 1px solid var(--separator); border-radius: 10px; padding: 10px; margin-top: 10px; }
.dp-pick-h { font-size: 13px; display: flex; gap: 10px; } .dp-pick-h span { color: var(--label2); overflow-wrap: anywhere; }
.dp-pick-l { max-height: 260px; overflow: auto; margin-top: 8px; }
.dp-pick-l div { padding: 5px 8px; font-size: 13px; cursor: pointer; border-radius: 6px; } .dp-pick-l div:hover { background: rgba(127,127,127,.14); }
.dp-g { border-top: 1px solid var(--separator); padding: 10px 2px; }
.dp-g h4 { margin: 0 0 6px; font-size: 14px; } .dp-g h4 span { font-weight: 400; color: var(--label2); font-size: 12px; margin-left: 6px; }
.dp-f { display: grid; grid-template-columns: 1fr auto auto auto auto; align-items: center; gap: 12px; font-size: 13px; padding: 2px 0; }
.dp-f span:first-child { overflow-wrap: anywhere; } .dp-f input { width: 100%; font: inherit; padding: 3px 6px; } .dp-f button[data-ren], .dp-f button[data-find] { color: var(--label2); }
.dp-c { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 13px; color: var(--label2); padding: 2px 0 6px; }
.dp-f button { border: 0; background: none; color: #e5484d; cursor: pointer; font-size: 13px; text-decoration: underline; } .dp-f.gone { opacity: .45; text-decoration: line-through; }
.dp-f span:nth-child(2) { text-align: right; color: var(--label2); white-space: nowrap; }
.avc-frames { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 12px; }
.avc-frames .avc-box { padding: 8px; }
.avc-frames h3 { display: flex; gap: 8px; align-items: baseline; }
.avc-frames h3 a { font-weight: 400; color: var(--blue); font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.avc-copy { margin-bottom: 12px; }
.avc-copy[hidden] { display: none; }
.avc-row { display: grid; grid-template-columns: 150px 1fr; gap: 10px; align-items: start; width: 100%; padding: 8px 10px; border: 0; border-radius: 8px; background: none; color: var(--label); font: inherit; font-size: 14px; line-height: 1.5; text-align: left; cursor: pointer; }
.avc-row:hover { background: var(--fill, rgba(127,127,127,.12)); }
.avc-row b { font-weight: 600; font-size: 12px; color: var(--label2); padding-top: 2px; }
.avc-row span { overflow-wrap: anywhere; white-space: pre-wrap; }
.avc-row.done b::after { content: ' - 복사됨'; color: var(--blue); }
.avc-cover { margin-bottom: 12px; }
.avc-cover[hidden] { display: none; }
.avc-crop { position: relative; display: inline-block; max-width: 100%; line-height: 0; touch-action: none; user-select: none; cursor: crosshair; }
.avc-crop img { max-width: 100%; max-height: 70vh; border-radius: 8px; -webkit-user-drag: none; }
.avc-sel { position: absolute; border: 2px solid #fff; box-shadow: 0 0 0 9999px rgba(0,0,0,.5); cursor: move; box-sizing: border-box; }
.avc-sel i { position: absolute; width: 16px; height: 16px; background: #fff; border: 1px solid #0006; border-radius: 50%; }
.avc-sel i[data-h=nw] { left: -9px; top: -9px; cursor: nwse-resize; } .avc-sel i[data-h=ne] { right: -9px; top: -9px; cursor: nesw-resize; }
.avc-sel i[data-h=sw] { left: -9px; bottom: -9px; cursor: nesw-resize; } .avc-sel i[data-h=se] { right: -9px; bottom: -9px; cursor: nwse-resize; }
.avc-cropwrap { overflow: hidden; border-radius: 8px; display: inline-block; max-width: 100%; }
.avc-refs { display: flex; gap: 6px 18px; flex-wrap: wrap; margin: -4px 4px 12px; font-size: 13px; }
.avc-refs:empty { display: none; }
.avc-refs a { color: var(--blue); }
.avc-nfo { margin-top: 12px; }
.avc-nfo .avc-bar input { width: min(460px, 100%); }
.nfo-row { border-top: 1px solid var(--separator); padding: 10px 2px; }
.nfo-head { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 14px; }
.nfo-head b { overflow-wrap: anywhere; font-weight: 600; }
.nfo-head .tag { font-size: 12px; padding: 1px 8px; border-radius: 999px; background: rgba(127,127,127,.15); color: var(--label2); }
.nfo-head .tag.on { background: rgba(52,199,89,.18); color: #1f8a3b; }
.nfo-head .st { font-size: 12px; color: var(--label2); }
.nfo-head button { padding: 4px 10px; font-size: 13px; }
.nfo-actors { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
.nfo-actor { display: flex; gap: 6px; align-items: center; padding: 4px 6px; border-radius: 10px; background: rgba(127,127,127,.08); }
.nfo-actor img { width: 40px; height: 40px; object-fit: cover; border-radius: 8px; background: rgba(127,127,127,.2); }
.nfo-actor input { font: inherit; font-size: 13px; padding: 4px 8px; border: 1px solid var(--separator); border-radius: 8px; background: var(--bg-elev); color: var(--label); width: 150px; }
.nfo-actor input.th { width: 220px; color: var(--label2); }
.nfo-actor b { font-size: 14px; } .nfo-actor small { color: var(--label2); font-size: 12px; }
.act-row { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; padding: 6px 0; border-top: 1px solid var(--separator); }
.act-row img { width: 48px; height: 48px; object-fit: cover; border-radius: 8px; background: rgba(127,127,127,.2); }
.act-row input[type=text] { font: inherit; font-size: 13px; padding: 5px 8px; border: 1px solid var(--separator); border-radius: 8px; background: var(--bg-elev); color: var(--label); width: 150px; }
.act-row .btn { padding: 4px 10px; font-size: 13px; }
.nfo-info { display: grid; grid-template-columns: 110px 1fr; gap: 2px 10px; margin-top: 6px; font-size: 13px; }
.nfo-info b { color: var(--label2); font-weight: 600; } .nfo-info span { overflow-wrap: anywhere; }
.sq-layer { position: fixed; inset: 0; z-index: 1000; background: rgba(0,0,0,.6); display: flex; align-items: center; justify-content: center; padding: 16px; }
.sq-layer[hidden] { display: none; }
.sq-card { background: var(--bg-elev); border-radius: 16px; padding: 16px; max-width: 96vw; max-height: 96vh; overflow: auto; box-shadow: 0 10px 40px rgba(0,0,0,.4); }
.sq-card h3 { margin: 0 0 10px; font-size: 13px; color: var(--label2); font-weight: 600; }
.sq-wrap { overflow: hidden; border-radius: 8px; display: inline-block; line-height: 0; }
.sq-wrap img { max-width: 88vw; max-height: 68vh; }
.act-srcs { display: flex; gap: 6px; flex-basis: 100%; padding-left: 54px; }
.act-srcs:empty { display: none; }
.act-src { display: flex; flex-direction: column; align-items: center; gap: 2px; padding: 3px; border: 2px solid transparent; border-radius: 10px; background: none; cursor: pointer; }
.act-src.on { border-color: var(--blue); }
.act-del { align-self: center; border: 0; background: none; color: var(--label2); font-size: 12px; text-decoration: underline; cursor: pointer; }
.act-del.sure { color: #d33; font-weight: 600; }
.act-src img { width: 56px; height: 56px; }
.act-src .tag, .nfo-actor .tag { font-size: 11px; padding: 0 6px; border-radius: 999px; background: rgba(127,127,127,.15); color: var(--label2); }
.act-src .tag.on, .nfo-actor .tag.on { background: rgba(52,199,89,.18); color: #1f8a3b; }
.fd-row { display: flex; gap: 10px; align-items: center; font-size: 14px; padding: 4px 0; }
.fd-row button { border: 0; background: none; color: var(--label2); cursor: pointer; font-size: 13px; text-decoration: underline; }
.nfo-actor button { border: 0; background: none; color: var(--label2); cursor: pointer; font-size: 16px; }
</style>
<main class="avc">
  <h1>품번 검색</h1>
  <div class="avc-tabs" id="avcTabs">
    <button type="button" data-tab="search" class="on">검색</button>
    <button type="button" data-tab="actors">배우 <span id="acCount"></span></button>
    <button type="button" data-tab="dups">중복 검색</button>
    <button type="button" data-tab="lib">품번 관리 <span id="lbCount"></span></button>
  </div>
  <div data-body="search">
  <form class="avc-bar" id="avcForm">
    <input id="avcQ" placeholder="NNPJ-567" autocomplete="off" autofocus>
    <button class="btn" type="submit">검색</button>
    <button class="btn secondary" type="button" id="avcGoTr">검색 (자동번역)</button>
    <button class="btn secondary" type="button" id="avcTr" disabled>모두 번역</button>
    <span class="avc-st" id="avcSt"></span>
    <button class="btn secondary" type="button" id="avcFresh" hidden>새로 검색</button>
    <button class="btn secondary" type="button" id="avcReM" hidden title="missav만 다시 읽음 (실패하면 기존 내용 유지)">missav 갱신</button>
    <button class="btn secondary" type="button" id="avcReR" hidden title="r18.dev만 다시 읽음 (실패하면 기존 내용 유지)">r18.dev 갱신</button>
  </form>
  <div class="avc-refs" id="avcHist" style="margin:-4px 2px 12px"></div>
  <div class="avc-info">
    <div class="avc-box"><h3>원문 (missav / r18.dev)</h3><div class="avc-st" id="avcTimes" style="margin:0 0 6px;line-height:1.7"></div><pre id="avcJa">-</pre></div>
    <div class="avc-box"><h3><label class="avc-pick"><input type="radio" name="avcUse" value="gemma" checked> 번역 (Gemma4) - 복사에 사용</label> <button class="btn secondary avc-tr1" type="button" data-tr="gemma" disabled>번역</button></h3><pre id="avcKo">-</pre></div>
    <div class="avc-box"><h3><label class="avc-pick"><input type="radio" name="avcUse" value="tg"> 번역 (TranslateGemma 12B) - 복사에 사용</label> <button class="btn secondary avc-tr1" type="button" data-tr="tg" disabled>번역</button></h3><pre id="avcKoTg">-</pre></div>
  </div>
  <div class="avc-box avc-copy" id="avcCopy" hidden>
    <h3>복사 (누르면 그 항목만 복사) · 체크한 항목은 NFO에 넣음 <button class="btn secondary avc-tr1" type="button" id="nfoAll">NFO 항목 전부 체크 / 해제</button></h3>
    <div id="avcRows"></div>
    <div class="avc-refs" id="avcLinks" style="margin:10px 10px 2px"></div>
  </div>
  <div class="avc-box avc-copy" id="nfoBox" hidden>
    <h3>영상 / NFO: 영상 옆 "파일명.nfo"에 아래 배우와, 위에서 체크한 항목을 넣습니다 (체크를 뺀 항목은 NFO에서 빠짐) <span class="avc-st" id="nfoSt"></span> <button class="btn secondary" type="button" id="nfoRe">파일 다시 검색</button> <label style="cursor:pointer;white-space:nowrap" title="영상 파일 안의 title / comment / artist 태그 (Plex가 NFO 제목 대신 보여 줌). NFO 저장 때 태그 없는 파일로 다시 씀 (mp4, mov, mkv)"><input type="checkbox" id="nfoTags" checked> 내부 태그 삭제</label> <label style="cursor:pointer;white-space:nowrap" title="배우 관리의 LTX 배우를 목록과 NFO에 넣음"><input type="checkbox" id="nfoLtx"> LTX</label></h3>
    <div class="nfo-actors" id="nfoMatched" style="margin:0 0 6px"></div>
    <div class="nfo-actors" id="nfoAdd" style="margin:0 0 6px;align-items:center"><span class="nfo-actor"><input type="text" id="nfoAddQ" placeholder="배우 목록에서 검색해 추가" autocomplete="off"></span><button class="btn secondary" type="button" id="nfoAv" style="padding:4px 10px;font-size:13px" hidden></button><span class="avc-st" id="nfoAvSt"></span><span id="nfoAddR" style="display:contents"></span></div>
    <div id="nfoFiles"></div>
  </div>
  <div class="avc-box avc-cover" id="avcCover">
    <h3>표지 (r18.dev 또는 올린 이미지) <span class="avc-st" id="avcCropSt"></span></h3>
    <div class="avc-bar">
      <label class="btn secondary">이미지 올리기<input type="file" id="avcUp" accept="image/*" hidden></label>
      <button class="btn secondary" type="button" data-src="auto" hidden>자동 수집 표지</button>
      <button class="btn secondary" type="button" data-src="up" hidden>올린 표지</button>
      <button class="btn secondary" type="button" data-crop="all">전체</button>
      <button class="btn secondary" type="button" data-crop="front">앞표지</button>
      <button class="btn secondary" type="button" data-crop="back">뒷표지</button>
      <button class="btn" type="button" id="avcSave">잘라서 다운로드</button>
      <label class="avc-pick avc-st"><input type="checkbox" id="avcPoster"> NFO 저장할 때 자른 표지를 영상 옆에 "영상파일명-poster.jpg"로 저장 (분할 영상은 폴더에 poster.jpg)</label>
    </div>
    <div class="avc-cropwrap"><div class="avc-crop" id="avcCrop"><img id="avcImg" alt="" draggable="false"><div class="avc-sel" id="avcSel"><i data-h="nw"></i><i data-h="ne"></i><i data-h="sw"></i><i data-h="se"></i></div></div></div>
  </div>
  <div class="avc-refs" id="avcRefs"></div>
  <div class="avc-frames" id="avcFrames"></div>

  <div class="avc-box avc-nfo">
    <h3>등록 폴더: 품번을 검색하면 이 폴더들에서 영상을 찾습니다 <span class="avc-st" id="fdSt"></span></h3>
    <div id="fdList"></div>
    <div class="avc-bar" style="margin:8px 0 0">
      <input id="fdPath" placeholder="T:\영상\폴더" autocomplete="off">
      <button class="btn" type="button" id="fdAdd">폴더 추가</button>
      <button class="btn secondary" type="button" id="fdRe">영상 목록 다시 읽기</button>
    </div>
  </div>
  </div>
  <div data-body="lib" hidden>
  <div class="avc-box avc-nfo" style="margin-top:0">
    <h3>품번 관리: 가진 영상을 품번 순으로 봅니다. 폴더는 중복 검색 탭의 검색 폴더 / 제외 폴더를 같이 씁니다. 정보는 품번 검색과 같은 기록을 씁니다</h3>
    <div class="avc-st" id="lbDirs"></div>
    <div class="avc-bar" style="margin:8px 0">
      <button class="btn" type="button" id="lbScan">폴더 스캔</button>
      <button class="btn secondary" type="button" id="lbFill" hidden></button>
      <span class="avc-st" id="lbSt"></span>
    </div>
    <div class="avc-bar" id="lbJob" style="margin:8px 0" hidden><span class="avc-st" id="lbJobSt"></span><button class="btn secondary" type="button" id="lbJobNo">취소</button><button class="btn secondary" type="button" id="lbJobClr">대기 비우기</button></div>
    <div class="avc-bar" style="margin:8px 0">
      <input id="lbQ" placeholder="품번 또는 배우 이름 (ABW-296, 스즈모리)" autocomplete="off" spellcheck="false" style="flex:1">
      <span class="avc-st" id="lbFound"></span>
    </div>
    <div class="lb-az" id="lbAz"></div>
    <div class="lb-az" id="lbSize">표시 <button type="button" data-n="50">50</button><button type="button" data-n="100">100</button><button type="button" data-n="500">500</button><button type="button" data-n="0">전체</button> <button type="button" id="lbSub" title="자막 폴더에 같은 품번의 자막이 있는 것만 보기">자막</button></div>
    <div class="lb-az lb-pg"></div>
    <div id="lbList"></div>
    <div class="lb-az lb-pg"></div>
  </div>
  </div>
  <div data-body="dups" hidden>
  <div class="avc-box avc-nfo" style="margin-top:0">
    <h3>중복 검색: 아래 폴더들(하위 폴더 포함)에서 같은 품번의 영상을 찾습니다. 파일명 전체가 아니라 품번으로 비교합니다 (ABW-296, abw296, abw_296, ABW-0296은 같은 품번)</h3>
    <div class="dp-sec">검색 폴더 <button class="btn secondary" type="button" data-pick="in">폴더 추가</button></div>
    <div class="dp-items" id="dpIn"></div>
    <div class="dp-sec">제외 폴더 <button class="btn secondary" type="button" data-pick="ex">제외 폴더 추가</button></div>
    <div class="dp-items" id="dpEx"></div>
    <div class="dp-pick" id="dpPick" hidden>
      <div class="dp-pick-h"><b id="dpPickT"></b><span id="dpPickP"></span></div>
      <div class="dp-pick-l" id="dpPickL"></div>
      <div class="avc-bar" style="margin:8px 0 0">
        <button class="btn" type="button" id="dpPickOk">이 폴더 선택</button>
        <button class="btn secondary" type="button" id="dpPickNo">닫기</button>
      </div>
    </div>
    <div class="avc-bar" style="margin:8px 0 0">
      <button class="btn" type="button" id="dpGo">검색</button>
      <span class="avc-st" id="dpSt"></span>
    </div>
    <div id="dpList"></div>
  </div>
  </div>
  <div data-body="actors" hidden>
  <div class="avc-box avc-nfo" style="margin-top:0">
    <h3>배우 관리: NFO에 들어가는 이름과 사진 <span class="avc-st" id="acSt"></span></h3>
    <div class="avc-bar" style="margin-bottom:4px">
      <input id="acQ" placeholder="이름 검색" autocomplete="off">
      <button class="btn secondary" type="button" id="acNew">새 배우</button>
      <button class="btn secondary" type="button" id="acAll" title="avdbs 사진이 아직 없는 배우를 20초에 한 명씩 갱신합니다 (avdbs가 연속 검색을 막아서 천천히)">avdbs로 전체 갱신</button>
    </div>
    <div class="avc-bar" style="margin:6px 0;align-items:center">
      <button class="btn secondary" type="button" id="acDup">중복 보기</button>
      <button class="btn secondary" type="button" id="acMergeAll" hidden>전부 합치기</button>
      <button class="btn secondary" type="button" id="acMergeSel" hidden></button>
      <button class="btn secondary" type="button" id="acDelSel" hidden></button>
      <span class="avc-st" id="acDupSt"></span>
    </div>
    <div id="acList"></div>
  </div>
  </div>
  <div class="sq-layer" id="sqLayer" hidden>
    <div class="sq-card">
      <h3>배우 사진 자르기: 네모를 끌어 옮기고, 모서리 점으로 크기를 바꿉니다 <span class="avc-st" id="sqSt"></span></h3>
      <div class="sq-wrap"><div class="avc-crop" id="sqCrop"><img id="sqImg" alt="" draggable="false"><div class="avc-sel" id="sqSel"><i data-h="se"></i></div></div></div>
      <div class="avc-bar" style="margin:12px 0 0; justify-content:flex-end">
        <button class="btn secondary" type="button" id="sqCancel">취소</button>
        <button class="btn" type="button" id="sqOk">이 부분으로 저장</button>
      </div>
    </div>
  </div>
</main>
<script>
(() => {
  const $ = id => document.getElementById(id);
  const hdr = () => { const c = MV.csrf(); return { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json', ...(c ? { 'X-CSRF-TOKEN': c.hash } : {}) }; };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let seq = 0;

  // The fields to copy one by one. The translated ones are read back from the translation by their "key:" line.
  const ROWS = [['code', '품번'], ['title_ja', '일본어 제목'], ['title_ko', '번역된 제목'], ['plot_ko', '번역된 줄거리'], ['release_date', 'release_date'],
                ['actresses_kana', 'actresses.name_kana'], ['directors_kanji', 'directors.name_kanji']];
  let rows = {};
  const line = (text, key) => { const l = text.split('\n').find(l => l.startsWith(key + ':')); return l ? l.slice(key.length + 1).trim() : ''; };
  // Which copy rows may go into the NFO, and as what (Plex's field name shown; the NFO element in NFOF below).
  // The code as Edition is not among them: Plex does not read an edition from an NFO (only from the file name).
  const NFOROW = { title_ko: '제목, 제목 정렬', title_ja: '원제', release_date: '원래 이용 가능', plot_ko: '요약', directors_kanji: '감독' };
  const NFOF = { title_ko: ['title', 'sorttitle'], title_ja: ['originaltitle'], release_date: ['premiered'], plot_ko: ['plot'], directors_kanji: ['director'] };
  let nfoOn = {};   // row key -> ticked; nothing ticked after a search
  // 번역된 제목 / 줄거리 typed by hand (translated elsewhere): kept with the code's record, used instead of the model's
  const HAND = ['title_ko', 'plot_ko'];
  let manual = {}, editK = '';
  function copyRows() {
    $('avcCopy').hidden = false;
    const cast = rows.cast || [];   // one row for each name on the avdbs page
    cast.forEach((n, i) => { rows['cast' + i] = n; });
    $('avcRows').innerHTML = ROWS.concat(cast.map((n, i) => ['cast' + i, '출연 (avdbs)' + (cast.length > 1 ? ' ' + (i + 1) : '')])).map(([k, label]) =>
      `<div class="avc-rowwrap"><label>${NFOROW[k] ? `<input type="checkbox" data-nfo="${k}"${nfoOn[k] ? ' checked' : ''}> NFO: ${NFOROW[k]}` : ''}</label>` +
      (editK === k ? `<div class="avc-hand"><b>${esc(label)}</b><textarea rows="${k === 'plot_ko' ? 6 : 2}">${esc(rows[k] || (k === 'title_ko' ? rows.code + ' ' : ''))}</textarea>` +
                     `<button class="btn" type="button" data-hand="save">저장</button><button class="btn secondary" type="button" data-hand="no">취소</button></div>`
        : `<button type="button" class="avc-row" data-k="${k}"${rows[k] ? '' : ' disabled'}><b>${esc(label)}${manual[k] ? ' <i>직접 입력</i>' : ''}</b><span>${esc(rows[k] || '-')}</span></button>` +
          (HAND.includes(k) ? `<button type="button" class="avc-edit" data-edit="${k}">직접 입력</button>` : '')) + '</div>').join('');
    const ta = $('avcRows').querySelector('textarea'); if (ta) ta.focus();
  }
  $('avcRows').addEventListener('click', ev => {
    const e = ev.target.closest('[data-edit]'), h = ev.target.closest('[data-hand]');
    if (e) { editK = e.dataset.edit; copyRows(); }
    if (!h) return;
    if (h.dataset.hand === 'save') {   // emptied = back to the model's translation
      const v = $('avcRows').querySelector('textarea').value.trim();
      if (v) manual[editK] = v; else delete manual[editK];
      api('<?= site_url('avcode/record') ?>', { code: rows.code, manual }).catch(() => {});
    }
    editK = ''; useKo();
  });
  // the ticks are kept with the code's record and come back with it
  let keepT = 0;   // one write for a burst of ticks (two at once overwrote each other)
  const nfoKeep = () => { clearTimeout(keepT); const code = rows.code, checks = () => Object.keys(NFOROW).filter(k => nfoOn[k]); keepT = setTimeout(() => { if (code && code === rows.code) api('<?= site_url('avcode/record') ?>', { code, checks: checks() }).catch(() => {}); }, 400); };
  $('avcRows').addEventListener('change', ev => { if (ev.target.dataset.nfo) { nfoOn[ev.target.dataset.nfo] = ev.target.checked; nfoKeep(); } });
  $('nfoAll').addEventListener('click', () => {
    const all = Object.keys(NFOROW).every(k => nfoOn[k]);
    Object.keys(NFOROW).forEach(k => { nfoOn[k] = !all; });
    copyRows(); nfoKeep();
  });
  // the ticked rows as NFO elements (a row without a value is left out)
  // the elements of the rows not ticked: they are taken out of the NFO
  const nfoDrop = () => { const f = []; for (const k in NFOF) if (!nfoOn[k]) f.push(...NFOF[k]); return f; };
  const nfoFields = () => { const f = {}; for (const k in NFOF) if (nfoOn[k] && rows[k]) NFOF[k].forEach(el => { f[el] = rows[k]; }); return f; };
  $('avcRows').addEventListener('click', async ev => {
    const b = ev.target.closest('.avc-row');
    if (!b || !rows[b.dataset.k]) return;
    try { await navigator.clipboard.writeText(rows[b.dataset.k]); } catch (e) { return; }
    b.classList.add('done'); setTimeout(() => b.classList.remove('done'), 1500);
  });

  // missav and avdbs through the Chrome extension (1.14.0+): the server cannot read either. Resolves null without it.
  function viaExt(code, only, r18) {
    if (document.documentElement.dataset.mvcutXAvcode !== '1') return Promise.resolve(null);
    return new Promise(done => {
      const req = Math.random().toString(36).slice(2);
      const got = e => {
        const x = e.data;
        if (e.source !== window || !x || x.source !== 'mvcut-ext' || x.type !== 'avcode-result' || x.req !== req) return;
        window.removeEventListener('message', got); clearTimeout(t); done(x);
      };
      const t = setTimeout(() => { window.removeEventListener('message', got); done({ missav: { error: '확장 응답 없음 (30초)' }, avdbs: null }); }, 30000);
      window.addEventListener('message', got);
      window.postMessage({ source: 'mvcut', type: 'avcode', req, code, only: only || '', r18: r18 === true }, location.origin);
    });
  }

  // "HTTP 404" is r18.dev's own answer (no such work); anything else is a refusal or a failure
  const r18Refused = d => { const e = (d.r18 && d.r18.error) || d.r18_fail || ''; return !!e && e !== 'HTTP 404' && !/없는 계열|재시도 안 함/.test(e); };   // a 403 today: the browser is not asked either
  // what the extension read from r18.dev goes to the server, which keeps it like its own reading (and the cover)
  async function r18Put(d, x) {
    if (!x || !x.r18) return;
    const had = d.r18 && !d.r18.error;   // data from before stays when this fails too
    if (x.r18.error) { if (had) d.r18_fail = x.r18.error; else d.r18 = { error: x.r18.error }; return; }
    try { const j = await api('<?= site_url('avcode/r18') ?>', { code: d.code, raw: x.r18 }); d.r18 = j.r18; d.frames = j.frames; d.covers = j.covers; d.times = j.times; delete d.r18_fail; }
    catch (e) { d.r18 = { error: 'r18.dev 내용을 저장하지 못함: ' + e.message }; }
  }

  // "데이터 갱신": when the data shown was read; "최근 결과": the last try and how it went (records before 12-27 have neither)
  const when = t => { if (!t) return '기록 없음'; const x = new Date(t * 1000), p = n => String(n).padStart(2, '0'); return p(x.getMonth() + 1) + '-' + p(x.getDate()) + ' ' + p(x.getHours()) + ':' + p(x.getMinutes()); };
  const times = (d, k) => { const t = (d.times || {})[k] || {}; return '데이터 갱신: ' + when(t.data) + ' · 최근 결과: ' + (t.last ? when(t.last) + ' ' + (t.result ? '실패 (' + t.result + ')' : '성공') : '기록 없음'); };
  // the page's own copy of what the server stamps in the record
  const stamp = (d, k, err) => { const t = ((d.times = d.times || {})[k] = d.times[k] || {}); t.last = Math.floor(Date.now() / 1000); t.result = err || ''; if (!err) t.data = t.last; };
  function original(d) {
    const out = [];
    const m = d.missav || {};
    out.push('[missav]');
    if (m.error) out.push('가져오기 실패: ' + m.error);
    else {
      if (m.title) out.push('title: ' + m.title);
      if (m.description) out.push('description: ' + m.description.replace(/\s*\n\s*/g, ' '));   // one line: read back by its key after translation
      for (const [k, v] of Object.entries(m.info || {})) out.push(k + ': ' + v);
      if (!m.found) out.push('정보 없음');
    }
    const r = d.r18 || {};
    out.push('', '[r18.dev]');
    if (r.error) out.push('가져오기 실패: ' + r.error);
    else {
      if (r.content_id) out.push('content_id: ' + r.content_id);
      if (r.release_date) out.push('release_date: ' + r.release_date);
      if (r.runtime) out.push('runtime: ' + r.runtime);
      out.push(...(r.ja || []));
    }
    return out.join('\n');
  }

  // Both models translate, one after the other (each pushes the other out of memory); the picked one fills the copy rows.
  const KO = { gemma: 'avcKo', tg: 'avcKoTg' };
  let kos = {};
  const used = () => document.querySelector('[name=avcUse]:checked').value;
  function useKo() {
    const j = kos[used()];
    if (j && j.ko) {
      const sk = new Set(j.skipped || []), ko = j.ko.split('\n').filter(l => !sk.has(l)).join('\n');   // a line left in Japanese is not a translation
      const cand = [line(ko, 'title_ja'), line(ko, 'title')].filter(Boolean);   // the one with no Japanese left in it first
      const t = (cand.find(c => !/[\u3040-\u30ff\u4e00-\u9fff]/.test(c)) || cand[0] || '').replace(new RegExp('^' + rows.code + '\\s*', 'i'), '');
      rows.title_ko = t ? rows.code + ' ' + t : '';   // the code in front, as it is
      rows.plot_ko = line(ko, 'description');
    } else { rows.title_ko = ''; rows.plot_ko = ''; }
    HAND.forEach(k => { if (manual[k]) rows[k] = manual[k]; });
    copyRows();
  }
  document.querySelectorAll('[name=avcUse]').forEach(r => r.addEventListener('change', useKo));
  // Translation waits until it is asked for: one model by its own "번역", both by "모두 번역" or "검색 (자동번역)".
  // One after the other: each model pushes the other out of memory.
  const showKo = (m, j) => { $(KO[m]).textContent = j.ko + ((j.skipped || []).length ? '\n\n[번역 안 된 줄 ' + j.skipped.length + '개: 원문 그대로 둠]' : ''); };
  async function translate(models) {
    const text = $('avcJa').textContent.trim();
    if (!text || text === '-') return;
    const my = ++seq;
    models.forEach((m, k) => { delete kos[m]; $(KO[m]).textContent = k ? '앞 번역이 끝나면 시작합니다' : '번역 중... (모델을 올리는 데 1~2분 걸릴 수 있습니다)'; });
    useKo();
    for (const model of models) {
      if (my !== seq) return;
      $(KO[model]).textContent = '번역 중... (모델을 올리는 데 1~2분 걸릴 수 있습니다)';
      try {
        const r = await fetch('<?= site_url('avcode/translate') ?>', { method: 'POST', headers: hdr(), body: JSON.stringify({ text, code: rows.code || '', model }) });
        const j = await r.json();
        if (my !== seq) return;
        if (j.ko) showKo(model, j); else $(KO[model]).textContent = '번역 실패: ' + (j.error || r.status);
        if (j.ko) { kos[model] = j; useKo(); }
      } catch (e) { if (my === seq) $(KO[model]).textContent = '번역 실패: ' + e.message; }
    }
  }
  const trOn = on => { $('avcTr').disabled = !on; document.querySelectorAll('[data-tr]').forEach(b => { b.disabled = !on; }); };
  document.querySelectorAll('[data-tr]').forEach(b => b.addEventListener('click', () => translate([b.dataset.tr])));
  let autoTr = false;   // set by "검색 (자동번역)" for the search it starts
  $('avcGoTr').addEventListener('click', () => { autoTr = true; $('avcForm').requestSubmit(); });

  // "sone 720" (typed or pasted) -> "SONE-720": capitals, a hyphen for the gap
  const tidy = v => { v = v.replace(/^\s+/, '').toUpperCase().replace(/[\s-]+/g, '-'); return v.includes('-') ? v : v.replace(/^(.*?[A-Z])(\d+)$/, '$1-$2'); };   // "abw296" too: letters, hyphen, number
  $('avcQ').addEventListener('input', () => { const v = tidy($('avcQ').value); if (v !== $('avcQ').value) $('avcQ').value = v; });

  $('avcForm').addEventListener('submit', async ev => {
    ev.preventDefault();
    const auto = autoTr, fresh = freshGo; autoTr = false; freshGo = false;
    const q = tidy($('avcQ').value).replace(/^-+|-+$/g, '');
    $('avcQ').value = q;
    if (!q) return;
    $('avcSt').textContent = '검색 중...';
    $('avcJa').textContent = '-'; $('avcTimes').innerHTML = ''; $('avcKo').textContent = '-'; $('avcKoTg').textContent = '-'; trOn(false); kos = {}; ++seq;
    $('avcCopy').hidden = true; $('nfoBox').hidden = true; $('avcRefs').innerHTML = ''; $('avcLinks').innerHTML = '';
    let d, x;
    $('avcFresh').hidden = $('avcReM').hidden = $('avcReR').hidden = true; nfoOn = {};
    try {
      const r = await fetch('<?= site_url('avcode/search') ?>?q=' + encodeURIComponent(q) + (fresh === true ? '&fresh=1' : fresh ? '&only=' + fresh : ''), { headers: hdr() });
      d = await r.json();
      if (!r.ok) throw new Error(d.error || r.status);
    } catch (e) { $('avcSt').textContent = '실패: ' + e.message; return; }
    if (d.saved) {   // searched before: shown from the record, the sites are not asked again
      x = d.avdbs || (d.missav && d.missav.url) ? { missav: d.missav, avdbs: d.avdbs || null } : null;
      $('avcSt').textContent = d.code + ' · 저장된 기록 (' + d.saved_at + ')';
      if (fresh === 'missav') {   // missav alone, through the extension; the record changes only when it was read
        $('avcSt').textContent = d.code + ' · missav 읽는 중...';
        const y = await viaExt(d.code, 'missav'), m = y && y.missav;
        const why = m && !m.error && m.found ? '' : !y ? '크롬 확장 없음' : !m ? '확장이 missav를 읽지 않음 (확장 새로 고침 필요)' : m.error || '정보 없음';
        if (!why) { d.missav = m; x = { missav: m, avdbs: d.avdbs || null }; }
        stamp(d, 'missav', why);
        api('<?= site_url('avcode/record') ?>', why ? { code: d.code, missav_fail: why } : { code: d.code, missav: m }).catch(() => {});
        $('avcSt').textContent = d.code + (why ? ' · missav 갱신 실패: ' + why + ' (기존 내용 유지)' : ' · missav 갱신됨');
      }
      if (fresh === 'r18') {
        if (r18Refused(d)) await r18Put(d, await viaExt(d.code, 'r18', true));
        $('avcSt').textContent = d.code + (d.r18_fail || (d.r18 && d.r18.error) ? ' · r18.dev 갱신 실패: ' + (d.r18_fail ? d.r18_fail + ' (기존 내용 유지)' : d.r18.error) : ' · r18.dev 갱신됨');
      }
    } else {
      $('avcSt').textContent = d.code + ' · missav / avdbs 읽는 중...';
      // r18.dev refused the server (Cloudflare's check page, 403): this browser reads it instead (extension 1.20.0+)
      x = await viaExt(d.code, '', r18Refused(d));
      $('avcSt').textContent = d.code + (x ? '' : ' · 크롬 확장 없음: missav / avdbs 생략');
      await r18Put(d, x);
      // into the record without the photos themselves (the server keeps those as the actors' files); x keeps them for the match below
      if (x && x.missav) stamp(d, 'missav', x.missav.error || (x.missav.found ? '' : '정보 없음'));
      if (x) api('<?= site_url('avcode/record') ?>', { code: d.code, missav: x.missav, avdbs: x.avdbs && { ...x.avdbs, people: (x.avdbs.people || []).map(({ img, ...p }) => p) } }).catch(() => {});
    }
    $('avcFresh').hidden = $('avcReM').hidden = $('avcReR').hidden = false;
    if (x && x.missav) d.missav = x.missav;
    const av = x && x.avdbs;
    // shortcuts under the copy rows: the final pages the extension reached (avdbs: its search when no work was found)
    const links = [];
    if (x && x.missav && x.missav.url) for (const [lang, name] of [['ko', '한국어'], ['ja', '일본어']])   // the page was read in Japanese (/ja/)
      links.push(['missav ' + name, x.missav.url.replace('/ja/', '/' + lang + '/')]);
    if (av && (av.url || av.search)) links.push([av.url ? 'avdbs 바로가기' : 'avdbs 검색 (' + av.error + ')', av.url || av.search]);
    $('avcLinks').innerHTML = links.map(([t, u]) => `<a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(t)}</a>`).join('');
    const google = f => f[0].startsWith('Google');   // only links, for reference, under the cover editor
    $('avcRefs').innerHTML = d.frames.filter(google).map(([t, u]) => `<a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(t)} 이미지 검색</a>`).join('');
    // the other pages as links only (r18.dev's page was framed through the server until it began to get a check page)
    $('avcFrames').innerHTML = d.frames.filter(f => !google(f)).map(([t, u]) =>
      `<div class="avc-box"><h3>${esc(t)} <a href="${esc(u)}" target="_blank" rel="noopener noreferrer">${esc(u)}</a></h3></div>`).join('');
    $('avcJa').textContent = original(d);
    // beside the text, not in it: the text goes to the translation
    $('avcTimes').innerHTML = [['missav', 'missav'], ['r18.dev', 'r18']].map(([n, k]) => `<div><b>${n}</b> ${esc(times(d, k))}${k === 'r18' && d.r18_fail ? ' · 기존 내용 유지' : ''}</div>`).join('');
    cover(d.covers || {}, d.code);
    const r = d.r18 || {}, m = d.missav || {}, mi = m.info || {}, ai = (av && av.info) || {};
    rows = { code: d.code, cast: (av && av.cast) || [], title_ja: (r.title_ja || m.title || '').replace(new RegExp('^\\s*' + d.code + '\\s*', 'i'), ''),   // without the code (missav's title starts with it)
              // what r18.dev lacks comes from missav's rows, then from avdbs' (there in Korean)
              release_date: r.release_date || mi['配信開始日'] || mi['発売日'] || (ai['출시'] || '').replace(/\./g, '-'),
              actresses_kana: r.actresses_kana || mi['女優'] || ((av && av.cast) || []).join(', '), directors_kanji: r.directors_kanji || mi['監督'] || ai['감독'] || '' };
    $('nfoLtx').checked = d.ltx === true;
    manual = {}; editK = ''; HAND.forEach(k => { if (d.manual && d.manual[k]) manual[k] = d.manual[k]; });
    (d.checks || []).forEach(k => { if (NFOROW[k]) nfoOn[k] = true; });   // as they were ticked the last time
    copyRows();
    // the cast: avdbs', else r18.dev's, else missav's
    nfoStart(d.code, (av && av.cast) || [], (r.actresses || []).length ? r.actresses.map(a => ({ ...a, ...missavCast(a.kanji)[0] })) : missavCast(mi['女優']), (av && av.people) || [], !d.saved);
    trOn(true);
    for (const m of ['gemma', 'tg']) if (d.ko && d.ko[m] && d.ko[m].ko) { kos[m] = d.ko[m]; showKo(m, d.ko[m]); }   // translations made before
    if (!kos[used()]) { const other = Object.keys(kos)[0]; if (other) document.querySelector('[name=avcUse][value=' + other + ']').checked = true; }   // the one there is
    useKo();
    if (auto) { const todo = ['gemma', 'tg'].filter(m => !kos[m]); if (todo.length) translate(todo); }
    histLoad();
  });
  let freshGo = false;   // "새로 검색": ask the sites again for the code shown
  $('avcFresh').addEventListener('click', () => { freshGo = true; $('avcForm').requestSubmit(); });
  $('avcReM').addEventListener('click', () => { freshGo = 'missav'; $('avcForm').requestSubmit(); });   // one site alone, the rest of the record as it is
  $('avcReR').addEventListener('click', () => { freshGo = 'r18'; $('avcForm').requestSubmit(); });
  async function histLoad() {
    try {
      const j = await api('<?= site_url('avcode/history') ?>');
      $('avcHist').innerHTML = j.codes.length ? '<span class="avc-st">검색 기록 ' + j.total + '개:</span>' + j.codes.map(c => `<a data-code="${esc(c.code)}" title="${esc(c.at)}">${esc(c.code)}</a>`).join('') : '';
    } catch (e) {}
  }
  $('avcHist').addEventListener('click', ev => { const a = ev.target.closest('[data-code]'); if (a) { $('avcQ').value = a.dataset.code; $('avcForm').requestSubmit(); } });
  $('avcTr').addEventListener('click', () => translate(['gemma', 'tg']));
  // Cover crop: sel = {x, y, w, h} as fractions of the picture, so it survives resizing of the page
  let sel = { x: 0, y: 0, w: 1, h: 1 }, code = '';
  const FRONT = 0.472;   // DVD jacket scan: back | spine | front; the front is about the right 47%
  const PRESET = { all: [0, 0, 1, 1], front: [1 - FRONT, 0, FRONT, 1], back: [0, 0, FRONT, 1] };
  function draw() {
    const s = $('avcSel').style, im = $('avcImg');
    s.left = sel.x * 100 + '%'; s.top = sel.y * 100 + '%'; s.width = sel.w * 100 + '%'; s.height = sel.h * 100 + '%';
    $('avcCropSt').textContent = im.naturalWidth ? Math.round(sel.w * im.naturalWidth) + ' x ' + Math.round(sel.h * im.naturalHeight) + ' px' : '';
  }
  // The covers are kept on the server: r18.dev's ("auto") and the one uploaded by hand ("up"), apart. covers = {auto, up} addresses.
  let covers = {};
  function coverShow(kind) {
    sel = { x: 0, y: 0, w: 1, h: 1 };
    $('avcImg').onload = draw;
    document.querySelectorAll('[data-src]').forEach(b => { b.hidden = !covers[b.dataset.src]; b.classList.toggle('secondary', b.dataset.src !== kind); });
    if (covers[kind]) $('avcImg').src = covers[kind];
    else { $('avcImg').removeAttribute('src'); $('avcCropSt').textContent = '표지 없음: "이미지 올리기"로 직접 넣을 수 있습니다'; }
  }
  function cover(c, cd) {
    code = cd; covers = c || {};
    $('avcCover').hidden = false;
    coverShow(covers.up ? 'up' : 'auto');
  }
  document.querySelectorAll('[data-src]').forEach(b => b.addEventListener('click', () => coverShow(b.dataset.src)));
  // a picture of one's own (r18.dev's is small or missing): kept on the server with the code, apart from r18.dev's.
  // Before any search there is no code to keep it under: then it only goes into this editor.
  $('avcUp').addEventListener('change', async ev => {
    const f = ev.target.files[0];
    ev.target.value = '';
    if (!f) return;
    if (!code) { sel = { x: 0, y: 0, w: 1, h: 1 }; $('avcImg').onload = draw; $('avcImg').src = URL.createObjectURL(f); return; }
    const fd = new FormData(), h = hdr();
    fd.append('file', f);
    delete h['Content-Type'];
    $('avcCropSt').textContent = '올리는 중...';
    try {
      const r = await fetch('<?= site_url('avcode/cover') ?>/' + encodeURIComponent(code), { method: 'POST', headers: h, body: fd });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(j.error || r.status);
      covers = j.covers; coverShow('up');
    } catch (e) { $('avcCropSt').textContent = '올리기 실패: ' + e.message; }
  });
  // the part of the cover picked in the editor, as a JPEG
  const coverBlob = () => new Promise(done => {
    const im = $('avcImg');
    if (!im.naturalWidth) return done(null);
    const w = Math.round(sel.w * im.naturalWidth), h = Math.round(sel.h * im.naturalHeight);
    const cv = Object.assign(document.createElement('canvas'), { width: w, height: h });
    cv.getContext('2d').drawImage(im, Math.round(sel.x * im.naturalWidth), Math.round(sel.y * im.naturalHeight), w, h, 0, 0, w, h);
    cv.toBlob(done, 'image/jpeg', 0.95);
  });
  document.querySelectorAll('[data-crop]').forEach(b => b.addEventListener('click', () => {
    const [x, y, w, h] = PRESET[b.dataset.crop]; sel = { x, y, w, h }; draw();
  }));
  // drag inside the box moves it, a corner resizes it, a drag on the picture outside draws a new box
  $('avcCrop').addEventListener('pointerdown', ev => {
    const box = $('avcCrop').getBoundingClientRect(), MIN = 0.03;
    const at = e => [Math.min(1, Math.max(0, (e.clientX - box.left) / box.width)), Math.min(1, Math.max(0, (e.clientY - box.top) / box.height))];
    const [px, py] = at(ev), s0 = { ...sel };
    const h = ev.target.dataset.h, mode = h ? 'size' : ev.target === $('avcSel') ? 'move' : 'new';
    // the corner that stays put while sizing
    const ax = mode === 'new' ? px : h && h[1] === 'w' ? s0.x + s0.w : s0.x, ay = mode === 'new' ? py : h && h[0] === 'n' ? s0.y + s0.h : s0.y;
    ev.preventDefault();
    $('avcCrop').setPointerCapture(ev.pointerId);
    const move = e => {
      const [x, y] = at(e);
      if (mode === 'move') sel = { ...s0, x: Math.min(1 - s0.w, Math.max(0, s0.x + x - px)), y: Math.min(1 - s0.h, Math.max(0, s0.y + y - py)) };
      else sel = { x: Math.min(ax, x), y: Math.min(ay, y), w: Math.max(MIN, Math.abs(x - ax)), h: Math.max(MIN, Math.abs(y - ay)) };
      draw();
    };
    const up = () => { $('avcCrop').removeEventListener('pointermove', move); $('avcCrop').removeEventListener('pointerup', up); $('avcCrop').removeEventListener('pointercancel', up); };
    $('avcCrop').addEventListener('pointermove', move); $('avcCrop').addEventListener('pointerup', up); $('avcCrop').addEventListener('pointercancel', up);
  });
  $('avcSave').addEventListener('click', () => {
    const im = $('avcImg');
    if (!im.naturalWidth) return;
    const w = Math.round(sel.w * im.naturalWidth), h = Math.round(sel.h * im.naturalHeight);
    const cv = Object.assign(document.createElement('canvas'), { width: w, height: h });
    cv.getContext('2d').drawImage(im, Math.round(sel.x * im.naturalWidth), Math.round(sel.y * im.naturalHeight), w, h, 0, 0, w, h);
    cv.toBlob(b => {
      const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(b), download: (code || 'cover') + '.jpg' });
      a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000);
    }, 'image/jpeg', 0.95);
  });


  // ---- NFO: the searched code's videos (looked up in the registered folders) get the matched actors of the server's list
  const U = { files: '<?= site_url('avcode/files') ?>', match: '<?= site_url('avcode/actors/match') ?>', nfo: '<?= site_url('avcode/nfo') ?>', tags: '<?= site_url('avcode/tags') ?>', parts: '<?= site_url('avcode/parts') ?>',
              folders: '<?= site_url('avcode/folders') ?>', actors: '<?= site_url('avcode/actors') ?>', save: '<?= site_url('avcode/actors/save') ?>', image: '<?= site_url('avcode/actors/image') ?>' };
  const api = async (url, body) => {
    const r = await fetch(url, body === undefined ? { headers: hdr() } : { method: 'POST', headers: hdr(), body: JSON.stringify(body) })
      .catch(() => { throw new Error('서버에 연결하지 못함 (서버 PC의 VPN, 네트워크 확인)'); });   // the browser says only "Failed to fetch"
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(j.error || r.status);
    return j;
  };
  const pic = a => a.thumb ? a.thumb + '?v=' + (a.v || 0) : '';
  // where the shown photo is from; "저장본" = the site no longer shows it, this site's copy is all there is
  const SRCN = { manual: '수동', avdbs: 'avdbs', dmm: 'DMM' };
  const srcTag = (a, s) => SRCN[s] + ((a.gone || []).includes(s) ? ' 저장본' : '');
  let matched = [], vfiles = [], avRun = 0;
  // missav's 女優 row -> [{kanji, alias}]: "晶エリー（新井エリー、大沢佑香）, 篠田ゆう"
  const missavCast = s => (s || '').split(/,(?![^（(]*[）)])/).map(t => t.trim()).filter(Boolean).map(t => {
    const m = t.match(/^([^（(]+?)\s*(?:[（(]([^）)]*)[）)])?$/);
    return m ? { kanji: m[1].trim(), alias: (m[2] || '').split(/[、,\/]/).map(x => x.trim()).filter(Boolean) } : { kanji: t };
  });
  // matched actors still under a Japanese name, or without any photo
  const avLack = a => a.name !== 'LTX' && (!/[\uac00-\ud7a3]/.test(a.name) || !a.src);
  const avNeed = () => matched.filter(a => a.id && !a.asked && avLack(a));
  // each of them from avdbs (name in Korean, photo), from DMM when avdbs has none. AV_MAX actors a run, 10 s
  // apart: on 2026-12-30 some twenty in ten minutes brought avdbs' robot check and its warning of an IP ban
  const AV_MAX = 4;
  const avStop = v => { try { if (v === undefined) return localStorage.getItem('avdbsStop') === new Date().toDateString(); v ? localStorage.setItem('avdbsStop', new Date().toDateString()) : localStorage.removeItem('avdbsStop'); } catch (e) {} return false; };
  async function avFill() {
    const code = rows.code, run = avRun = Date.now(), wait = s => new Promise(r => setTimeout(r, s * 1000));
    const on = () => avRun === run && rows.code === code;
    const all = avNeed(), list = all.slice(0, AV_MAX); let ok = 0, n = 0;
    paintNfo();
    for (const a of list) {
      if (!on()) return;
      n++;
      $('nfoAvSt').textContent = `배우 정보 ${n} / ${list.length}: ${a.name}`;
      const q = (a.name_ja || a.name).replace(/\s*[（(].*$/, '');
      const x = await extActor(q);
      if (!on()) return;
      if (/검색 번호/.test(x.error || '')) {   // avdbs refuses this browser's searches for now: no more of them, the rest stays for the button
        avRun = 0; avStop(true); paintNfo(); acLoad();
        $('nfoAvSt').textContent = 'avdbs가 확인 화면을 보내서 멈춤 (오늘은 자동 조회 안 함). 크롬에서 avdbs.com을 열어 직접 확인한 뒤 버튼을 누르세요';
        return;
      }
      let b = null;
      try {
        if (x.person) b = (await api(U.match, { cast: [x.person.name], people: [x.person], jp: [{ kanji: a.name_ja || (/[\uac00-\ud7a3]/.test(a.name) ? '' : a.name), kana: a.name_kana, romaji: a.name_romaji }], drop: a.id })).actors[0];
        if (!(b || a).src) { const j = await api('<?= site_url('avcode/actors/dmm') ?>', { id: (b || a).id }); if (j.found) b = j.actor; }
      } catch (e) {}
      if (!on()) return;
      const i = matched.findIndex(m => m.id === a.id);
      if (i >= 0) { if (b && matched.some((m, k) => k !== i && m.id === b.id)) matched.splice(i, 1); else matched[i] = { ...(b || a), made: a.made, asked: true }; }
      if (b) ok++;
      paintNfo();
      if (n < list.length) await wait(10);
    }
    avRun = 0; paintNfo(); acLoad();
    $('nfoAvSt').textContent = list.length ? `배우 정보 채움 ${ok} / ${list.length}명` + (all.length > list.length ? ` · 남은 ${all.length - list.length}명은 버튼으로 (한 번에 ${AV_MAX}명)` : '') : '';
  }
  $('nfoAv').addEventListener('click', ev => { ev.stopPropagation(); avStop(false); if (!matched.some(a => a.id && !a.asked && avLack(a))) matched.forEach(a => { delete a.asked; }); avFill(); });
  // the server's actor list searched by any of the names; a click puts the actor into this NFO's list
  let addT, addL = [];
  const addShow = () => { $('nfoAddR').innerHTML = addL.map((a, k) => `<button type="button" class="nfo-actor" style="border:0;cursor:pointer;color:inherit;font:inherit" data-add="${k}"><img src="${esc(pic(a))}" alt="" loading="lazy"><b>${esc(a.name)}</b><small>${esc(a.name_ja || '')}</small></button>`).join('') || ($('nfoAddQ').value.trim() ? '<span class="avc-st">목록에 없음</span>' : ''); };
  const addFind = async () => {
    const q = $('nfoAddQ').value.trim();
    let l = [];
    if (q) try { l = (await api(U.actors + '?q=' + encodeURIComponent(q))).actors || []; } catch (e) {}
    if (q !== $('nfoAddQ').value.trim()) return;
    addL = l.filter(a => !matched.some(m => m.id === a.id)).slice(0, 12); addShow();
  };
  $('nfoAddQ').addEventListener('input', () => { clearTimeout(addT); addT = setTimeout(addFind, 250); });
  $('nfoAddR').addEventListener('click', ev => {
    const b = ev.target.closest('[data-add]'); if (!b) return;
    ev.stopPropagation();
    matched.push(addL[+b.dataset.add]); $('nfoAddQ').value = ''; addL = []; addShow(); paintNfo(); $('nfoAddQ').focus();
  });
  function paintNfo() {
    $('nfoMatched').innerHTML = matched.length ? matched.map((a, k) => `<span class="nfo-actor"><img src="${esc(pic(a))}" alt="" loading="lazy"><b>${esc(a.name)}</b>` +
      `<small>${esc(a.name_ja || '')}</small>${a.src ? `<span class="tag${a.src === 'manual' ? ' on' : ''}">${srcTag(a, a.src)}</span>` : ''}${a.made ? '<span class="tag">새로 만듦</span>' : ''}<button type="button" data-drop="${k}" title="이번 NFO에서 빼기">×</button></span>`).join('')
      : '<span class="avc-st">매칭된 배우 없음 (avdbs, r18.dev, missav에 출연 정보가 없음)</span>';
    const need = matched.filter(a => a.id && avLack(a)).length; $('nfoAv').hidden = !need || avRun; $('nfoAv').textContent = 'avdbs / DMM으로 배우 채우기 (' + need + ')';
    // a split work is one row: its parts share one NFO (folder name) and one poster.jpg
    const groups = [];
    vfiles.forEach((f, i) => {
      const g = f.split && groups.find(x => x.f.split && x.f.nfo_show === f.nfo_show);
      if (g) g.parts.push(f); else groups.push({ f, i, parts: [f] });
    });
    const tail = p => (p || '').split('\\').pop();
    $('nfoFiles').innerHTML = groups.map(({ f, i, parts }) => `<div class="nfo-row" data-i="${i}"><div class="nfo-head">` +
      (f.split ? `<b>${esc(f.show.slice(0, f.show.lastIndexOf('\\') + 1))}</b><span class="tag on">분할 ${parts.length}개</span>` : `<b>${esc(f.show)}</b>`) +
      `<span class="tag${f.nfo && !f.bad ? ' on' : ''}">${f.bad ? 'NFO 읽기 실패' : f.nfo ? 'NFO 있음' : 'NFO 없음'}</span>` +
      (parts.some(x => x.want) ? `<button class="btn secondary" type="button" data-parts="${i}">part 이름으로 바꾸기</button>` : '') +
      `<button class="btn" type="button" data-save="${i}"${f.bad || f.why ? ' disabled' : ''}>${f.nfo ? 'NFO 수정' : 'NFO 추가'}</button><span class="st">${esc(f.note || '')}</span></div>` +
      (f.split ? `<div class="nfo-parts">` + parts.slice().sort((x, y) => x.part - y.part).map(x => `<div class="avc-st">part ${x.part}: ${esc(tail(x.show))}${x.want ? ` <span style="color:var(--blue)">-> ${esc(x.want)}</span>` : ''}</div>`).join('') + `</div>` : '') +
      (f.why ? `<div class="avc-st" style="margin-top:4px;color:var(--red)">${esc(f.why)}</div>` : '') +
      (f.nfo ? `<div class="avc-st" style="margin-top:4px">${esc(f.nfo_show || '')}${f.split ? ' · 포스터 ' + esc(tail(f.poster_show)) : ''}</div>` +
        `<div class="nfo-info"><b>배우</b><span>${f.actors.length ? esc(f.actors.map(a => a.name + (a.thumb ? '' : ' (사진 없음)')).join(', ')) : '없음'}</span>` +
        (f.info || []).map(([k, v]) => `<b>${esc(k)}</b><span>${esc(v)}</span>`).join('') + `</div>`
        : f.why ? '' : `<div class="avc-st" style="margin-top:4px">NFO 없음: "NFO 추가"를 누르면 ${f.split ? `모든 파트가 같이 쓰는 ${esc(tail(f.nfo_show))}(폴더 이름)를 폴더에` : `${esc(tail(f.nfo_show))} 파일을 영상 옆에`} 만듭니다</div>`) +
      parts.map(x => (x.tags || []).length || x.tagst ? `<div class="avc-st" style="margin-top:4px">${parts.length > 1 ? esc(tail(x.show)) + ' · ' : ''}내부 태그: ` +
        `${(x.tags || []).length ? esc(x.tags.map(([k, v]) => k + ' "' + v + '"').join(', ')) : '없음'}${x.tagst ? ` · <b>${esc(x.tagst)}</b>` : ''}</div>` : '').join('') + `</div>`).join('');
  }
  // the copy without the tags runs on the server: its progress under the file until it ends
  async function tagWatch(f) {
    if (f.tagT) return;
    f.tagT = true; f.tagst = '태그 없는 파일로 복사 중 0%'; paintNfo();
    for (;;) {
      await new Promise(r => setTimeout(r, 2000));
      if (!vfiles.includes(f)) break;   // another search took the list
      let j; try { j = await api(U.tags + '?file=' + encodeURIComponent(f.file)); } catch (e) { f.tagst = '진행 확인 실패: ' + e.message; break; }
      if (j.run) { f.tagst = '태그 없는 파일로 복사 중 ' + j.pct + '%'; paintNfo(); continue; }
      f.tags = j.tags; f.tagst = j.tags.length ? '내부 태그 삭제 실패 (원본 그대로)' : '내부 태그 삭제 완료';
      break;
    }
    f.tagT = false; if (vfiles.includes(f)) paintNfo();
  }
  // "LTX": the actor of that name in 배우 관리 joins the matched actors, and so the NFO
  async function ltxAdd() {
    if (matched.some(a => a.name === 'LTX')) return;
    try {
      const a = ((await api(U.actors + '?q=LTX')).actors || []).find(x => x.name === 'LTX');
      if (!a) { $('nfoLtx').checked = false; $('nfoSt').textContent = '배우 관리에 이름이 LTX인 배우가 없습니다'; return; }
      if ($('nfoLtx').checked && !matched.some(x => x.name === 'LTX')) { matched.push(a); paintNfo(); }
    } catch (e) { $('nfoLtx').checked = false; $('nfoSt').textContent = '실패: ' + e.message; }
  }
  // off unless this code's record says on; the record is written only by a click
  const ltxKeep = () => { if (rows.code) api('<?= site_url('avcode/record') ?>', { code: rows.code, ltx: $('nfoLtx').checked }).catch(() => {}); };
  $('nfoLtx').addEventListener('change', () => { ltxKeep(); if ($('nfoLtx').checked) ltxAdd(); else { matched = matched.filter(a => a.name !== 'LTX'); paintNfo(); } });
  $('nfoLtx').addEventListener('click', ev => ev.stopPropagation());
  async function nfoStart(code, cast, jp, people, fresh) {
    avRun = 0; $('nfoAvSt').textContent = ''; $('nfoAddQ').value = ''; addL = []; addShow();
    $('nfoBox').hidden = false; matched = []; vfiles = []; paintNfo();
    $('nfoSt').textContent = '배우 매칭, 영상 찾는 중...';
    try {
      const [m, f] = await Promise.all([api(U.match, { cast, jp, people }), api(U.files + '?q=' + encodeURIComponent(code))]);
      if (rows.code !== code) return;   // another search came in between
      matched = m.actors || []; vfiles = f.files || []; vfiles.filter(x => x.tagrun).forEach(tagWatch);
      paintNfo();
      nfoFound(f, code);
      if ($('nfoLtx').checked) ltxAdd();   // as kept with this code's record
      acLoad();
      if (fresh && avNeed().length && !avStop()) avFill();   // a new search only; a kept record has the button
    } catch (e) { $('nfoSt').textContent = '실패: ' + e.message; }
  }
  const nfoFound = (f, code) => { $('nfoSt').textContent = !f.folders ? '등록 폴더가 없습니다: 페이지 아래 "등록 폴더"에 영상 폴더를 추가하세요'
    : vfiles.length ? `영상 ${vfiles.length}개 찾음 (${f.built} 기준)` : `등록 폴더 ${f.folders}곳(영상 ${f.videos}개, ${f.built} 기준)에 ${code} 영상 없음`; };
  // a file renamed or moved after the search: only the folders are read again, the search and the matched actors stay
  $('nfoRe').addEventListener('click', async ev => {
    ev.stopPropagation();
    const code = rows.code;
    $('nfoRe').disabled = true; $('nfoSt').textContent = '폴더 다시 읽는 중...';
    try {
      const f = await api(U.files + '?fresh=1&q=' + encodeURIComponent(code));
      if (rows.code === code) { vfiles = f.files || []; vfiles.filter(x => x.tagrun).forEach(tagWatch); paintNfo(); nfoFound(f, code); }
    } catch (e) { $('nfoSt').textContent = '실패: ' + e.message; }
    $('nfoRe').disabled = false;
  });
  $('nfoBox').addEventListener('click', async ev => {
    const d = ev.target.closest('[data-drop]'), b = ev.target.closest('[data-save]'), pr = ev.target.closest('[data-parts]');
    if (d) { if (matched[+d.dataset.drop].name === 'LTX') { $('nfoLtx').checked = false; ltxKeep(); } matched.splice(+d.dataset.drop, 1); paintNfo(); return; }
    if (pr) {   // all parts in that folder -> <CODE>-part<N>, then the folders are read again
      const f = vfiles[+pr.dataset.parts];
      f.note = '이름 바꾸는 중...'; paintNfo();
      try { const j = await api(U.parts, { file: f.file }); alert('바뀐 이름\n' + (j.done.join('\n') || '없음')); $('nfoRe').click(); }
      catch (e) { f.note = '이름 변경 실패: ' + e.message; paintNfo(); }
      return;
    }
    if (!b) return;
    const f = vfiles[+b.dataset.save];
    f.note = '저장 중...'; paintNfo();
    try {
      const body = { file: f.file, fields: nfoFields(), drop: nfoDrop(), tags: $('nfoTags').checked };   // tags: the title tag inside the video goes too
      if (matched.length) body.actors = matched.map(a => ({ name: a.name, thumb: a.thumb }));   // none matched: the actors in the file stay
      const j = await api(U.nfo, body);
      vfiles.filter(x => x === f || (f.split && x.nfo_show === f.nfo_show)).forEach(x => { x.actors = j.actors; x.info = j.info; x.nfo = true; });
      f.note = '저장됨' + (Object.keys(body.fields).length ? ' (항목 ' + Object.keys(body.fields).join(', ') + ')' : ' (배우만)');
      f.tags = j.tags || [];
      vfiles.filter(x => (j.tagrun || []).includes(x.file)).forEach(tagWatch);
      if (!(j.tagrun || []).includes(f.file) && f.tags.length && $('nfoTags').checked) f.tagst = '내부 태그를 지우지 못함 (mp4 / mov / mkv만 가능, 또는 디스크 공간 부족)';
      if ($('avcPoster').checked) {   // the cover as cut, beside the video
        const blob = await coverBlob();
        if (!blob) f.note += ' · 포스터 없음: 표지 이미지가 없습니다';
        else {
          const fd = new FormData(), h = hdr();
          fd.append('path', f.file); fd.append('file', blob, 'poster.jpg');
          delete h['Content-Type'];
          const r = await fetch('<?= site_url('avcode/poster') ?>', { method: 'POST', headers: h, body: fd });
          const pj = await r.json().catch(() => ({}));
          f.note += r.ok ? ' · 포스터 저장: ' + pj.poster.split('\\').pop() : ' · 포스터 실패: ' + (pj.error || r.status);
        }
      }
    } catch (e) { f.note = '저장 실패: ' + e.message; }
    paintNfo();
  });

  // ---- 등록 폴더
  function fdPaint(j) {
    $('fdList').innerHTML = j.folders.length ? j.folders.map(f => `<div class="fd-row"><span>${esc(f.show)}${f.ok ? '' : ' (지금 없음)'}</span><button type="button" data-rm="${esc(f.path)}">빼기</button></div>`).join('')
      : '<div class="avc-st">아직 없습니다. 영상이 있는 폴더(하위 폴더 포함)를 추가하세요.</div>';
    $('fdSt').textContent = j.folders.length ? `영상 ${j.videos}개${j.built ? ' · ' + j.built + ' 기준 (30분마다 다시 읽음)' : ''}` : '';
  }
  const fdDo = async body => {
    $('fdSt').textContent = '읽는 중... (영상이 많으면 오래 걸립니다)';
    try { fdPaint(await api(U.folders, body)); return true; } catch (e) { $('fdSt').textContent = '실패: ' + e.message; return false; }
  };
  $('fdAdd').addEventListener('click', async () => { const p = $('fdPath').value.trim(); if (p && await fdDo({ add: p })) $('fdPath').value = ''; });
  $('fdRe').addEventListener('click', () => fdDo({ reindex: true }));
  $('fdList').addEventListener('click', ev => { const b = ev.target.closest('[data-rm]'); if (b) fdDo({ remove: b.dataset.rm }); });

  // ---- tabs: 검색 | 배우 (kept in the address as #actors, so a reload stays there)
  function tab(name) {
    document.querySelectorAll('#avcTabs [data-tab]').forEach(b => b.classList.toggle('on', b.dataset.tab === name));
    document.querySelectorAll('[data-body]').forEach(d => { d.hidden = d.dataset.body !== name; });
    history.replaceState(null, '', name === 'search' ? location.pathname + location.search : '#' + name);
  }
  $('avcTabs').addEventListener('click', ev => { const b = ev.target.closest('[data-tab]'); if (b) tab(b.dataset.tab); });
  if (['#actors', '#dups', '#lib'].includes(location.hash)) tab(location.hash.slice(1));

  // ---- 품번 관리: the scanned videos by code; what is known about a code is the 품번 검색 record
  const lb = { codes: [], filling: false };
  const flat = v => String(v).toUpperCase().replace(/[^A-Z0-9]/g, '').replace(/^([A-Z]+)0+(\d{3,})$/, '$1$2');   // "abw-0296" = "ABW296"
  // what is shown is remembered in this browser: the words searched, the letter, how many per page, the page
  const lbS = Object.assign({ q: '', az: '', n: 500, page: 0, sub: false }, (() => { try { return JSON.parse(localStorage.getItem('avcLib')) || {}; } catch (e) { return {}; } })());
  $('lbQ').value = lbS.q;
  const lbPaint = () => {
    const q = lbS.q = $('lbQ').value.trim(), qf = flat(q), ql = q.toLowerCase();
    const found = (!q ? lb.codes : lb.codes.filter(c => (qf.length > 1 && flat(c.code).includes(qf)) || c.hay.includes(ql))).filter(c => !lbS.sub || c.subs.length);   // "자막": only the codes a subtitle file was found for
    $('lbSub').classList.toggle('on', !!lbS.sub);
    const first = c => /^[A-Z]/.test(c.code) ? c.code[0] : '#';
    const has = new Set(found.map(first));
    if (lbS.az && !has.has(lbS.az)) lbS.az = '';
    const hit = lbS.az ? found.filter(c => first(c) === lbS.az) : found;
    const pages = lbS.n ? Math.max(1, Math.ceil(hit.length / lbS.n)) : 1;
    lbS.page = Math.min(Math.max(0, lbS.page), pages - 1);
    try { localStorage.setItem('avcLib', JSON.stringify(lbS)); } catch (e) {}
    $('lbFound').textContent = q ? (found.length ? found.length + '종 있음' : '파일 없음') : '';
    $('lbAz').innerHTML = `<button type="button" data-az="" class="${lbS.az ? '' : 'on'}">전체</button>` +
      [...'ABCDEFGHIJKLMNOPQRSTUVWXYZ#'].filter(l => has.has(l)).map(l => `<button type="button" data-az="${l}" class="${lbS.az === l ? 'on' : ''}">${l}</button>`).join('');
    $('lbSize').querySelectorAll('button[data-n]').forEach(x => x.classList.toggle('on', +x.dataset.n === lbS.n));
    // the page numbers near the current one, with the first and the last
    const nums = [...new Set([0, pages - 1, ...[-3, -2, -1, 0, 1, 2, 3].map(d => lbS.page + d)])].filter(i => i >= 0 && i < pages).sort((x, y) => x - y);
    const pg = pages < 2 ? '' : `<button type="button" data-pg="${lbS.page - 1}" ${lbS.page ? '' : 'disabled'}>이전</button>` +
      nums.map((i, k) => (k && i - nums[k - 1] > 1 ? '<span>...</span>' : '') + `<button type="button" data-pg="${i}" class="${i === lbS.page ? 'on' : ''}">${i + 1}</button>`).join('') +
      `<button type="button" data-pg="${lbS.page + 1}" ${lbS.page < pages - 1 ? '' : 'disabled'}>다음</button><span>${hit.length}종</span>`;
    document.querySelectorAll('.lb-pg').forEach(x => { x.innerHTML = pg; });
    $('lbList').innerHTML = (lbS.n ? hit.slice(lbS.page * lbS.n, (lbS.page + 1) * lbS.n) : hit).map(c => {
      const i = c.info;
      return `<div class="lb-r" data-g="${esc(c.code)}"><span><a data-code="${esc(c.code)}">${esc(c.code)}</a>${i && i.ko ? '<span class="tag">번역</span>' : ''}</span>` +
        `<span class="t">${i ? esc(i.title || (i.r18 ? '' : 'r18.dev에 없음')) : '정보 없음'} <span class="a">${i ? esc((i.cast.length ? i.cast : i.jp).join(', ')) : ''}</span></span>` +
        `<span><button type="button" data-merge title="체크한 파일을 하나의 mkv로 (wmv, avi는 H.264로 변환)">병합/변환</button> <button type="button" data-get="${esc(c.code)}">${i && i.more ? '다시 수집' : '수집'}</button></span>` +
        `<span></span><span class="f">${c.files.map(f => `<div class="dp-f"><span>${esc(f.show)}</span><span>${f.part ? '분할 ' + esc(f.part) + ' · ' : ''}${size(f.size)}</span><button type="button" data-find>검색</button><button type="button" data-ren>이름 변경</button><button type="button" data-del="${esc(f.show)}">삭제</button><input type="checkbox" data-sel title="병합/변환할 파일"></div>`).join('')}${c.subs.map(x => `<div class="lb-sub">자막 · ${esc(x)}</div>`).join('')}</span></div>`;
    }).join('');
  };
  document.querySelector('[data-body="lib"]').addEventListener('click', ev => {
    const az = ev.target.closest('[data-az]'), n = ev.target.closest('[data-n]'), pg = ev.target.closest('[data-pg]');
    if (ev.target.closest('#lbSub')) { lbS.sub = !lbS.sub; lbS.page = 0; lbPaint(); return; }
    if (!az && !n && !pg) return;
    if (az) { lbS.az = az.dataset.az; lbS.page = 0; }
    if (n) { lbS.n = +n.dataset.n; lbS.page = 0; }
    if (pg) lbS.page = +pg.dataset.pg;
    lbPaint();
    if (pg && pg.closest('.lb-pg') !== document.querySelector('.lb-pg')) $('lbAz').scrollIntoView();   // the pager under the list: back to the top of it
  });
  const lbSet = j => {
    lb.codes = j.codes;
    lb.codes.forEach(c => { const i = c.info; c.hay = (c.files.map(f => f.show).join(' ') + ' ' + (i ? i.title + ' ' + i.cast.join(' ') + ' ' + i.jp.join(' ') + ' ' + i.find : '')).toLowerCase(); });
    $('lbCount').textContent = j.codes.length || '';
    const subs = j.codes.filter(c => c.subs.length).length;
    $('lbSub').textContent = '자막 ' + subs;
    if (!subs) lbS.sub = false;   // nothing to show under that filter: the whole list instead of an empty one
    $('lbSub').title = `${j.sub.folders.join(', ')}의 자막 ${j.sub.files}개(품번 ${j.sub.codes}종) 중 가진 영상과 품번이 같은 것만 보기. "폴더 스캔" 때 다시 읽음`;
    $('lbSt').textContent = j.scanned ? `품번 ${j.codes.length}종 · 영상 ${j.codes.reduce((n, c) => n + c.files.length, 0)}개 · 품번 없는 파일 ${j.nocode}개 · ${j.scanned} 스캔` : '아직 스캔하지 않았습니다';
    lbLeft(j.left);
    lbPaint();
  };
  const lbLeft = n => { $('lbFill').hidden = !n; $('lbFill').textContent = lb.filling ? `r18.dev 수집 멈춤 (${n}종 남음)` : `r18.dev 수집 계속 (${n}종 남음)`; };
  // r18.dev for the codes without a record, a few per call, for as long as the page is open or until stopped
  const lbFill = async () => {
    if (lb.filling) return;
    lb.filling = true;
    try {
      for (;;) {
        const j = await api('<?= site_url('avcode/lib/fill') ?>', {});
        lbLeft(j.left);
        if (!lb.filling || !j.left) break;
        // r18.dev answers 429 when asked too fast: one code every 3 seconds, and 3 minutes off when it refuses
        if (j.blocked) { $('lbSt').textContent = 'r18.dev가 확인 화면(HTTP 403)을 보내서 자동 수집을 멈췄습니다. 오늘은 r18.dev에 다시 요청하지 않습니다.'; break; }
        if (j.wait) $('lbSt').textContent = 'r18.dev가 요청을 거절함 (' + j.wait + '): 3분 뒤 다시 시도';
        for (let t = j.wait ? 180 : 3; t > 0 && lb.filling; t--) await new Promise(r => setTimeout(r, 1000));
        if (!lb.filling) break;
      }
    } catch (e) { $('lbSt').textContent = 'r18.dev 수집 실패: ' + e.message; }
    lb.filling = false;
    api('<?= site_url('avcode/lib') ?>').then(lbSet).catch(() => {});
  };
  $('lbFill').addEventListener('click', () => { if (lb.filling) { lb.filling = false; $('lbFill').textContent = '멈추는 중...'; } else lbFill(); });
  $('lbScan').addEventListener('click', async () => {
    $('lbScan').disabled = true; $('lbSt').textContent = '스캔 중... (영상이 많으면 오래 걸립니다)';
    try {
      const j = await api('<?= site_url('avcode/lib') ?>', { scan: true, folders: dp.in, exclude: dp.ex });
      dp.in = j.folders; dp.ex = j.exclude; dpPaint(); lbSet(j);
      if (j.bad.length) $('lbSt').textContent += ' · 못 찾은 폴더: ' + j.bad.join(', ');
      if (j.left) lbFill();
    }
    catch (e) { $('lbSt').textContent = '실패: ' + e.message; }
    $('lbScan').disabled = false;
  });
  // 병합 / 변환: ffmpeg works on the server by itself; this only shows how far it is
  let lbJobT = 0;
  const lbJob = j => {
    clearTimeout(lbJobT);
    const run = j.state === 'run', q = j.queue || [], log = j.log || [];
    $('lbJob').hidden = !run && !q.length && !log.length;
    $('lbJobNo').hidden = !run; $('lbJobClr').hidden = !q.length;
    $('lbJobSt').innerHTML = (run ? `${j.n > 1 ? j.n + '개 병합' : '변환'}${j.enc ? ' (H.264 변환)' : ' (복사)'} -> ${esc(j.out)} · ${j.pct}% · ${j.mins}분째` : '진행 중인 작업 없음') +
      (q.length ? `<br>대기 ${q.length}건: ${q.map(esc).join(' / ')}` : '') + (log.length ? '<br>' + log.slice(0, 3).map(esc).join('<br>') : '');
    // a job ended while this page watched: the new file is in the list
    if (lbJob.log !== undefined && lbJob.log !== (log[0] || '')) api('<?= site_url('avcode/lib') ?>').then(lbSet).catch(() => {});
    lbJob.log = log[0] || '';
    if (run || q.length) lbJobT = setTimeout(() => api('<?= site_url('avcode/merge') ?>').then(lbJob).catch(() => {}), 4000);
  };
  $('lbJobNo').addEventListener('click', () => api('<?= site_url('avcode/merge') ?>', { cancel: true }).then(lbJob).catch(() => {}));
  $('lbJobClr').addEventListener('click', () => api('<?= site_url('avcode/merge') ?>', { clear: true }).then(lbJob).catch(() => {}));
  $('lbList').addEventListener('click', ev => {
    const m = ev.target.closest('[data-merge]');
    if (!m) return;
    const files = [...m.closest('.lb-r').querySelectorAll('.dp-f:not(.gone)')].filter(r => r.querySelector('[data-sel]').checked).map(r => r.querySelector('[data-del]').dataset.del);
    if (!files.length) { $('lbJob').hidden = false; $('lbJobNo').hidden = true; $('lbJobSt').textContent = '병합/변환할 파일을 줄 끝의 체크박스로 고르세요'; return; }
    api('<?= site_url('avcode/merge') ?>', { files }).then(lbJob).catch(e => { $('lbJob').hidden = false; $('lbJobSt').insertAdjacentHTML('beforeend', '<br>넣지 못함: ' + esc(e.message)); });
  });
  $('lbQ').addEventListener('input', () => { lbS.page = 0; lbPaint(); });
  // the code -> its record in 품번 검색; "수집" -> a new search there (missav and avdbs through the extension), translation stays by hand
  $('lbList').addEventListener('click', ev => {
    const a = ev.target.closest('[data-code]'), g = ev.target.closest('[data-get]');
    if (!a && !g) return;
    $('avcQ').value = (a || g).dataset[a ? 'code' : 'get']; if (g) freshGo = true;
    tab('search'); $('avcForm').requestSubmit();
  });

  // ---- 중복 검색: scans only when "검색" is pressed
  const size = b => b >= 1073741824 ? (b / 1073741824).toFixed(2) + ' GB' : (b / 1048576).toFixed(0) + ' MB';
  const dp = { in: [], ex: [], to: 'in', at: '' };
  const dpPaint = () => {
    // 품번 관리 scans these same lists
    $('lbDirs').textContent = '폴더 (중복 검색 탭에서 바꿈): ' + (dp.in.join(', ') || '없음') + (dp.ex.length ? ' · 제외: ' + dp.ex.join(', ') : '');
    ['in', 'ex'].forEach(k => {
      $(k === 'in' ? 'dpIn' : 'dpEx').innerHTML = dp[k].map((p, i) => `<span class="dp-it">${esc(p)}<button type="button" data-k="${k}" data-i="${i}" title="빼기">&times;</button></span>`).join('') || '<em>없음</em>';
    });
  };
  // the file rows (.dp-f) of 품번 관리 work the same way
  ['dups', 'lib'].forEach(k => document.querySelector(`[data-body="${k}"]`).addEventListener('click', dpClick));
  function dpClick(ev) {
    const x = ev.target.closest('.dp-it button'), p = ev.target.closest('[data-pick]'), d = ev.target.closest('.dp-pick-l div');
    if (x) { dp[x.dataset.k].splice(+x.dataset.i, 1); dpPaint(); }
    if (p) { dp.to = p.dataset.pick; $('dpPick').hidden = false; dpGoTo(dp.at); }
    if (d) dpGoTo(d.dataset.p);
    const find = ev.target.closest('[data-find]'), pickName = ev.target.closest('[data-cast]');
    // "검색": the group's code on avdbs (through the extension) -> the Korean names under 출연 -> file name + "_" + name
    // what happened is written under the row itself (the status line at the top is out of sight in a long list)
    const note = (row, html) => {
      if (row.nextElementSibling && row.nextElementSibling.classList.contains('dp-c')) row.nextElementSibling.remove();
      if (html) row.insertAdjacentHTML('afterend', '<div class="dp-c">' + html + '</div>');
    };
    const addName = (row, cast) => {
      const del0 = row.querySelector('[data-del]'), full = del0.dataset.del;
      const base = full.slice(full.lastIndexOf('\\') + 1, full.lastIndexOf('.')), tag = cast.trim().replace(/\s+/g, '_');
      if (base.includes(tag)) { note(row, '이미 이름에 들어 있음: ' + esc(tag)); return Promise.resolve(); }
      return api('<?= site_url('avcode/dups/rename') ?>', { file: full, name: base + '_' + tag })
        .then(j => { row.firstChild.textContent = j.show; del0.dataset.del = j.show; note(row, '이름 변경됨'); })
        .catch(er => { note(row, '실패: ' + esc(er.message)); });
    };
    if (find) {
      const row = find.parentNode, code = row.closest('[data-g]').dataset.g;
      find.disabled = true; note(row, esc(code) + ' avdbs 검색 중...');
      viaExt(code, 'avdbs').then(x => {
        find.disabled = false;
        const a = x && x.avdbs, cast = (a && a.cast) || [];
        if (!x) { note(row, '크롬 확장이 필요합니다'); return; }
        if (!cast.length) { note(row, esc((a && a.error) || 'avdbs에 출연 정보 없음')); return; }
        if (cast.length === 1) { addName(row, cast[0]); return; }
        note(row, '붙일 이름: ' + cast.map(c => `<button class="btn secondary" type="button" data-cast="${esc(c)}">${esc(c)}</button>`).join(''));
      });
    }
    if (pickName) addName(pickName.parentNode.previousElementSibling, pickName.dataset.cast);
    const ren = ev.target.closest('[data-ren]');
    if (ren) {
      // the name without folder and extension becomes an input: Enter saves, Esc puts it back
      const row = ren.parentNode, sp = row.firstChild, del0 = row.querySelector('[data-del]'), full = del0.dataset.del;
      if (sp.querySelector('input')) return;
      const cut = full.lastIndexOf('\\') + 1, dot = full.lastIndexOf('.');
      const inp = document.createElement('input'); inp.value = full.slice(cut, dot); inp.spellcheck = false;
      sp.textContent = ''; sp.append(inp); inp.focus();
      const back = show => { sp.textContent = show; del0.dataset.del = show; };
      inp.addEventListener('keydown', e => {
        if (e.key === 'Escape') back(full);
        if (e.key !== 'Enter' || e.isComposing) return;
        inp.disabled = true;
        api('<?= site_url('avcode/dups/rename') ?>', { file: full, name: inp.value })
          .then(j => { back(j.show); $('dpSt').textContent = '이름 변경됨: ' + j.show; })
          .catch(er => { inp.disabled = false; inp.focus(); $('dpSt').textContent = '실패: ' + er.message; });
      });
    }
    const del = ev.target.closest('[data-del]');
    if (del) {
      // first press arms, second press deletes: there is no recycle bin on this path
      if (!del.dataset.sure) { del.dataset.sure = 1; del.textContent = '영구 삭제 확인'; setTimeout(() => { if (del.isConnected && !del.disabled) { delete del.dataset.sure; del.textContent = '삭제'; } }, 4000); return; }
      del.disabled = true;
      api('<?= site_url('avcode/dups/delete') ?>', { file: del.dataset.del })
        .then(() => { const r = del.parentNode; note(r, ''); r.classList.add('gone'); r.querySelectorAll('button').forEach(q => q.remove()); })
        .catch(e => { del.disabled = false; delete del.dataset.sure; del.textContent = '삭제'; note(del.parentNode, '실패: ' + esc(e.message)); });
    }
  }
  // the browser cannot hand over a real folder path, so the server lists this PC's folders to click through
  const dpGoTo = async path => {
    try {
      const j = await api('<?= site_url('avcode/dirs') ?>?path=' + encodeURIComponent(path));
      dp.at = j.path;
      $('dpPickT').textContent = dp.to === 'in' ? '검색 폴더 고르기' : '제외 폴더 고르기';
      $('dpPickP').textContent = j.path || '드라이브';
      $('dpPickOk').disabled = !j.path;
      $('dpPickL').innerHTML = (j.up === null ? '' : `<div data-p="${esc(j.up)}">.. (위로)</div>`) + j.dirs.map(x => `<div data-p="${esc(x.path)}">${esc(x.name)}</div>`).join('') || '<div>하위 폴더 없음</div>';
    } catch (e) { $('dpPickP').textContent = '실패: ' + e.message; }
  };
  $('dpPickOk').addEventListener('click', () => { if (dp.at && !dp[dp.to].includes(dp.at)) dp[dp.to].push(dp.at); dpPaint(); });
  $('dpPickNo').addEventListener('click', () => { $('dpPick').hidden = true; });
  $('dpGo').addEventListener('click', async () => {
    const folders = dp.in;
    if (!folders.length) { $('dpSt').textContent = '검색 폴더를 추가하세요'; return; }
    $('dpSt').textContent = '읽는 중... (영상이 많으면 오래 걸립니다)'; $('dpList').innerHTML = '';
    try {
      const j = await api('<?= site_url('avcode/dups') ?>', { folders, exclude: dp.ex });
      dp.in = j.folders; dp.ex = j.exclude; dpPaint();
      $('dpSt').textContent = `영상 ${j.videos}개 · 품번 ${j.codes}종 · 중복 품번 ${j.groups.length}개 · 품번 없는 파일 ${j.nocode}개` + (j.bad.length ? ' · 못 찾은 폴더: ' + j.bad.join(', ') : '');
      $('dpList').innerHTML = j.groups.map(g => `<div class="dp-g" data-g="${esc(g.code)}"><h4>${esc(g.code)}<span>${g.files.length}개</span></h4>` +
        g.files.map(f => `<div class="dp-f"><span>${esc(f.show)}</span><span>${f.part ? '분할 ' + esc(f.part) + ' · ' : ''}${size(f.size)}</span><button type="button" data-find>검색</button><button type="button" data-ren>이름 변경</button><button type="button" data-del="${esc(f.show)}">삭제</button></div>`).join('') + '</div>').join('')
        || '<div class="avc-st" style="padding:10px 2px">중복된 품번이 없습니다.</div>';
    } catch (e) { $('dpSt').textContent = '실패: ' + e.message; }
  });

  // ---- 배우 관리
  let acts = [];
  const acSel = new Set();
  const acRow = a => `<div class="act-row" data-id="${a.id}">${a.id ? `<input type="checkbox" data-asel${acSel.has(a.id) ? ' checked' : ''} title="합치기 / 삭제할 배우 선택">` : ''}<img src="${esc(pic(a))}" alt="" loading="lazy">` +
    ['name:이름 (NFO에 들어감)', 'name_ja:한자', 'name_kana:가나', 'name_romaji:영문'].map(x => { const [k, ph] = x.split(':'); return `<input type="text" data-k="${k}" value="${esc(a[k] || '')}" placeholder="${ph}">`; }).join('') +
    `<label class="btn secondary"${a.id ? '' : ' style="opacity:.4;pointer-events:none"'}>사진 올리기<input type="file" accept="image/jpeg,image/png,image/webp" hidden></label>` +
    `<button class="btn secondary" type="button" data-recrop${a.thumb ? '' : ' disabled'}>사진 자르기</button>` +
    `<button class="btn secondary" type="button" data-avdbs${a.id ? '' : ' disabled'}>avdbs 갱신</button>` +
    `<button class="btn secondary" type="button" data-dmm${a.id ? '' : ' disabled'}>DMM 조회</button>` +
    `<button class="btn" type="button" data-asave>저장</button>${a.id ? '<button class="btn secondary" type="button" data-adel>삭제</button>' : ''}<span class="avc-st">${esc(a._note || '')}</span>` +
    // the photos kept for this actor, the one in use marked; a click makes another one the actor's photo
    `<span class="act-srcs">` + ['manual', 'avdbs', 'dmm'].filter(k => (a.imgs || {})[k]).map(k =>
      `<button type="button" class="act-src${a.src === k ? ' on' : ''}" data-pick="${k}" title="이 사진을 사용"><img src="${esc(a.imgs[k])}" alt="" loading="lazy"><span class="tag${k === 'manual' ? ' on' : ''}">${srcTag(a, k)}</span></button>` +
      (k === 'manual' ? `<button type="button" class="act-del" data-unimg>수동 사진 삭제</button>` : '')).join('') + `</span></div>`;
  // 중복 보기: rows that look like one actor, by group (the first is the one kept); acSel: the rows ticked
  let dupG = null;
  const acPaint = () => {
    if (dupG) dupG = dupG.map(g => g.map(x => acts.find(a => a.id === x.id)).filter(Boolean)).filter(g => g.length > 1);
    $('acList').innerHTML = dupG ? dupG.map((g, k) => `<div style="border-top:2px solid var(--separator);padding:8px 0"><div class="avc-st" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><button class="btn" type="button" data-gmerge="${k}">합치기</button>남길 이름: <b>${esc(g[0].name)}</b></div>${g.map(acRow).join('')}</div>`).join('') || '<div class="avc-st">중복된 배우 없음</div>'
      : acts.map(acRow).join('');
    [...acSel].forEach(id => { if (!acts.some(a => a.id === id)) acSel.delete(id); });
    $('acDup').textContent = dupG ? '전체 보기' : '중복 보기';
    $('acDupSt').textContent = dupG ? `중복 ${dupG.length}묶음 (한자가 같거나, 이름이 같거나, 한글 이름과 영문 발음이 같은 배우)` : '';
    $('acMergeAll').hidden = !dupG || !dupG.length;
    acBtns();
  };
  const acBtns = () => {
    $('acMergeSel').hidden = acSel.size < 2; $('acMergeSel').textContent = `선택한 ${acSel.size}명을 한 배우로 합치기`;
    $('acDelSel').hidden = !acSel.size; $('acDelSel').textContent = `선택한 ${acSel.size}명 삭제`;
  };
  const acSay = t => { $('acSt').textContent = t; };
  // the first press asks, the second within a few seconds does it
  const sure = (b, ask) => {
    if (b.classList.contains('sure')) return true;
    const t = b.textContent; b.classList.add('sure'); b.textContent = ask;
    setTimeout(() => { if (b.isConnected && b.classList.contains('sure')) { b.classList.remove('sure'); b.textContent = t; } }, 4000);
    return false;
  };
  const acGone = ids => { acts = acts.filter(a => !ids.includes(a.id)); $('acCount').textContent = Math.max(0, +$('acCount').textContent - ids.length); };
  async function acMerge(ids) {   // -> the kept actor; the list and this search's matched actors follow
    const j = await api('<?= site_url('avcode/actors/merge') ?>', { ids });
    acGone(j.gone); acts = acts.map(a => a.id === j.actor.id ? j.actor : a);
    const had = matched.length;
    matched = matched.map(m => m.id === j.actor.id || j.gone.includes(m.id) ? { ...j.actor, made: m.made } : m).filter((m, i, l) => !m.id || l.findIndex(x => x.id === m.id) === i);
    if (had) paintNfo();
    return j.actor;
  }
  async function acDelete(ids) {
    try {
      const j = await api('<?= site_url('avcode/actors/delete') ?>', { ids });
      acGone(j.gone); matched = matched.filter(m => !j.gone.includes(m.id)); acPaint(); paintNfo(); acSay(j.gone.length + '명 삭제됨');
    } catch (e) { acSay('삭제 실패: ' + e.message); }
  }
  $('acDup').addEventListener('click', async () => {
    if (dupG) { dupG = null; acLoad(); return; }
    try { dupG = (await api('<?= site_url('avcode/actors/dups') ?>')).groups; acts = dupG.flat(); acPaint(); } catch (e) { acSay('실패: ' + e.message); }
  });
  $('acMergeSel').addEventListener('click', async ev => {
    if (!sure(ev.currentTarget, '한 번 더 누르면 합침')) return;
    ev.currentTarget.classList.remove('sure');
    try { const a = await acMerge([...acSel]); acSel.clear(); acPaint(); acSay('합침: ' + a.name); } catch (e) { acSay('실패: ' + e.message); }
  });
  $('acDelSel').addEventListener('click', ev => {
    if (!sure(ev.currentTarget, `한 번 더 누르면 ${acSel.size}명 삭제`)) return;
    ev.currentTarget.classList.remove('sure'); acDelete([...acSel]);
  });
  $('acMergeAll').addEventListener('click', async ev => {
    const b = ev.currentTarget;
    if (!sure(b, `한 번 더 누르면 ${dupG.length}묶음을 모두 합침`)) return;
    b.classList.remove('sure'); b.textContent = '전부 합치기'; b.disabled = true;
    let n = 0;
    try { for (const g of dupG.slice()) { await acMerge(g.map(a => a.id)); n++; } acSay(n + '묶음 합침'); } catch (e) { acSay(n + '묶음 합침, 실패: ' + e.message); }
    b.disabled = false; acPaint();
  });
  $('acList').addEventListener('change', ev => {
    if (!ev.target.matches('[data-asel]')) return;
    const id = +ev.target.closest('.act-row').dataset.id;
    ev.target.checked ? acSel.add(id) : acSel.delete(id); acBtns();
  });
  $('acList').addEventListener('click', async ev => {
    const g = ev.target.closest('[data-gmerge]'), d = ev.target.closest('[data-adel]');
    if (g) { g.disabled = true; try { const a = await acMerge(dupG[+g.dataset.gmerge].map(x => x.id)); acPaint(); acSay('합침: ' + a.name); } catch (e) { g.disabled = false; acSay('실패: ' + e.message); } }
    if (d && sure(d, '한 번 더 누르면 삭제')) acDelete([+d.closest('.act-row').dataset.id]);
  });
  async function acLoad() {
    if (dupG) return;   // the duplicates are being looked at: the list stays
    try { const j = await api(U.actors + '?q=' + encodeURIComponent($('acQ').value.trim())); acts = j.actors; acPaint(); $('acCount').textContent = j.total; $('acSt').textContent = `전체 ${j.total}명` + (j.total > acts.length ? ` · ${acts.length}명 표시` : ''); }
    catch (e) { $('acSt').textContent = '실패: ' + e.message; }
  }
  let acT = 0;
  $('acQ').addEventListener('input', () => { dupG = null; clearTimeout(acT); acT = setTimeout(acLoad, 300); });
  $('acNew').addEventListener('click', () => { dupG = null; acts.unshift({ id: 0, name: '', name_ja: '', name_kana: '', name_romaji: '', thumb: '' }); acPaint(); });
  const acPut = (a, note) => {   // the changed actor into the list and into this search's matched actors
    a._note = note;   // stays through the repaints of a run over all actors
    const k = acts.findIndex(x => x.id === a.id || x.id === 0); if (k >= 0) acts[k] = a;
    matched = matched.map(m => m.id === a.id ? { ...a, made: m.made } : m);
    acPaint(); paintNfo();
    const st = document.querySelector(`.act-row[data-id="${a.id}"] .avc-st`); if (st) st.textContent = note;
  };
  $('acList').addEventListener('click', async ev => {
    if (!ev.target.closest('[data-asave]')) return;
    const row = ev.target.closest('.act-row'), body = { id: +row.dataset.id };
    row.querySelectorAll('input[data-k]').forEach(i => { body[i.dataset.k] = i.value.trim(); });
    try { acPut((await api(U.save, body)).actor, '저장됨'); } catch (e) { row.querySelector('.avc-st').textContent = '실패: ' + e.message; }
  });
  // The square crop layer: sq = {x, y, s} in the picture's own pixels. Resolves with a JPEG blob, or null when cancelled.
  let sq = { x: 0, y: 0, s: 1 }, sqDone = null;
  const sqDraw = () => {
    const im = $('sqImg'), st = $('sqSel').style;
    st.left = sq.x / im.naturalWidth * 100 + '%'; st.top = sq.y / im.naturalHeight * 100 + '%';
    st.width = sq.s / im.naturalWidth * 100 + '%'; st.height = sq.s / im.naturalHeight * 100 + '%';
    $('sqSt').textContent = Math.round(sq.s) + ' x ' + Math.round(sq.s) + ' px';
  };
  function squareCrop(src) {
    return new Promise(done => {
      sqDone = done;
      $('sqImg').onload = () => {
        const im = $('sqImg'), s = Math.min(im.naturalWidth, im.naturalHeight);
        sq = { x: (im.naturalWidth - s) / 2, y: Math.max(0, (im.naturalHeight - s) * 0.15), s };   // faces sit near the top
        sqDraw();
      };
      $('sqImg').onerror = () => { $('sqLayer').hidden = true; done(null); };
      $('sqImg').src = src;
      $('sqLayer').hidden = false;
    });
  }
  const sqEnd = blob => { $('sqLayer').hidden = true; const d = sqDone; sqDone = null; if (d) d(blob); };
  $('sqCancel').addEventListener('click', () => sqEnd(null));
  $('sqOk').addEventListener('click', () => {
    const im = $('sqImg'), out = Math.min(800, Math.round(sq.s));
    const cv = Object.assign(document.createElement('canvas'), { width: out, height: out });
    cv.getContext('2d').drawImage(im, sq.x, sq.y, sq.s, sq.s, 0, 0, out, out);
    cv.toBlob(sqEnd, 'image/jpeg', 0.92);
  });
  // drag inside the square moves it, the corner point sizes it, a drag elsewhere on the picture draws a new one
  $('sqCrop').addEventListener('pointerdown', ev => {
    const im = $('sqImg'), box = $('sqCrop').getBoundingClientRect(), W = im.naturalWidth, H = im.naturalHeight, k = W / box.width;
    const at = e => [Math.min(W, Math.max(0, (e.clientX - box.left) * k)), Math.min(H, Math.max(0, (e.clientY - box.top) * k))];
    const [px, py] = at(ev), s0 = { ...sq };
    const mode = ev.target.dataset.h ? 'size' : ev.target === $('sqSel') ? 'move' : 'new';
    const ax = mode === 'new' ? px : s0.x, ay = mode === 'new' ? py : s0.y;   // the corner that stays put
    ev.preventDefault();
    $('sqCrop').setPointerCapture(ev.pointerId);
    const move = e => {
      const [x, y] = at(e);
      if (mode === 'move') sq = { s: s0.s, x: Math.min(W - s0.s, Math.max(0, s0.x + x - px)), y: Math.min(H - s0.s, Math.max(0, s0.y + y - py)) };
      else sq = { x: ax, y: ay, s: Math.max(20, Math.min(Math.max(x - ax, y - ay), W - ax, H - ay)) };
      sqDraw();
    };
    const up = () => { $('sqCrop').removeEventListener('pointermove', move); $('sqCrop').removeEventListener('pointerup', up); $('sqCrop').removeEventListener('pointercancel', up); };
    $('sqCrop').addEventListener('pointermove', move); $('sqCrop').addEventListener('pointerup', up); $('sqCrop').addEventListener('pointercancel', up);
  });
  // a new photo, or the present one again: cut square in the layer, then sent as the actor's photo
  async function acPhoto(row, src) {
    const st = row.querySelector('.avc-st'), id = row.dataset.id;
    const blob = await squareCrop(src);
    if (!blob) return;
    const fd = new FormData(), h = hdr();
    fd.append('file', blob, 'photo.jpg');
    delete h['Content-Type'];   // the browser sets the multipart boundary
    st.textContent = '올리는 중...';
    try {
      const r = await fetch(U.image + '/' + id, { method: 'POST', headers: h, body: fd });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(j.error || r.status);
      acPut(j.actor, '사진 바꿈');
    } catch (e) { st.textContent = '실패: ' + e.message; }
  }
  $('acList').addEventListener('change', ev => {
    if (ev.target.type !== 'file' || !ev.target.files[0]) return;
    acPhoto(ev.target.closest('.act-row'), URL.createObjectURL(ev.target.files[0]));
    ev.target.value = '';
  });
  $('acList').addEventListener('click', async ev => {
    const pk = ev.target.closest('[data-pick]');
    if (pk) {   // another kept photo becomes the actor's
      const row = pk.closest('.act-row');
      try { acPut((await api('<?= site_url('avcode/actors/pick') ?>', { id: +row.dataset.id, src: pk.dataset.pick })).actor, '사진 바꿈: ' + SRCN[pk.dataset.pick]); }
      catch (e) { row.querySelector('.avc-st').textContent = '실패: ' + e.message; }
      return;
    }
    if (ev.target.closest('[data-avdbs]')) { acAvdbs(+ev.target.closest('.act-row').dataset.id); return; }
    const dm = ev.target.closest('[data-dmm]'), un = ev.target.closest('[data-unimg]');
    if (dm) {   // DMM's photo for this actor, asked by hand
      const row = dm.closest('.act-row'), st = row.querySelector('.avc-st');
      st.textContent = 'DMM 조회 중...';
      try { const j = await api('<?= site_url('avcode/actors/dmm') ?>', { id: +row.dataset.id }); acPut(j.actor, j.found ? 'DMM 사진 받음 (' + j.found + ')' : 'DMM에서 못 찾음' + ((j.tried || []).length ? '' : ': 영문 이름이 없어 찾을 수 없음')); }
      catch (e) { st.textContent = '실패: ' + e.message; }
      return;
    }
    if (un) {   // the photo put in by hand goes: asked twice (the second press within a few seconds does it)
      if (!un.classList.contains('sure')) { un.classList.add('sure'); un.textContent = '한 번 더 누르면 삭제'; setTimeout(() => { un.classList.remove('sure'); un.textContent = '수동 사진 삭제'; }, 4000); return; }
      const row = un.closest('.act-row');
      try { acPut((await api('<?= site_url('avcode/actors/unimage') ?>', { id: +row.dataset.id })).actor, '수동 사진 삭제됨'); }
      catch (e) { row.querySelector('.avc-st').textContent = '실패: ' + e.message; }
      return;
    }
    const b = ev.target.closest('[data-recrop]');
    if (!b) return;
    const row = b.closest('.act-row'), a = acts.find(x => String(x.id) === row.dataset.id);
    if (a && a.thumb) acPhoto(row, pic(a));
  });
  // An actor brought up to avdbs by the name: the extension finds the actor there (exactly that name) and reads the page;
  // the names still empty are filled and avdbs' photo is kept as this site's copy (first after one put in by hand).
  const extActor = name => new Promise(done => {
    if (document.documentElement.dataset.mvcutXAvactor !== '1') return done({ error: '크롬 확장(1.16.0 이상)이 필요합니다' });
    const req = Math.random().toString(36).slice(2);
    const got = e => {
      const x = e.data;
      if (e.source !== window || !x || x.source !== 'mvcut-ext' || x.type !== 'avactor-result' || x.req !== req) return;
      window.removeEventListener('message', got); clearTimeout(t); done(x);
    };
    const t = setTimeout(() => { window.removeEventListener('message', got); done({ error: '확장 응답 없음 (40초)' }); }, 40000);
    window.addEventListener('message', got);
    window.postMessage({ source: 'mvcut', type: 'avactor', req, name }, location.origin);
  });
  async function acAvdbs(id) {
    const a = acts.find(x => x.id === id) || {}, say = t => { a._note = t; const st = document.querySelector(`.act-row[data-id="${id}"] .avc-st`); if (st) st.textContent = t; };
    if (!a.id) return false;
    say('avdbs 읽는 중...');
    const x = await extActor(a.name.replace(/\s*（.*$/, ''));
    if (!x.person) { say(x.error || '실패'); if (/검색 번호/.test(x.error || '')) acBusy = false; return false; }   // the check page: the whole-list run ends
    try {
      // asked by a Japanese name, avdbs answers under the Korean one: that is the name to match its page by
      const ja = a.name_ja || (/[\uac00-\ud7a3]/.test(a.name) ? '' : a.name);
      const j = await api(U.match, { cast: [x.person.name], people: [x.person], jp: ja ? [{ kanji: ja, kana: a.name_kana, romaji: a.name_romaji }] : [], drop: a.id });
      const n = j.actors[0];
      if (n.id !== a.id) { say('같은 배우가 이미 있음: ' + n.name + ' (그쪽을 갱신함)'); acLoad(); return true; }
      acPut(n, n.imgs.avdbs ? 'avdbs 갱신됨' + ((n.gone || []).includes('avdbs') ? ' (avdbs에 사진 없음: 저장본)' : '') : 'avdbs에 사진 없음');
      return true;
    } catch (e) { say('실패: ' + e.message); return false; }
  }
  let acBusy = false;
  $('acAll').addEventListener('click', async () => {
    if (acBusy) { acBusy = false; return; }   // a second press stops it
    acBusy = true; $('acAll').textContent = '갱신 중지';
    // those without a photo from avdbs yet (a run stopped or cut short goes on where it was). avdbs answers "none" to every
    // search after about five in a row (2026-12-17: 4 of 32 at one every 3 s, fine again a minute later), so: one actor
    // every 20 s, and a "none" is asked once more after a minute before it is believed.
    const ids = acts.filter(a => a.id && !(a.imgs || {}).avdbs).map(a => a.id);
    const wait = sec => new Promise(r => setTimeout(r, sec * 1000));
    let ok = 0;
    for (let i = 0; i < ids.length && acBusy; i++) {
      $('acSt').textContent = `avdbs 갱신 ${i + 1} / ${ids.length} (20초에 한 명)`;
      let done = await acAvdbs(ids[i]);
      if (!done && acBusy) { $('acSt').textContent = `avdbs 갱신 ${i + 1} / ${ids.length}: 결과 없음, 1분 뒤 한 번 더`; await wait(60); if (acBusy) done = await acAvdbs(ids[i]); }
      if (done) ok++;
      if (i < ids.length - 1 && acBusy) await wait(20);
    }
    acBusy = false; $('acAll').textContent = 'avdbs로 전체 갱신';
    $('acSt').textContent = `avdbs 갱신 끝: ${ok} / ${ids.length}명`;
  });
  // after the page's own scripts (MV.csrf comes from app.js, which loads after this block)
  window.addEventListener('load', () => { api('<?= site_url('avcode/dups') ?>').then(j => { dp.in = j.folders; dp.ex = j.exclude; dpPaint(); }).catch(() => {}); api('<?= site_url('avcode/lib') ?>').then(lbSet).catch(() => {}); api('<?= site_url('avcode/merge') ?>').then(lbJob).catch(() => {}); histLoad(); api(U.folders).then(fdPaint).catch(e => { $('fdSt').textContent = '실패: ' + e.message; }); acLoad(); });

})();
</script>
<?= $this->endSection() ?>
