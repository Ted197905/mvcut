<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<main class="wide settings">
  <h1>설정</h1>
  <?= view('partials/alerts') ?>

  <?php if ($auto): ?>
  <section class="set-card" id="auto">
    <h2>자동 기능</h2>
    <p class="muted small" style="margin-bottom:14px">서버가 스스로 돌리는 작업입니다. 끄면 다음 차례부터 멈추고, 지금 하던 작업은 그 한 건까지 마칩니다.</p>
    <?php $g = null; foreach ($auto as $r): ?>
      <?php if ($r['group'] !== $g): $g = $r['group']; ?><div class="auto-group"><?= esc($g) ?></div><?php endif ?>
      <div class="auto-row<?= $r['on'] ? '' : ' off' ?>">
        <div class="auto-txt"><b><?= esc($r['label']) ?></b><span class="muted small"><?= esc($r['about']) ?></span><span class="small auto-st"><?= esc($r['state']) ?></span></div>
        <label class="sw" title="켜기/끄기"><input type="checkbox" data-key="<?= esc($r['key'], 'attr') ?>"<?= $r['on'] ? ' checked' : '' ?>><span></span></label>
      </div>
    <?php endforeach ?>
  </section>
  <script>
  document.getElementById('auto').addEventListener('change', async (e) => {
    const c = e.target.closest('input[data-key]');
    if (!c) return;
    const csrf = MV.csrf(), fd = new FormData();
    fd.append('key', c.dataset.key); fd.append('on', c.checked ? '1' : '0');
    if (csrf) fd.append(csrf.name, csrf.hash);
    c.disabled = true;
    try {
      const r = await fetch(<?= json_encode(site_url('settings/auto')) ?>, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf ? csrf.hash : '' } });
      if (!r.ok) throw new Error(MV.httpError(r.status));
      const row = c.closest('.auto-row');
      row.classList.toggle('off', !c.checked);
      row.querySelector('.auto-st').textContent = c.checked ? '켜짐' : '꺼짐';
    } catch (err) { c.checked = !c.checked; alert('저장하지 못했습니다: ' + err.message); }
    c.disabled = false;
  });
  </script>
  <?php endif ?>

  <section class="set-card" id="telegram">
    <h2>텔레그램 알림 <?php if (! empty($tg['chat_id'])): ?><span class="ck-badge ok">연결됨</span><?php elseif (! empty($tg['token'])): ?><span class="ck-badge warn">채팅 연결 필요</span><?php else: ?><span class="ck-badge none">미설정</span><?php endif ?></h2>
    <p class="muted small" style="margin-bottom:14px">봇 연결만 남겨 둔 상태입니다. 지금은 이 알림을 보내는 기능이 없습니다.</p>
    <?php if (empty($tg['token'])): ?>
      <ol class="small" style="margin:0 0 14px;padding-left:20px;line-height:1.7">
        <li>텔레그램에서 <b>@BotFather</b>를 열고 <code>/newbot</code> 을 보냅니다.</li>
        <li>봇 이름과 아이디(끝이 bot)를 정하면 <b>토큰</b>(숫자:문자열)을 줍니다.</li>
        <li>그 토큰을 아래에 붙여 넣고 저장합니다.</li>
      </ol>
      <form method="post" action="<?= site_url('settings/telegram') ?>" class="ck-actions"><?= csrf_field() ?>
        <input type="hidden" name="action" value="token">
        <input class="input" name="token" placeholder="123456789:AA..." autocomplete="off" required style="max-width:420px">
        <button class="btn sm" type="submit">토큰 저장</button>
      </form>
    <?php else: ?>
      <p class="small" style="margin:0 0 12px">봇: <b>@<?= esc($tg['bot'] ?? '') ?></b><?php if (! empty($tg['chat_id'])): ?> · 받는 사람: <?= esc($tg['chat'] ?? $tg['chat_id']) ?><?php endif ?></p>
      <?php if (empty($tg['chat_id'])): ?>
        <p class="small" style="margin:0 0 12px">텔레그램에서 <a href="https://t.me/<?= esc($tg['bot'] ?? '', 'attr') ?>" target="_blank" rel="noopener">@<?= esc($tg['bot'] ?? '') ?></a> 을 열고 <b>시작</b>을 누른 다음 "채팅 연결"을 누르세요.</p>
      <?php endif ?>
      <div class="ck-actions">
        <form method="post" action="<?= site_url('settings/telegram') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="link"><button class="btn sm" type="submit"><?= empty($tg['chat_id']) ? '채팅 연결' : '채팅 다시 연결' ?></button></form>
        <?php if (! empty($tg['chat_id'])): ?>
          <form method="post" action="<?= site_url('settings/telegram') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="test"><button class="btn sm secondary" type="submit">테스트 보내기</button></form>
        <?php endif ?>
        <form method="post" action="<?= site_url('settings/telegram') ?>" onsubmit="return confirm('텔레그램 알림 설정을 삭제할까요?')"><?= csrf_field() ?><input type="hidden" name="action" value="off"><button class="btn sm ghost" type="submit">해제</button></form>
      </div>
    <?php endif ?>
  </section>

  <section class="set-card" id="ext">
    <h2>크롬 확장 연결</h2>
    <p class="muted small">확장을 설치한 브라우저마다 키를 따로 발급하고, 그 브라우저에서 할 동작을 따로 켜고 끕니다. 꺼 둔 동작은 서버가 받지 않고 확장도 시작하지 않습니다(확장이 5분마다 상태를 받을 때 반영). 메인 브라우저는 확장 설정 화면에서도 모든 브라우저의 스위치를 바꿀 수 있습니다.</p>
    <?php if ($token): ?>
      <p class="small">아래 키를 그 브라우저의 확장 설정에 붙여 넣으세요. 이 화면을 벗어나면 다시 볼 수 없습니다.</p>
      <input class="input" readonly value="<?= esc($token) ?>" onclick="this.select()" style="font-family:ui-monospace,monospace;margin-bottom:12px">
    <?php endif ?>
    <?php foreach ($devices as $d): ?>
      <div class="xd" data-id="<?= (int) $d['id'] ?>">
        <div class="xd-head"><b><?= esc($d['name']) ?></b><?php if ($d['is_main']): ?><span class="ck-badge ok">메인</span><?php endif ?>
          <span class="muted small"><?= $d['last_seen_at'] ? '마지막 접속 ' . esc(\App\Libraries\XWatch::kst(strtotime($d['last_seen_at'] . ' UTC'), 'n/j H:i')) : '아직 접속 없음' ?><?= $d['version'] ? ' · 확장 ' . esc($d['version']) : '' ?></span>
          <span style="flex:1"></span>
          <?php if (! $d['is_main']): ?><form method="post" action="<?= site_url('settings/device/' . (int) $d['id']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="main"><button class="linkbtn small" type="submit">메인으로</button></form><?php endif ?>
          <form method="post" action="<?= site_url('settings/device/' . (int) $d['id']) ?>" onsubmit="return confirm('이 브라우저의 키를 지울까요? 그 브라우저의 확장은 서버와 더 이상 동작하지 않습니다.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="linkbtn small" type="submit" style="color:var(--red)">키 삭제</button></form>
        </div>
        <div class="xd-feats">
          <?php foreach (\App\Libraries\XWatch::FEATURES as $k => [$name, $about]): ?>
            <label title="<?= esc($about) ?>"><input type="checkbox" data-feat="<?= $k ?>"<?= $d['features'][$k] ? ' checked' : '' ?>> <?= esc($name) ?></label>
          <?php endforeach ?>
        </div>
      </div>
    <?php endforeach ?>
    <?php if (! $devices): ?><p class="muted small">발급한 키가 없습니다.</p><?php endif ?>
    <form method="post" action="<?= site_url('settings/token') ?>" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px"><?= csrf_field() ?>
      <input class="input" name="name" maxlength="60" placeholder="브라우저 이름 (예: 노트북 크롬)" required style="max-width:260px">
      <button class="btn sm secondary" type="submit">새 키 발급</button></form>
    <p class="muted small" style="margin-top:14px">서버 주소: <code><?= esc(rtrim(base_url(), '/')) ?></code></p>
    <style>
      .xd { background: var(--bg); border-radius: 12px; padding: 10px 14px; margin-bottom: 8px; box-shadow: inset 0 0 0 1px var(--separator); }
      .xd-head { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; }
      .xd-head form { margin: 0; }
      .xd-feats { display: flex; flex-wrap: wrap; gap: 6px 16px; margin-top: 8px; font-size: 14px; }
      .xd-feats label { display: inline-flex; gap: 5px; align-items: center; margin: 0; cursor: pointer; }
    </style>
    <script>
      document.querySelectorAll('.xd input[data-feat]').forEach((c) => c.addEventListener('change', async () => {
        const csrf = MV.csrf(), b = new FormData();
        b.append('action', 'feature'); b.append('key', c.dataset.feat); b.append('on', c.checked ? '1' : '0');
        if (csrf) b.append(csrf.name, csrf.hash);
        try {
          const r = await (await fetch(<?= json_encode(rtrim(site_url('settings/device'), '/')) ?> + '/' + c.closest('.xd').dataset.id, { method: 'POST', body: b, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
          if (!r.ok) throw new Error();
        } catch (e) { c.checked = !c.checked; alert('저장하지 못했습니다.'); }
      }));
    </script>
  </section>

  <section class="set-card">
    <h2>계정 정보</h2>
    <form method="post" action="<?= site_url('settings/account') ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field"><label for="display_name">이름</label>
        <input class="input" type="text" id="display_name" name="display_name" value="<?= esc(old('display_name', $user['display_name'])) ?>" maxlength="60" required></div>
      <div class="field"><label for="email">이메일</label>
        <input class="input" type="email" id="email" name="email" value="<?= esc(old('email', $user['email'])) ?>" maxlength="190" required></div>
      <p class="muted small">이메일이나 비밀번호를 바꾸려면 현재 비밀번호가 필요합니다.</p>
      <div class="field"><label for="current_password">현재 비밀번호</label>
        <input class="input" type="password" id="current_password" name="current_password" autocomplete="current-password"></div>
      <div class="field"><label for="new_password">새 비밀번호 (8자 이상, 바꾸지 않으려면 비워 두세요)</label>
        <input class="input" type="password" id="new_password" name="new_password" autocomplete="new-password"></div>
      <div class="field"><label for="new_password_confirm">새 비밀번호 확인</label>
        <input class="input" type="password" id="new_password_confirm" name="new_password_confirm" autocomplete="new-password"></div>
      <button class="btn" type="submit">계정 정보 저장</button>
    </form>
  </section>

  <section class="set-card">
    <h2>가져오기 로그인 쿠키</h2>
    <p class="muted small" style="margin-bottom:18px">로그인해야 보이는 게시물을 가져오려면 브라우저에서 내보낸 쿠키가 필요합니다. 비밀번호는 저장하지 않습니다. 쿠키는 서버 전체가 함께 사용하며, 등록한 계정으로 접속합니다.</p>

    <?php foreach ($cookies as $key => $c): ?>
      <?php
        $state = ! $c['exists'] ? ['none', '미등록']
               : ($c['expired'] ? ['bad', '만료됨']
               : ($c['failure'] ? ['bad', '오류']
               : ($c['soon'] ? ['warn', '곧 만료'] : ['ok', '정상'])));
      ?>
      <div class="ck">
        <div class="ck-head">
          <b><?= esc($c['label']) ?></b>
          <span class="ck-badge <?= $state[0] ?>"><?= esc($state[1]) ?></span>
        </div>

        <?php if ($c['exists']): ?>
          <dl class="list">
            <div class="row"><dt>등록</dt><dd><?= esc(date('Y-m-d H:i', (int) $c['uploaded'])) ?></dd></div>
            <div class="row"><dt>만료</dt><dd><?= $c['expires'] ? esc(date('Y-m-d', (int) $c['expires'])) . ($c['expired'] ? '' : ' (' . (int) ceil(($c['expires'] - time()) / 86400) . '일 남음)') : '알 수 없음' ?></dd></div>
            <div class="row"><dt>쿠키</dt><dd><?= esc(implode(', ', array_slice($c['names'], 0, 8))) ?></dd></div>
          </dl>
          <?php if ($c['expired'] || $c['failure']): ?>
            <p class="ck-alert">쿠키를 다시 발급받아야 합니다.<?php if ($c['failure']): ?> 마지막 실패(<?= esc(date('m-d H:i', (int) $c['failure']['at'])) ?>): <?= esc($c['failure']['message']) ?><?php endif ?></p>
          <?php elseif ($c['soon']): ?>
            <p class="ck-alert warn">곧 만료됩니다. 미리 다시 내보내 두세요.</p>
          <?php endif ?>
        <?php else: ?>
          <p class="muted small">등록된 쿠키가 없습니다. 로그인이 필요한 게시물은 가져올 수 없습니다.</p>
        <?php endif ?>

        <div class="ck-actions">
          <form method="post" action="<?= site_url('settings/cookies/' . $key) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input class="input" type="file" name="cookies" accept=".txt,text/plain" required>
            <button class="btn sm" type="submit"><?= $c['exists'] ? '교체' : '등록' ?></button>
          </form>
          <?php if ($c['exists']): ?>
            <form method="post" action="<?= site_url('settings/cookies/' . $key . '/delete') ?>">
              <?= csrf_field() ?>
              <button class="btn sm ghost" type="submit">삭제</button>
            </form>
          <?php endif ?>
        </div>
      </div>
    <?php endforeach ?>

    <details class="ck-help">
      <summary>쿠키 내보내는 방법</summary>
      <ol>
        <li>Chrome에 쿠키 내보내기 확장을 설치합니다 (예: Get cookies.txt LOCALLY).</li>
        <li>해당 사이트에 로그인한 상태에서 확장 아이콘을 눌러 Netscape 형식으로 Export 합니다.</li>
        <li>내려받은 <code>cookies.txt</code>를 위에서 업로드합니다.</li>
        <li>YouTube는 쿠키가 자주 바뀝니다. 시크릿 창에서 로그인해 내보낸 뒤, 로그아웃하지 말고 그 창을 바로 닫으면 오래 갑니다.</li>
      </ol>
      <p class="muted small">쿠키는 보통 수주에서 수개월 뒤 만료됩니다. 가져오기가 실패하면 이 화면에 다시 발급하라고 표시됩니다.</p>
    </details>
  </section>
</main>
<?= $this->endSection() ?>
