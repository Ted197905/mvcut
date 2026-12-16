<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf" data-name="<?= csrf_token() ?>" content="<?= csrf_hash() ?>">
<meta name="expired-url" content="<?= site_url('session/expired') ?>">
<?php $extV = json_decode((string) @file_get_contents(ROOTPATH . 'extension/manifest.json'), true)['version'] ?? ''; // the extension version this code expects (app.js reloads an older one) ?>
<meta name="mvcut-ext" content="<?= esc($extV, 'attr') ?>">
<title>MV Cut<?= ! empty($title) && $title !== 'MV Cut' ? ' - ' . esc($title) : '' ?></title>
<?= view('partials/favicon') ?>
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css">
<link rel="stylesheet" href="<?= asset_url('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= asset_url('assets/css/glass.css') ?>">
<?php if (session()->get('user_id')): // browser errors -> app_log, before any page script runs ?>
<script>
(function () {
  var n = 0, u = <?= json_encode(site_url('log/js')) ?>;
  function send(msg, detail) {
    if (n++ > 4) return;
    var c = document.querySelector('meta[name="csrf"]'), b = new FormData();
    b.append('msg', msg); b.append('detail', detail || ''); b.append('url', location.href);
    if (c) b.append(c.dataset.name, c.content);
    try { fetch(u, { method: 'POST', body: b, keepalive: true, credentials: 'same-origin' }).catch(function () {}); } catch (e) {}
  }
  window.addEventListener('error', function (e) {
    if (!e.message) return;   // resource load failures carry no message
    send(e.message, (e.filename || '') + ':' + (e.lineno || 0) + ':' + (e.colno || 0) + '\n' + (e.error && e.error.stack || ''));
  });
  window.addEventListener('unhandledrejection', function (e) {
    var r = e.reason;
    send('unhandledrejection: ' + (r && r.message || String(r)), (r && r.stack) || '');
  });
})();
</script>
<?php endif ?>
<?= $this->renderSection('head') ?>
</head>
<?php
$uid   = session()->get('user_id');
$admin = session()->get('role') === 'admin';
$uri   = uri_string();
$on    = static fn (string ...$p) => array_filter($p, static fn ($x) => str_starts_with($uri, $x)) ? ' active' : '';
// sidebar icons (24px grid, stroked)
$ic = static fn (string $d) => '<svg class="ni" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$I = [
  'library'  => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
  'youtube'  => '<rect x="2.5" y="5" width="19" height="14" rx="4"/><path d="M10 9.2v5.6l4.8-2.8z"/>',
  'drafts'   => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
  'ssul'     => '<path d="M12 3l1.9 4.9L19 9.8l-4.9 1.9L12 17l-1.9-5.3L5 9.8l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
  'hnews'    => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M7 9h6M7 13h10M7 16.5h10"/>',
  'fanfic'   => '<path d="M12 20s-7-4.4-7-9.5A4 4 0 0 1 12 8a4 4 0 0 1 7 2.5C19 15.6 12 20 12 20z"/>',
  'hssul'    => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/>',
  'xquote'   => '<path d="M9 7H5v6h4v1a3 3 0 0 1-3 3"/><path d="M19 7h-4v6h4v1a3 3 0 0 1-3 3"/>',
  'collect'  => '<path d="M12 3v11"/><path d="M7.5 10L12 14.5 16.5 10"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
  'keywords' => '<path d="M5 9h14M5 15h14M10 4L8 20M16 4l-2 16"/>',
  'xwatch'   => '<path d="M12 3l7 3v5c0 4.6-3 8.3-7 10-4-1.700-7-5.400-7-10V6z"/><path d="M9 12l2.200 2.200L15.200 10"/>',
  'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.800v2.400M12 18.800v2.400M2.800 12h2.400M18.800 12h2.400M5.500 5.500l1.700 1.700M16.800 16.800l1.700 1.700M5.500 18.500l1.700-1.700M16.800 7.200l1.700-1.700"/>',
  'admin'    => '<circle cx="12" cy="8" r="3.500"/><path d="M5 20c.600-3.600 3.400-5.500 7-5.500s6.400 1.900 7 5.500"/>',
  'qwen'     => '<rect x="5" y="5" width="14" height="14" rx="3"/><path d="M9.500 9.500h5v5h-5zM9 2.500v2.500M15 2.500v2.500M9 19v2.500M15 19v2.500M2.500 9H5M2.500 15H5M19 9h2.500M19 15h2.500"/>',
  'avcode'   => '<circle cx="10.500" cy="10.500" r="6"/><path d="M15 15l5.500 5.500M8 10.500h5"/>',
  'logs'     => '<path d="M5 4h14v16H5z"/><path d="M9 9h6M9 13h6M9 17h3"/>',
  'out'      => '<path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4"/><path d="M15 8l4 4-4 4M19 12H9"/>',
];
$link = static fn (string $path, string $key, string $label, string $cls, string $extra = '') =>
    '<a class="nl' . $cls . '" href="' . site_url($path) . '">' . $ic($I[$key]) . '<span>' . $label . '</span>' . $extra . '</a>';
?>
<body class="<?= $uid ? 'has-side' : 'no-side' ?>">
<nav class="nav<?= $uid ? ' side' : '' ?>"><div class="in">
  <a class="brand" href="<?= site_url($uid ? 'library' : '/') ?>"><img src="<?= base_url('favicon/android-chrome-192x192.png') ?>" alt="" width="26" height="26"><span>MV Cut</span></a>
  <span class="spacer"></span>
  <button class="nav-toggle" type="button" id="navToggle" aria-controls="navLinks" aria-expanded="false" aria-label="메뉴"><span></span><span></span><span></span></button>
  <div class="nav-links" id="navLinks">
  <?php if ($uid): ?>
    <?= $link('library', 'library', '라이브러리', $on('library', 'edit', 'media')) ?>
    <?= $link('youtube', 'youtube', 'YouTube', $on('youtube')) ?>
    <?php if ($admin): ?>
      <div class="nav-sec">콘텐츠</div>
      <?= $link('drafts', 'drafts', '초안', $on('drafts')) ?>
      <?= $link('ssul', 'ssul', 'AI 썰', $on('ssul')) ?>
      <?= $link('fanfic', 'fanfic', '팬픽 썰', $on('fanfic')) ?>
      <?= $link('hnews', 'hnews', '한류 뉴스', $on('hnews')) ?>
      <?= $link('hssul', 'hssul', '한류 썰', $on('hssul')) ?>
      <?= $link('xquote', 'xquote', '인용 대상', $on('xquote')) ?>
    <?php endif ?>
    <div class="nav-sec">수집</div>
    <?php if ($admin): ?><?= $link('collect', 'collect', '수집', $on('collect')) ?><?= $link('avcode', 'avcode', '품번 검색', $on('avcode')) ?><?php endif ?>
    <?= $link('keywords', 'keywords', '키워드', $on('keywords')) ?>
    <div class="nav-sec">X</div>
    <?= $link('xwatch', 'xwatch', 'X 관리', $on('xwatch')) ?>
    <div class="nav-sec">시스템</div>
    <?= $link('settings', 'settings', '설정', $on('settings') ?: ($uri === 'account' ? ' active' : '')) ?>
    <?php if ($admin): ?>
      <?php $errs = \App\Libraries\AppLog::recentErrors() ?>
      <?= $link('admin', 'admin', '관리자', $uri === 'admin' ? ' active' : '') ?>
      <?= $link('qwen', 'qwen', 'Qwen4', $on('qwen')) ?>
      <?= $link('gemma', 'qwen', 'Gemma4', $on('gemma')) ?>
      <?= $link('admin/logs', 'logs', '로그', $on('admin/logs'), $errs ? '<span class="nav-badge" title="24시간 안의 오류">' . $errs . '</span>' : '') ?>
    <?php endif ?>
    <div class="nav-foot">
      <span class="nav-user"><span class="nav-av"><?= esc(mb_substr((string) session()->get('display_name'), 0, 1)) ?></span><span class="nav-name"><?= esc(session()->get('display_name')) ?></span></span>
      <form method="post" action="<?= site_url('logout') ?>"><?= csrf_field() ?><button class="linkbtn" type="submit" title="로그아웃" aria-label="로그아웃"><?= $ic($I['out']) ?><span>로그아웃</span></button></form>
    </div>
  <?php else: ?>
    <a href="<?= site_url('youtube') ?>" class="<?= trim($on('youtube')) ?>">YouTube</a>
    <a href="<?= site_url('login') ?>" class="<?= trim($on('login')) ?>">로그인</a>
    <a class="nav-cta" href="<?= site_url('register') ?>">시작하기</a>
  <?php endif ?>
  </div>
</div></nav>
<?= $this->renderSection('content') ?>
<script src="<?= asset_url('assets/js/app.js') ?>"></script>
<?php if (session()->get('role') === 'admin'): ?><?= view('partials/opsbar') ?><?= view('partials/chatwatch') ?><?php endif ?>
<?= $this->renderSection('scripts') ?>
</body>
</html>
