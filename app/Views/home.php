<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<section class="hero">
  <div class="pill"><i></i>SNS용 비디오 편집기</div>
  <h1>모으고, 자르고,<br>바로 올리세요</h1>
  <p>여러 플랫폼의 영상과 이미지를 모아, 가볍고 빠르게 편집해서 SNS에 올리세요.</p>
  <div class="actions">
    <a class="btn lg" href="<?= site_url('register') ?>">시작하기</a>
    <a class="btn lg secondary" href="<?= site_url('login') ?>">로그인</a>
  </div>
</section>
<section class="features">
  <div class="feature"><span class="fi"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg></span><h4>라이브러리</h4><p>업로드하거나 SNS 링크로 가져온 원본을 한 곳에 모읍니다.</p></div>
  <div class="feature"><span class="fi"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M8.5 8l11.500 9M8.500 16L20 7"/></svg></span><h4>Timeline Crop / Cut</h4><p>필요한 구간만 남기거나, 중간을 잘라내고 이어붙입니다.</p></div>
  <div class="feature"><span class="fi"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2v16h16"/><path d="M2 6h16v16"/></svg></span><h4>Screen Crop / Cut</h4><p>화면 영역을 SNS 규격에 맞게 자르거나 가립니다.</p></div>
  <div class="feature"><span class="fi"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h13l-3-3M20 16H7l3 3"/></svg></span><h4>Format Convert</h4><p>원하는 포맷과 해상도로 변환해서 바로 내려받습니다.</p></div>
</section>
<?= $this->endSection() ?>
