<?php

namespace App\Controllers;

use App\Libraries\Ops as O;

/**
 * /avcode - admin only. Product code lookup: avdbs / r18.dev / Google Images ("code", "code cover") in iframes through
 * a proxy (the sites refuse framing), Japanese info from missav (text only, no frame) and r18.dev JSON, translated to
 * Korean by the local Gemma4 (Qwen::MODELS['gemma']).
 */
class Avcode extends BaseController
{
    private const MISSAV = 'https://missav123.com/dm285/ja/%s';
    private const R18_DVD = 'https://r18.dev/videos/vod/movies/detail/-/dvd_id=%s/json';
    private const R18_COMBINED = 'https://r18.dev/videos/vod/movies/detail/-/combined=%s/json';
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
    /** r18.dev is asked under our own name: Cloudflare there sends its check page to a request that says it is Chrome and is not (2026-12-30) */
    private const UA_OWN = 'MVCut/1.0 (+https://mvcut.blackout.kr)';
    /** missav info rows, in page order */
    private const LABELS = ['配信開始日', '品番', 'タイトル', '女優', '男優', 'ジャンル', 'シリーズ', 'メーカー', '監督', 'レーベル'];

    public function index()
    {
        return view('avcode/index', ['title' => '품번 검색']);
    }

    private static function code(string $q): string
    {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', preg_replace('/[\s-]+/u', '-', trim($q))));   // "sone 720" -> SONE-720
        return str_contains($c, '-') ? $c : preg_replace('/^(.*?[A-Z])(\d+)$/', '$1-$2', $c);   // "ABW296" -> ABW-296: letters, hyphen, number
    }

    /** [status, body, final url] */
    private static function get(string $url, int $timeout = 20): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_ENCODING => '', CURLOPT_USERAGENT => str_starts_with($url, 'https://r18.dev/') ? self::UA_OWN : self::UA,
            CURLOPT_HTTPHEADER => ['Accept-Language: ja,ko;q=0.9,en;q=0.8'],
        ]);
        $body = curl_exec($ch);
        $res = [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $body === false ? '' : (string) $body,
                (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), $body === false ? curl_error($ch) : ''];
        curl_close($ch);
        return $res;
    }

    /** HTML -> lines; block tags break lines, inline tags do not (so "label: <a>value</a>" stays on one line) */
    private static function text(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $html);
        $html = preg_replace('#<(br|/?(div|p|li|ul|ol|h[1-6]|tr|table|section|article|header|footer|nav|dd|dt|dl))\b[^>]*>#i', "\n", $html);
        $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_map(static fn ($l) => trim(preg_replace('/[ \t\x{3000}]+/u', ' ', $l)), explode("\n", $t));
        return implode("\n", array_values(array_filter($lines, static fn ($l) => $l !== '')));
    }

    private static function meta(string $html, string $prop): string
    {
        if (preg_match('#<meta[^>]+(?:property|name)=["\']' . preg_quote($prop, '#') . '["\'][^>]+content=["\']([^"\']*)#i', $html, $m)
            || preg_match('#<meta[^>]+content=["\']([^"\']*)["\'][^>]+(?:property|name)=["\']' . preg_quote($prop, '#') . '["\']#i', $html, $m)) {
            return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return '';
    }

    private function missav(string $code): array
    {
        $url = sprintf(self::MISSAV, strtolower($code));
        [$st, $html, , $err] = self::get($url);
        if ($st !== 200) return ['url' => $url, 'error' => $err ?: "HTTP $st"];
        $text = self::text($html);
        $title = preg_match('#<h1\b[^>]*>(.*?)</h1>#is', $html, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : self::meta($html, 'og:title');
        $info = [];
        foreach (explode("\n", $text) as $line) {
            foreach (self::LABELS as $lb) {
                if (! isset($info[$lb]) && preg_match('/^' . preg_quote($lb, '/') . '\s*[:：]\s*(.+)$/u', $line, $m)) $info[$lb] = trim($m[1]);
            }
        }
        return ['url' => $url, 'title' => $title, 'description' => self::meta($html, 'og:description') ?: self::meta($html, 'description'),
                'info' => $info, 'found' => $title !== '' || $info];
    }

    /** r18.dev: the dvd_id JSON with the "combined" one over it; ['error' => ...] when it does not answer */
    private const R18_BLOCKED = 'HTTP 403 (오늘은 재시도 안 함)';

    private static function r18data(string $code): array
    {
        // a 403 (Cloudflare's check page) stops every further request for that day (server's date)
        if ((self::store('r18block')['day'] ?? '') === date('Y-m-d')) return ['error' => self::R18_BLOCKED];
        [$st, $body, , $err] = self::get(sprintf(self::R18_DVD, rawurlencode($code)));
        $d = $st === 200 ? json_decode($body, true) : null;
        if ($st === 403) { self::store('r18block', ['day' => date('Y-m-d')]); return ['error' => self::R18_BLOCKED]; }
        if (! is_array($d)) return ['error' => $err ?: "HTTP $st"];
        if (! empty($d['content_id'])) {
            [$st2, $b2] = self::get(sprintf(self::R18_COMBINED, rawurlencode((string) $d['content_id'])));
            $c = $st2 === 200 ? json_decode($b2, true) : null;
            if (is_array($c)) $d = array_merge($d, $c);
        }
        return $d;
    }

    /** $raw: r18.dev's JSON as the extension read it in the browser (the server itself gets Cloudflare's check page since 2026-12-26) */
    private function r18(string $code, ?array $raw = null): array
    {
        $d = $raw ?? self::r18data($code);
        if (isset($d['error'])) return $d;
        // field names differ between endpoints: keep every *_ja value and every value written in kana/kanji
        $ja = [];
        $walk = static function ($k, $v) use (&$walk, &$ja) {
            if (is_string($v) && (str_ends_with($k, '_ja') || preg_match('/[\x{3040}-\x{30ff}\x{4e00}-\x{9fff}]/u', $v))) $ja[$k . ': ' . $v] = true;
            elseif (is_array($v)) foreach ($v as $kk => $vv) $walk(is_int($kk) ? $k : ($k === '' ? $kk : "$k.$kk"), $vv);
        };
        $walk('', $d);
        $names = static fn ($list, string $key): string => implode(', ', array_filter(array_map(
            static fn ($p) => is_array($p) ? trim((string) ($p[$key] ?? '')) : '', is_array($list) ? $list : [])));
        return ['title_ja' => (string) ($d['title_ja'] ?? ''), 'actresses_kana' => $names($d['actresses'] ?? [], 'name_kana'),
                'directors_kanji' => $names($d['directors'] ?? [], 'name_kanji'),
                'content_id' => $d['content_id'] ?? '', 'release_date' => $d['release_date'] ?? '', 'runtime' => $d['runtime_mins'] ?? ($d['runtime_minutes'] ?? ''),
                'cover' => (string) ($d['jacket_full_url'] ?? ($d['images']['jacket_image']['large2'] ?? '')), 'ja' => array_keys($ja),
                'actresses' => array_values(array_map(static fn ($a) => ['kanji' => (string) ($a['name_kanji'] ?? ''), 'kana' => (string) ($a['name_kana'] ?? ''),
                    'romaji' => (string) ($a['name_romaji'] ?? ''), 'image' => trim((string) ($a['image_url'] ?? ''))], array_filter((array) ($d['actresses'] ?? []), 'is_array')))];
    }

    private const IMG_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private static function coverFile(string $code, string $kind, string $ext): string
    {
        return WRITEPATH . 'avcovers/' . $code . '-' . $kind . '.' . $ext;
    }

    /** what the page gets for a code: the saved search, the translations made, which covers are kept */
    /**
     * data.times[site] = ['last' => unix time of the last try, 'result' => '' (read) or why it failed,
     * 'data' => unix time the data kept was read]. Records from before 2026-12-27 have none.
     */
    private static function stamp(array &$d, string $site, string $err): void
    {
        $t = is_array($d['times'][$site] ?? null) ? $d['times'][$site] : [];
        $t['last'] = time();
        $t['result'] = mb_substr($err, 0, 200);
        if ($err === '') $t['data'] = $t['last'];
        $d['times'][$site] = $t;
    }

    private static function recordOut(array $row): array
    {
        $d = json_decode((string) $row['data'], true) ?: [];
        $v = strtotime((string) $row['updated_at']) ?: 0;
        $cover = static fn (string $kind) => $row['cover_' . $kind] !== '' ? site_url('avcode/cover/' . $kind . '/' . $row['code']) . '?v=' . $v : '';
        return $d + ['code' => $row['code'], 'ko' => json_decode((string) $row['ko'], true) ?: (object) [],
                     'covers' => ['auto' => $cover('auto'), 'up' => $cover('up')], 'saved_at' => self::kst((string) $row['updated_at'])];
    }

    private static function kst(string $utc): string
    {
        return $utc === '' ? '' : (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Seoul'))->format('m-d H:i');
    }

    /**
     * GET /avcode/search?q=NNPJ-567[&fresh=1] - a code searched before comes back from av_codes ("saved": true) unless
     * fresh is asked; a new search is stored there, r18.dev's cover with it.
     */
    public function search()
    {
        $code = self::code((string) $this->request->getGet('q'));
        if (strlen($code) < 3) return $this->response->setStatusCode(400)->setJSON(['error' => '품번을 입력하세요.']);
        $e = rawurlencode($code);
        session_write_close();
        $db = db_connect();
        $now = gmdate('Y-m-d H:i:s');
        $row = $db->table('av_codes')->where('code', $code)->get()->getRowArray();
        if ($row && ! $this->request->getGet('fresh') && $this->request->getGet('only') !== 'r18') {
            $db->table('av_codes')->where('id', $row['id'])->set('searches', 'searches+1', false)->update();
            return $this->response->setJSON(self::recordOut($row) + ['saved' => true]);
        }
        // only=r18: r18.dev alone is asked again, the rest of the record stays. only=missav: nothing is asked here (the page
        // reads missav through the extension and records it)
        $only = (string) $this->request->getGet('only');
        if ($row && $only === 'missav') return $this->response->setJSON(self::recordOut($row) + ['saved' => true]);
        if ($row && $only === 'r18') {
            $d = json_decode((string) $row['data'], true) ?: [];
            $r18 = $this->r18($code);
            $set = ['updated_at' => $now];
            unset($d['r18_fail']);
            self::stamp($d, 'r18', (string) ($r18['error'] ?? ''));
            if (! isset($r18['error'])) {
                $d['r18'] = $r18;
                if (! empty($r18['content_id']) && isset($d['frames'][0])) $d['frames'][0] = ['r18.dev', 'https://r18.dev/videos/vod/movies/detail/-/id=' . rawurlencode((string) $r18['content_id']) . '/', false];
                $set['cover_auto'] = self::coverKeep($code, (string) ($r18['cover'] ?? ''), (string) $row['cover_auto']);
            } elseif (is_array($d['r18'] ?? null) && ! isset($d['r18']['error'])) $d['r18_fail'] = (string) $r18['error'];
            else $d['r18'] = $r18;
            $db->table('av_codes')->where('id', $row['id'])->update($set + ['data' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            return $this->response->setJSON(self::recordOut($db->table('av_codes')->where('id', $row['id'])->get()->getRowArray()) + ['saved' => true]);
        }
        $set = $this->gather($code, $row ?: null);
        if ($row) $db->table('av_codes')->where('id', $row['id'])->set('searches', 'searches+1', false)->update($set);
        else $db->table('av_codes')->insert($set + ['code' => $code, 'searches' => 1, 'created_at' => $now]);
        return $this->response->setJSON(self::recordOut($db->table('av_codes')->where('code', $code)->get()->getRowArray()) + ['saved' => false]);
    }

    /** what a search stores for a code: r18.dev (and its cover as a file), the links, missav as the server sees it; $r18 given = not asked again */
    private function gather(string $code, ?array $row, bool $missav = true, ?array $r18 = null): array
    {
        $e = rawurlencode($code);
        $r18 = $r18 ?? $this->r18($code);
        $old = $row ? (json_decode((string) $row['data'], true) ?: []) : [];
        // r18.dev failed and the record has its data from before: that stays, the failure is only noted
        $fail = '';
        if (isset($r18['error']) && is_array($old['r18'] ?? null) && ! isset($old['r18']['error'])) { $fail = (string) $r18['error']; $r18 = $old['r18']; }
        // the r18.dev page is addressed by content id (dvd_id= answers 404 for the page, 200 only for /json)
        $r18Page = 'https://r18.dev/videos/vod/movies/detail/-/' . (! empty($r18['content_id']) ? 'id=' . rawurlencode((string) $r18['content_id']) : "dvd_id=$e") . '/';
        $data = [
            'frames' => [
                ['r18.dev', $r18Page, false],
                ['Google "' . $code . '"', 'https://www.google.com/search?tbm=isch&q=' . rawurlencode('"' . $code . '"'), false],   // false: link only (Google Images needs its own scripts and origin, the proxy shows nothing)
                ['Google "' . $code . ' cover"', 'https://www.google.com/search?tbm=isch&q=' . rawurlencode($code . ' cover'), false],
            ],
            'missav' => $missav ? $this->missav($code) : ['url' => sprintf(self::MISSAV, strtolower($code)), 'error' => '아직 수집 안 함 (새로 검색)'],
            'r18' => $r18,
        ];
        if ($fail !== '') $data['r18_fail'] = $fail;
        if (isset($old['times'])) $data['times'] = $old['times'];
        self::stamp($data, 'r18', $fail !== '' ? $fail : (string) ($r18['error'] ?? ''));
        foreach (['checks', 'manual', 'ltx'] as $k) if (isset($old[$k])) $data[$k] = $old[$k];   // a fresh search keeps the ticks
        $ext = self::coverKeep($code, (string) ($r18['cover'] ?? ''), (string) ($row['cover_auto'] ?? ''));
        $set = ['data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'cover_auto' => $ext, 'updated_at' => gmdate('Y-m-d H:i:s')];
        return $set;
    }

    /** r18.dev's cover (a picture on DMM's host) is kept as a file: the extension of the file kept, $was when nothing new came */
    private static function coverKeep(string $code, string $url, string $was): string
    {
        if (! preg_match('#^https://pics\.dmm\.co\.jp/[\w./-]+\.(jpe?g|png|webp)$#i', $url)) return $was;
        [$st, $body] = self::get($url);
        $ext = $st === 200 ? (self::IMG_EXT[(string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($body)] ?? '') : '';
        if ($ext === '') return $was;
        if (! is_dir(WRITEPATH . 'avcovers')) mkdir(WRITEPATH . 'avcovers', 0775, true);
        foreach (glob(WRITEPATH . 'avcovers/' . $code . '-auto.*') ?: [] as $old) @unlink($old);
        return file_put_contents(self::coverFile($code, 'auto', $ext), $body) !== false ? $ext : $was;
    }

    /**
     * POST /avcode/r18 JSON {code, raw} - r18.dev's answer read by the extension in the user's browser, for a code the
     * server could not read itself. Goes into the code's record like the server's own; returns the record.
     */
    public function r18put()
    {
        $in = $this->request->getJSON(true) ?: [];
        $code = self::code((string) ($in['code'] ?? ''));
        $raw = $in['raw'] ?? null;
        $db = db_connect();
        $row = $db->table('av_codes')->where('code', $code)->get()->getRowArray();
        if (! $row || ! is_array($raw) || isset($raw['error']) || strlen((string) json_encode($raw)) > 400000) return $this->response->setStatusCode(400)->setJSON(['error' => '기록이 없거나 받은 내용이 올바르지 않습니다']);
        session_write_close();
        $r18 = $this->r18($code, $raw);
        $d = json_decode((string) $row['data'], true) ?: [];
        $d['r18'] = $r18;
        unset($d['r18_fail']);
        self::stamp($d, 'r18', '');
        if (! empty($r18['content_id']) && isset($d['frames'][0])) $d['frames'][0] = ['r18.dev', 'https://r18.dev/videos/vod/movies/detail/-/id=' . rawurlencode((string) $r18['content_id']) . '/', false];
        $db->table('av_codes')->where('id', $row['id'])->update(['data' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'cover_auto' => self::coverKeep($code, (string) ($r18['cover'] ?? ''), (string) $row['cover_auto']), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        return $this->response->setJSON(self::recordOut($db->table('av_codes')->where('id', $row['id'])->get()->getRowArray()));
    }

    /** POST /avcode/record JSON {code, missav?, avdbs?, checks?} - what the extension read, and which rows are ticked for the NFO, go into the code's record */
    public function record()
    {
        $in = $this->request->getJSON(true) ?: [];
        $db = db_connect();
        $row = $db->table('av_codes')->where('code', self::code((string) ($in['code'] ?? '')))->get()->getRowArray();
        if (! $row) return $this->response->setStatusCode(404)->setJSON(['error' => '검색 기록 없음']);
        $d = json_decode((string) $row['data'], true) ?: [];
        foreach (['missav', 'avdbs', 'checks', 'manual'] as $k) if (is_array($in[$k] ?? null)) $d[$k] = $in[$k];
        // missav as the extension read it; missav_fail: a try that failed and left the kept data as it was
        if (is_array($in['missav'] ?? null)) self::stamp($d, 'missav', isset($in['missav']['error']) ? (string) $in['missav']['error'] : (empty($in['missav']['found']) ? '정보 없음' : ''));
        elseif (is_string($in['missav_fail'] ?? null) && $in['missav_fail'] !== '') self::stamp($d, 'missav', $in['missav_fail']);
        if (is_bool($in['ltx'] ?? null)) $d['ltx'] = $in['ltx'];   // the LTX tick, written only when the user clicks it   // checks: the rows ticked for the NFO
        $db->table('av_codes')->where('id', $row['id'])->update(['data' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        return $this->response->setJSON(['ok' => true]);
    }

    /** GET /avcode/history -> the codes searched, newest first (60) */
    public function history()
    {
        $rows = db_connect()->table('av_codes')->select('code, updated_at')->where('searches >', 0)->orderBy('updated_at', 'DESC')->limit(60)->get()->getResultArray();
        return $this->response->setJSON(['codes' => array_map(static fn ($r) => ['code' => $r['code'], 'at' => self::kst((string) $r['updated_at'])], $rows),
                                         'total' => db_connect()->table('av_codes')->where('searches >', 0)->countAllResults()]);
    }

    /** GET /avcode/cover/{auto|up}/{CODE} - a kept cover */
    public function coverGet(string $kind, string $code)
    {
        $code = self::code($code);
        $row = db_connect()->table('av_codes')->where('code', $code)->get()->getRowArray();
        $ext = $row['cover_' . ($kind === 'up' ? 'up' : 'auto')] ?? '';
        $path = $ext !== '' ? self::coverFile($code, $kind === 'up' ? 'up' : 'auto', $ext) : '';
        if ($path === '' || ! is_file($path)) return $this->response->setStatusCode(404)->setBody('not found');
        session_write_close();
        return $this->response->setContentType(array_search($ext, self::IMG_EXT, true) ?: 'image/jpeg')->setHeader('Cache-Control', 'private, max-age=86400')->setBody((string) file_get_contents($path));
    }

    /** POST /avcode/cover/{CODE} multipart file - a cover uploaded by hand, kept apart from r18.dev's */
    public function coverUp(string $code)
    {
        $code = self::code($code);
        $db = db_connect();
        $row = $db->table('av_codes')->where('code', $code)->get()->getRowArray();
        $f = $this->request->getFile('file');
        if (! $row || ! $f || ! $f->isValid()) return $this->response->setStatusCode(400)->setJSON(['error' => '검색한 품번과 파일이 필요합니다.']);
        $ext = self::IMG_EXT[$f->getMimeType()] ?? '';
        if ($ext === '' || $f->getSize() > 30 * 1024 * 1024) return $this->response->setStatusCode(400)->setJSON(['error' => 'JPG, PNG, WEBP (30MB 이하)만 됩니다.']);
        foreach (glob(WRITEPATH . 'avcovers/' . $code . '-up.*') ?: [] as $old) @unlink($old);
        $f->move(WRITEPATH . 'avcovers', $code . '-up.' . $ext, true);
        $db->table('av_codes')->where('id', $row['id'])->update(['cover_up' => $ext, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        return $this->response->setJSON(['covers' => self::recordOut($db->table('av_codes')->where('id', $row['id'])->get()->getRowArray())['covers']]);
    }

    /**
     * POST /avcode/poster multipart {path, file} - the cover as cut in the editor goes beside the video as
     * <video name>-poster.jpg (the name Plex reads when a folder holds several videos), poster.jpg for a split work. Only in a registered folder.
     */
    public function poster()
    {
        [$file, $why] = self::videoIn((string) $this->request->getPost('path'));
        if ($file === null) return $this->response->setStatusCode(400)->setJSON(['error' => $why]);
        $f = $this->request->getFile('file');
        if (! $f || ! $f->isValid() || $f->getMimeType() !== 'image/jpeg') return $this->response->setStatusCode(400)->setJSON(['error' => 'JPEG 이미지가 필요합니다.']);
        $t = self::target($file);
        if ($t['why'] !== '') return $this->response->setStatusCode(400)->setJSON(['error' => $t['why']]);
        $dst = $t['poster'];
        if (! @copy($f->getTempName(), $dst)) return $this->response->setStatusCode(500)->setJSON(['error' => '포스터를 쓸 수 없습니다: ' . self::win($dst)]);
        return $this->response->setJSON(['ok' => true, 'poster' => self::win($dst)]);
    }

    /** GET /avcode/image?url= - the cover from DMM's picture host, served from here so the page's canvas may crop and save it */
    public function image()
    {
        $url = (string) $this->request->getGet('url');
        if (! preg_match('#^https://pics\.dmm\.co\.jp/[\w./-]+\.(jpe?g|png|webp)$#i', $url)) return $this->response->setStatusCode(400)->setBody('허용되지 않은 주소');
        session_write_close();
        [$st, $body, , $err] = self::get($url);
        $type = $body !== '' ? (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($body) : '';
        if ($st !== 200 || ! str_starts_with($type, 'image/')) return $this->response->setStatusCode(502)->setBody('가져오기 실패: ' . esc($err ?: "HTTP $st"));
        return $this->response->setContentType($type)->setHeader('Cache-Control', 'private, max-age=86400')->setBody($body);
    }

    private const TG = ['model' => 'translategemma:12b', 'tg' => true];
    private const TG_PROMPT = "You are a professional Japanese (ja) to Korean (ko) translator. Your goal is to accurately convey the meaning and nuances of the original Japanese text while adhering to Korean grammar, vocabulary, and cultural sensitivities.\nKeep every line on its own line, in the same order; leave the part before each colon, product codes, dates and numbers as they are.\nA word partly masked with 〇, ○, ●, * or × stands for the full word: restore it and write it in full in Korean, without any masking symbol.\nProduce only the Korean translation, without any additional explanations or commentary. Please translate the following Japanese text into Korean:\n\n\n";

    /** One Ollama chat, read as a stream so an aborted answer keeps what was written: [text, error, seconds] */
    private static function ask(array $m, string $text, float $temp, float $left): array
    {
        $payload = [
            'model' => $m['model'], 'stream' => true, 'think' => false, 'keep_alive' => (O::HOLD_AFTER / 60) . 'm',
            'messages' => [
                ['role' => 'system', 'content' => '일본어를 자연스러운 한국어로 번역하는 번역가. 줄 구조와 "키:" 부분은 그대로 두고 값만 번역한다. 품번, 날짜, 숫자, 영문 이름은 그대로 둔다. 원문에서 〇, ○, ●, *, × 같은 기호로 일부 글자를 가린 낱말은 가려진 글자를 채운 원래 낱말로 읽고, 번역문에도 기호 없이 온전한 낱말로 쓴다. 번역문만 출력한다.'],
                ['role' => 'user', 'content' => $text],
            ],
            'options' => ['temperature' => $temp, 'repeat_penalty' => 1.15, 'num_ctx' => 8192, 'num_predict' => 1500] + (isset($m['num_gpu']) ? ['num_gpu' => $m['num_gpu']] : []),
        ];
        if (! empty($m['tg'])) {   // TranslateGemma: its own request form (one user message), no "think" switch
            $payload = ['model' => $m['model'], 'stream' => true, 'keep_alive' => (O::HOLD_AFTER / 60) . 'm',
                        'messages' => [['role' => 'user', 'content' => self::TG_PROMPT . $text]], 'options' => ['temperature' => $temp, 'num_predict' => 800]];
        }
        $buf = $ko = $oerr = '';
        $line = static function (string $l) use (&$ko, &$oerr): void {
            $j = json_decode($l, true);
            if (! is_array($j)) return;
            $ko .= (string) ($j['message']['content'] ?? '');
            if (! empty($j['error'])) $oerr = (string) $j['error'];
        };
        $t0 = microtime(true);
        $ch = curl_init(rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/') . '/api/chat');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_TIMEOUT => (int) max(10, min(200, $left)),
                                CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$buf, $line): int {
                                    $buf .= $chunk;
                                    while (($p = strpos($buf, "\n")) !== false) { $line(substr($buf, 0, $p)); $buf = substr($buf, $p + 1); }
                                    return strlen($chunk);
                                }]);
        curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        $line($buf);
        // Gemma4 now and then writes a character as its bytes in text form ("<0xED><0x95><0xA5>" for "핥"): back to the character
        $ko = preg_replace_callback('/(?:<0x[0-9A-Fa-f]{2}>)+/', static function ($m) {
            $bytes = hex2bin(preg_replace('/<0x|>/', '', $m[0]));
            return mb_check_encoding($bytes, 'UTF-8') ? $bytes : '';
        }, $ko) ?? $ko;
        return [$ko, $oerr ?: $err, round(microtime(true) - $t0, 1)];
    }

    /**
     * POST /avcode/translate JSON {text, code, model: gemma | tg} -> {ko, skipped[]} with Gemma4 or TranslateGemma 12B.
     * Gemma4 (this build) falls into repeating one token on some words (2026-12-16: "ファビュラスな" -> "으로으로...", the
     * same place every time) and Ollama aborts the answer ("token repeat limit reached"). So: the lines finished before
     * the abort are kept, the line it broke on is tried once more alone with other sampling, left in Japanese if that
     * fails too, and the rest goes on from the next line. Every request is written to writable/logs/avcode-translate.log.
     */
    public function translate()
    {
        $in = $this->request->getJSON(true) ?: [];
        $text = mb_substr(trim((string) ($in['text'] ?? '')), 0, 12000);
        if ($text === '') return $this->response->setStatusCode(400)->setJSON(['error' => '번역할 내용이 없습니다.']);
        $tg = ($in['model'] ?? '') === 'tg';   // the page asks for both and the user picks
        $m = $tg ? self::TG : Qwen::MODELS['gemma'];
        session_write_close();
        set_time_limit(0);
        O::unloadOthers($m['model']);   // like the chat pages: other models leave the GPU
        $src = explode("\n", $text);
        $key = static fn (string $l): string => preg_match('/^([^:：]{1,40})[:：]/u', $l, $x) ? trim($x[1]) : '';
        $out = $skipped = $rounds = [];
        $pos = 0;
        $t0 = microtime(true);
        $fail = '';
        $budget = static fn (): float => 270 - (microtime(true) - $t0);   // nginx gives up at 300 s
        $japanese = static fn (string $l): bool => (bool) preg_match('/[\x{3040}-\x{30ff}\x{4e00}-\x{9fff}]/u', $l);
        $garbage = static fn (string $l): bool => (bool) preg_match('/(.{2,12}?)\1{3,}/u', $l);   // "으로나가으로나가으로나가..."
        // TranslateGemma: one block ([missav], [r18.dev]) at a time. Value by value it adds remarks in brackets and softens
        // more; given all lines at once it leaves the second block alone (both measured 2026-12-16). It translates the keys
        // too, so each answer line gives its value to the key of the line asked. A block whose answer has another number
        // of lines stays as it is.
        if ($tg) {
            $blocks = [[]];
            foreach ($src as $l) { if (trim($l) === '') $blocks[] = []; else $blocks[count($blocks) - 1][] = $l; }
            foreach ($blocks as $bi => $b) {
                if ($bi) $out[] = '';
                if (! $b) continue;
                if (! array_filter($b, $japanese) || $budget() < 20 || $fail !== '') { array_push($out, ...$b); continue; }
                [$ko, $err, $sec] = self::ask($m, implode("\n", $b), 0.2, $budget());
                $got = array_values(array_filter(array_map('trim', explode("\n", trim($ko))), static fn ($l) => $l !== ''));
                $fits = $err === '' && count($got) === count($b);
                $rounds[] = ['from' => count($out), 'asked' => count($b), 'kept' => $fits ? count($b) : 0, 'got' => count($got), 'sec' => $sec, 'error' => $err];
                if ($ko === '' && $err !== '' && ! array_filter($out)) { $fail = $err; continue; }   // Ollama itself is not answering
                foreach ($b as $i => $l) {
                    $k = preg_match('/^([^:：]{1,40}[:：]\s*)(.*)$/u', $l, $x) ? $x[1] : '';
                    $v = $fits ? ($k !== '' && preg_match('/^[^:：]{1,40}[:：]\s*(.*)$/u', $got[$i], $y) ? $y[1] : ($k !== '' ? '' : $got[$i])) : '';
                    $out[] = $v !== '' ? $k . $v : $l;
                }
            }
            if ($fail !== '') $out = [];
            $pos = count($src);
        }
        while ($pos < count($src) && count($rounds) < 12 && $budget() > 30) {
            [$ko, $err, $sec] = self::ask($m, implode("\n", array_slice($src, $pos)), 0.2, $budget());
            $got = explode("\n", rtrim($ko));
            $aborted = $err !== '';
            if ($aborted) array_pop($got);   // the line it was writing when it broke
            // only as far as the answer follows the lines asked ("key:" for "key:")
            $n = 0;
            foreach ($got as $i => $l) {
                if (! isset($src[$pos + $i]) || $garbage($l) || $key($src[$pos + $i]) !== '' && $key($l) !== $key($src[$pos + $i])) break;
                $n++;
            }
            if (! $aborted && $n < count($got) && $pos + count($got) === count($src) && ! array_filter($got, $garbage)) $n = count($got);   // complete answer, a key was translated: taken as it is
            $rounds[] = ['from' => $pos, 'asked' => count($src) - $pos, 'kept' => $n, 'sec' => $sec, 'error' => $err];
            array_push($out, ...array_slice($got, 0, $n));
            $pos += $n;
            if (! $aborted && $n === count($got)) { $pos = count($src); break; }
            if ($pos >= count($src)) break;
            if ($ko === '' && $n === 0 && ! str_contains($err, 'repeat')) { $fail = $err ?: '빈 응답'; break; }   // Ollama itself is not answering
            // the line it broke on, alone, with other sampling
            [$one, $e1, $s1] = self::ask($m, $src[$pos], 0.8, $budget());
            $one = trim(explode("\n", trim($one))[0] ?? '');
            $ok = $e1 === '' && $one !== '' && ! $garbage($one);
            $rounds[] = ['from' => $pos, 'asked' => 1, 'kept' => (int) $ok, 'sec' => $s1, 'error' => $e1, 'alone' => true];
            if (! $ok) $skipped[] = $src[$pos];
            $out[] = $ok ? $one : $src[$pos];
            $pos++;
        }
        for (; $pos < count($src) && $out; $pos++) { $skipped[] = $src[$pos]; $out[] = $src[$pos]; }   // out of time or rounds: the rest stays as it is
        foreach ($out as $i => $l) {   // came back as it was, still Japanese: not translated
            if (isset($src[$i]) && $l === $src[$i] && $japanese(preg_replace('/^[^:：]{1,40}[:：]/u', '', $l)) && ! in_array($l, $skipped, true)) $skipped[] = $l;
        }
        @file_put_contents(WRITEPATH . 'logs/avcode-translate.log', json_encode([
            'at' => date('Y-m-d H:i:s'), 'model' => $m['model'], 'code' => mb_substr((string) ($in['code'] ?? ''), 0, 20), 'lines' => count($src), 'chars' => mb_strlen($text),
            'sec' => round(microtime(true) - $t0, 1), 'rounds' => $rounds, 'skipped' => $skipped, 'fail' => $fail,
        ], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        if (! $out) return $this->response->setStatusCode(502)->setJSON(['error' => ($tg ? 'TranslateGemma: ' : 'Gemma4: ') . ($fail ?: '빈 응답')]);
        $res = ['ko' => implode("\n", $out), 'skipped' => $skipped];
        $db = db_connect();   // into the code's record, shown again with it
        $row = $db->table('av_codes')->where('code', self::code((string) ($in['code'] ?? '')))->get()->getRowArray();
        if ($row) {
            $all = json_decode((string) $row['ko'], true) ?: [];
            $all[$tg ? 'tg' : 'gemma'] = $res;
            $db->table('av_codes')->where('id', $row['id'])->update(['ko' => json_encode($all, JSON_UNESCAPED_UNICODE), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        }
        return $this->response->setJSON($res);
    }
    // ---- NFO: the actors of a video, kept in <video name>.nfo beside it (Kodi form; Plex 1.43.1+ reads it). The videos are
    // looked up by product code in the folders registered here (they lie in several places); the actors come from the
    // table av_actors (matched by the names avdbs gives, made when missing), whose photos this site serves.

    private const VIDEO = ['mp4', 'mkv', 'avi', 'wmv', 'mov', 'm4v', 'ts', 'mpg', 'iso', 'webm'];
    private const ACTOR_IMG = 'https://pics.dmm.co.jp/mono/actjpgs/';
    private const NFO_FIELDS = ['title', 'sorttitle', 'originaltitle', 'premiered', 'plot', 'director'];
    private const INDEX_AGE = 1800;   // the list of videos is read again when older than this (or on "다시 읽기")

    /** "T:\dir\x" or "/mnt/t/dir/x" -> the real path, only inside a Windows drive of this PC (/mnt/<letter>/) */
    private static function drive(string $p): ?string
    {
        $p = trim(trim($p), "\"'");
        if (preg_match('#^([A-Za-z]):[\\\\/]*(.*)$#s', $p, $m)) $p = '/mnt/' . strtolower($m[1]) . '/' . str_replace('\\', '/', $m[2]);
        $r = realpath($p);
        return $r !== false && preg_match('#^/mnt/[a-z](/|$)#', $r) ? $r : null;
    }

    /** a video in a registered folder: [real path, ''] or [null, why not] (the reason is shown on the page) */
    private static function videoIn(string $p): array
    {
        $p = trim(trim($p), "\"'");
        $raw = preg_match('#^([A-Za-z]):[\\\\/]*(.*)$#s', $p, $m) ? '/mnt/' . strtolower($m[1]) . '/' . str_replace('\\', '/', $m[2]) : $p;
        $real = realpath($raw);
        if ($real === false || ! is_file($real)) return [null, '영상 파일이 없습니다 (옮겨졌거나 이름이 바뀜): ' . self::win($raw) . ' -> "영상 목록 다시 읽기" 후 다시 검색'];
        $dirs = self::store('folders');
        if (! array_filter($dirs, static fn ($d) => str_starts_with($real, rtrim($d, '/') . '/'))) {
            return [null, '실제 위치가 등록 폴더 밖입니다: ' . self::win($real) . ' (등록 폴더: ' . implode(', ', array_map([self::class, 'win'], $dirs)) . ')'];
        }
        if (! in_array(strtolower(pathinfo($real, PATHINFO_EXTENSION)), self::VIDEO, true)) return [null, '영상 파일이 아닙니다: ' . self::win($real)];
        return [$real, ''];
    }

    /**
     * A split work: the video's folder holds 2+ parts of its code ("-part1", "_2", "-B" ...), each part once and no whole
     * file beside them -> [code, [path => part]], else null.
     */
    private static function parts(string $video): ?array
    {
        $k = self::nameCode(pathinfo($video, PATHINFO_FILENAME));
        if ($k === null) return null;
        $dir = dirname($video);
        $mine = [];
        foreach (scandir($dir) ?: [] as $n) {
            if (! in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), self::VIDEO, true) || ! is_file($dir . '/' . $n)) continue;
            $c = self::nameCode(pathinfo($n, PATHINFO_FILENAME));
            if ($c !== null && $c[0] === $k[0]) $mine[$dir . '/' . $n] = $c[1];
        }
        if (count($mine) < 2 || in_array('', $mine, true) || count(array_unique($mine)) !== count($mine)) return null;
        return [$k[0], $mine];
    }

    /** "2" -> 2, "B" -> 2 */
    private static function partNo(string $p): int
    {
        return ctype_digit($p) ? (int) $p : ord(strtoupper($p)) - 64;
    }

    /**
     * Where a video's NFO and poster go. One file: <video>.nfo, <video>-poster.jpg. A split work (Plex "-part1", "-part2"):
     * one NFO named after the folder and poster.jpg, so only when the folder holds that work alone ('why' says otherwise).
     */
    private static function target(string $video): array
    {
        $pp = self::parts($video);
        if ($pp === null) return ['nfo' => self::nfoPath($video), 'poster' => preg_replace('/\.[^.\/]+$/', '', $video) . '-poster.jpg', 'split' => false, 'part' => null, 'want' => '', 'why' => ''];
        $dir = dirname($video);
        $no = self::partNo($pp[1][$video] ?? '');
        $why = '';
        foreach (scandir($dir) ?: [] as $n) {
            if (! in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), self::VIDEO, true) || isset($pp[1][$dir . '/' . $n])) continue;
            $why = '폴더에 다른 영상(' . $n . ')도 있어 폴더 이름 NFO / poster.jpg를 쓸 수 없습니다. ' . $pp[0] . ' 파트만 있는 폴더로 옮기세요';
            break;
        }
        return ['nfo' => $dir . '/' . basename($dir) . '.nfo', 'poster' => $dir . '/poster.jpg', 'split' => true, 'part' => $no, 'want' => $pp[0] . '-part' . $no, 'why' => $why];
    }

    /** /mnt/t/a/b -> T:\a\b, as the user knows it */
    private static function win(string $p): string
    {
        return preg_match('#^/mnt/([a-z])(/.*)?$#', $p, $m) ? strtoupper($m[1]) . ':' . str_replace('/', '\\', $m[2] ?? '\\') : $p;
    }

    private static function nfoPath(string $video): string
    {
        return preg_replace('/\.[^.\/]+$/', '', $video) . '.nfo';
    }

    /** [DOMDocument|null, actors[]]: null when the file is there but is not XML */
    private static function nfoRead(string $nfo): array
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = true;
        if (! is_file($nfo)) { $doc->appendChild($doc->createElement('movie')); return [$doc, []]; }
        $raw = (string) file_get_contents($nfo);
        if (trim($raw) === '' || ! @$doc->loadXML($raw) || ! $doc->documentElement) return [null, []];
        $actors = [];
        foreach ($doc->documentElement->childNodes as $n) {
            if ($n->nodeName !== 'actor') continue;
            $a = ['name' => '', 'thumb' => ''];
            foreach ($n->childNodes as $c) if (isset($a[$c->nodeName])) $a[$c->nodeName] = trim($c->textContent);
            $actors[] = $a;
        }
        return [$doc, $actors];
    }

    /** what an NFO says besides its actors: [[element, text], ...] */
    private static function nfoInfo(string $nfo): array
    {
        [$doc, ] = self::nfoRead($nfo);
        $info = [];
        if ($doc && is_file($nfo)) foreach ($doc->documentElement->childNodes as $n) {
            if ($n->nodeType === XML_ELEMENT_NODE && $n->nodeName !== 'actor' && trim($n->textContent) !== '' && count($info) < 40) $info[] = [$n->nodeName, mb_substr(trim(preg_replace('/\s+/u', ' ', $n->textContent)), 0, 400)];
        }
        return $info;
    }

    private static function store(string $name, ?array $set = null): array
    {
        $f = WRITEPATH . 'avcode-' . $name . '.json';
        if ($set !== null) { file_put_contents($f, json_encode($set, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX); return $set; }
        $j = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return is_array($j) ? $j : [];
    }

    /** every video under the registered folders: ['built' => time, 'files' => [paths]] (kept in a file; 9p listing is slow) */
    private static function videoIndex(bool $fresh = false): array
    {
        $ix = self::store('index');
        if (! $fresh && isset($ix['built']) && time() - $ix['built'] < self::INDEX_AGE) return $ix;
        $files = [];
        foreach (self::store('folders') as $dir) {
            if (! is_dir($dir)) continue;
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
            $it->setMaxDepth(6);
            foreach ($it as $f) {
                if ($f->isFile() && in_array(strtolower($f->getExtension()), self::VIDEO, true)) $files[] = $f->getPathname();
                if (count($files) >= 100000) break 2;
            }
        }
        return self::store('index', ['built' => time(), 'files' => $files]);
    }

    private function foldersOut(array $ix): array
    {
        return ['folders' => array_map(static fn ($d) => ['path' => $d, 'show' => self::win($d), 'ok' => is_dir($d)], self::store('folders')),
                'videos' => count($ix['files'] ?? []), 'built' => isset($ix['built']) ? date('m-d H:i', $ix['built']) : ''];
    }

    /** GET /avcode/folders -> the registered folders. POST JSON {add: path} | {remove: path} | {reindex: true} */
    public function folders()
    {
        session_write_close();
        if ($this->request->getMethod() !== 'POST') return $this->response->setJSON($this->foldersOut(self::store('index')));
        $in = $this->request->getJSON(true) ?: [];
        $list = self::store('folders');
        if (isset($in['add'])) {
            $dir = self::drive((string) $in['add']);
            if ($dir === null || ! is_dir($dir)) return $this->response->setStatusCode(400)->setJSON(['error' => '폴더를 찾을 수 없습니다 (이 PC 드라이브의 경로만: 예 T:\\영상)']);
            if (! in_array($dir, $list, true)) $list[] = $dir;
        }
        if (isset($in['remove'])) $list = array_values(array_filter($list, static fn ($d) => $d !== (string) $in['remove']));
        self::store('folders', $list);
        set_time_limit(300);
        return $this->response->setJSON($this->foldersOut(self::videoIndex(true)));
    }

    /** GET /avcode/files?q=ABW-296 -> the videos whose name has the code ("abw296", "ABW-296", "abw_296"), with what their .nfo says */
    public function files()
    {
        $code = self::code((string) $this->request->getGet('q'));
        if (strlen($code) < 3) return $this->response->setStatusCode(400)->setJSON(['error' => '품번 없음']);
        session_write_close();
        set_time_limit(300);
        [$head, $num] = array_pad(explode('-', $code, 2), 2, '');
        $re = '/(?<![A-Za-z])' . preg_quote($head, '/') . '[-_ ]?0*' . preg_quote(ltrim($num, '0'), '/') . '(?!\d)/i';
        $ix = self::videoIndex((bool) $this->request->getGet('fresh'));   // fresh=1: "파일 다시 검색", the folders are read again
        // nothing found in a kept list: the video may be newer than the list, so read the folders again once
        if (time() - $ix['built'] > 60 && ! preg_grep($re, array_map('basename', $ix['files']))) $ix = self::videoIndex(true);
        $out = [];
        foreach ($ix['files'] as $path) {
            if (! preg_match($re, basename($path))) continue;
            $t = self::target($path);
            $nfo = $t['nfo'];
            [$doc, $actors] = self::nfoRead($nfo);
            $info = self::nfoInfo($nfo);
            $out[] = ['file' => $path, 'show' => self::win($path), 'nfo' => is_file($nfo), 'nfo_show' => self::win($nfo), 'bad' => $doc === null, 'gone' => ! is_file($path), 'actors' => $actors, 'info' => $info, 'tags' => self::tagsOf($path), 'tagrun' => is_file($path . '.notag.part'),
                      'split' => $t['split'], 'part' => $t['part'], 'want' => $t['want'] !== '' && pathinfo($path, PATHINFO_FILENAME) !== $t['want'] ? $t['want'] : '', 'why' => $t['why'], 'poster_show' => self::win($t['poster'])];
            if (count($out) >= 30) break;
        }
        usort($out, static fn ($a, $b) => strcmp(dirname($a['file']), dirname($b['file'])) ?: strnatcasecmp(basename($a['file']), basename($b['file'])));   // a folder's files together, by name
        return $this->response->setJSON(['code' => $code, 'files' => $out, 'videos' => count($ix['files']), 'built' => date('m-d H:i', $ix['built']), 'folders' => count(self::store('folders'))]);
    }

    private const SRC = ['manual', 'avdbs', 'dmm'];   // the order the photo is taken in when the user picked none

    /** the source of the photo shown for an actor: the one picked, else the first there is; '' = no photo */
    private static function photoSrc(array $a): string
    {
        if ($a['img_pick'] !== '' && ($a['img_' . $a['img_pick']] ?? '') !== '') return $a['img_pick'];
        foreach (self::SRC as $s) if ($a['img_' . $s] !== '') return $s;
        return '';
    }

    private static function photoFile(array $a, string $src): string
    {
        return WRITEPATH . 'actors/' . $a['id'] . '-' . $src . '.' . $a['img_' . $src];
    }

    private static function actorOut(array $a): array
    {
        $v = strtotime((string) $a['updated_at']) ?: 0;
        $imgs = [];
        foreach (self::SRC as $s) if ($a['img_' . $s] !== '') $imgs[$s] = site_url('avcode/actors/img/' . $a['id'] . '/' . $s) . '?v=' . $v;
        $src = self::photoSrc($a);
        return ['id' => (int) $a['id'], 'name' => $a['name'], 'name_ja' => $a['name_ja'], 'name_kana' => $a['name_kana'], 'name_romaji' => $a['name_romaji'],
                'thumb' => $src !== '' ? site_url('actorimg/' . $a['id'] . '.jpg') : '', 'v' => $v,
                'src' => $src, 'imgs' => $imgs, 'pick' => $a['img_pick'], 'gone' => array_values(array_filter(explode(',', $a['img_gone'])))];
    }

    /** a photo into the actor's file for that source; the extension by what the bytes are. false when they are no picture */
    private static function photoPut(array &$a, string $src, string $bytes): bool
    {
        $ext = self::IMG_EXT[(string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)] ?? '';
        if ($ext === '' || strlen($bytes) > 12 * 1024 * 1024) return false;
        if (! is_dir(WRITEPATH . 'actors')) mkdir(WRITEPATH . 'actors', 0775, true);
        foreach (glob(WRITEPATH . 'actors/' . $a['id'] . '-' . $src . '.*') ?: [] as $old) @unlink($old);
        if (file_put_contents(WRITEPATH . 'actors/' . $a['id'] . '-' . $src . '.' . $ext, $bytes) === false) return false;
        $a['img_' . $src] = $ext;
        return true;
    }

    /** DMM's photo of an actress: the bytes, '' when it cannot be had */
    private static function dmmPhoto(string $image): string
    {
        if ($image === '') return '';
        $url = str_starts_with($image, 'http') ? $image : self::ACTOR_IMG . $image;
        if (! preg_match('#^https://pics\.dmm\.co\.jp/[\w./-]+\.jpe?g$#i', $url)) return '';
        [$st, $body] = self::get($url);
        return $st === 200 ? $body : '';
    }

    /** a Japanese name written in Hangul ("사츠키 나오") -> rough romaji ("satsuki nao") */
    private static function hangulRomaji(string $s): string
    {
        static $I = ['k', 'k', 'n', 't', 't', 'r', 'm', 'p', 'p', 's', 's', '', 'j', 'ts', 'ch', 'k', 't', 'p', 'h'];
        static $V = ['a', 'e', 'ya', 'ye', 'o', 'e', 'yo', 'ye', 'o', 'wa', 'we', 'we', 'yo', 'u', 'wo', 'we', 'wi', 'yu', 'u', 'i', 'i'];
        $out = '';
        foreach (mb_str_split($s) as $ch) {
            $c = mb_ord($ch) - 0xAC00;
            if ($c < 0 || $c > 11171) { $out .= $ch; continue; }
            $f = $c % 28;
            $out .= $I[intdiv($c, 588)] . $V[intdiv($c % 588, 28)] . ($f === 4 || $f === 21 ? 'n' : '');   // ㄴ, ㅇ = ん; other finals (っ) dropped
        }
        return $out;
    }

    /** romaji -> the sounds only, words in a fixed order: "Nao Satsuki" and "satsuki nao" (from Hangul) come out the same */
    private static function sound(string $s): string
    {
        $w = preg_split('/[^a-z]+/', strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($w as &$x) {
            $x = str_replace(['sh', 'ch', 'ts', 'j', 'z', 'g', 'd', 'b', 'f', 'l'], ['s', 't', 't', 's', 's', 'k', 't', 'p', 'h', 'r'], $x);
            $x = preg_replace('/(.)\1+/', '$1', str_replace(['ou', 'oh'], 'o', $x));   // long vowels and doubled letters
        }
        sort($w);
        return implode(' ', $w);
    }

    /**
     * POST /avcode/actors/match JSON {cast: [names from avdbs], people: [{name, ja, en, img?}] from avdbs' actor pages,
     * jp: [{kanji, kana, romaji, image}] from r18.dev} -> one actor of av_actors for each name: the one already there (by
     * its name, or by its Japanese name), or a new one. Empty name fields are filled, avdbs' forms first.
     * Photos, each kept as this site's own copy: avdbs' when the page had one (people[].img, a data: address); DMM's only
     * when avdbs has none. "img" present but empty means the extension looked and found none: a copy kept from before
     * is then marked as all there is (img_gone), and the same for DMM. Without "img" (a search shown from its record)
     * nothing about the photos changes. Without cast (no extension) the Japanese names are the names.
     * jp may come from missav instead ({kanji, alias: [other names]}). drop: an actor this search has just made under the
     * Japanese name, taken out when avdbs' name turns out to be another row's.
     */
    public function actorMatch()
    {
        $in = $this->request->getJSON(true) ?: [];
        $cast = array_values(array_filter(array_map(static fn ($n) => mb_substr(trim((string) $n), 0, 100), (array) ($in['cast'] ?? []))));
        $jp = array_values(array_filter((array) ($in['jp'] ?? []), 'is_array'));
        $people = [];
        foreach ((array) ($in['people'] ?? []) as $p) if (is_array($p) && isset($p['name'])) $people[trim((string) $p['name'])] = $p;
        session_write_close();
        $db = db_connect();
        $pairs = [];
        if ($cast) {
            // whose Japanese entry is whose: by the sound of the name (avdbs also lists the men, r18.dev only the actresses,
            // so the two lists often differ in length); the same position only when the lists are equally long
            $left = $jp;
            foreach ($cast as $i => $n) {
                $hit = null;
                foreach ($left as $k => $j) {
                    $d = levenshtein(self::sound(self::hangulRomaji($n)), self::sound((string) ($j['romaji'] ?? '')));
                    if (trim((string) ($j['romaji'] ?? '')) !== '' && $d <= 2 && ($hit === null || $d < $hit[1])) $hit = [$k, $d];
                }
                if ($hit === null && count($jp) === count($cast) && isset($left[$i])) $hit = [$i, 9];
                $pairs[] = [$n, $hit !== null ? $left[$hit[0]] : []];
                if ($hit !== null) unset($left[$hit[0]]);
            }
        }
        else foreach ($jp as $j) if (trim((string) ($j['kanji'] ?? '')) !== '') $pairs[] = [trim((string) $j['kanji']), $j];
        $cut = static fn ($v) => mb_substr(trim((string) $v), 0, 100);
        $out = [];
        foreach ($pairs as [$name, $j]) {
            $p = $people[$name] ?? [];
            $names = ['name_ja' => $cut($p['ja'] ?? '') ?: $cut($j['kanji'] ?? ''), 'name_kana' => $cut($j['kana'] ?? ''), 'name_romaji' => $cut($p['en'] ?? '') ?: $cut($j['romaji'] ?? '')];
            $row = $db->table('av_actors')->where('name', $name)->get()->getRowArray();
            if (! $row && $names['name_ja'] !== '') $row = $db->table('av_actors')->where('name_ja', $names['name_ja'])->orWhere('name', $names['name_ja'])->get()->getRowArray();
            $alias = array_values(array_filter(array_map($cut, (array) ($j['alias'] ?? []))));
            if (! $row && $alias) $row = $db->table('av_actors')->groupStart()->whereIn('name_ja', $alias)->orWhereIn('name', $alias)->groupEnd()->get()->getRowArray();
            // rows that have the Korean name alone: the one that sounds the same, when there is exactly one
            if (! $row && ($snd = self::sound($names['name_romaji'])) !== '') {
                $noJa ??= $db->table('av_actors')->where('name_ja', '')->get()->getResultArray();
                $same = array_values(array_filter($noJa, static fn ($r) => preg_match('/\p{Hangul}/u', $r['name']) && self::sound(self::hangulRomaji($r['name'])) === $snd));
                if (count($same) === 1) $row = $db->table('av_actors')->where('id', $same[0]['id'])->get()->getRowArray();
            }
            // the other way round: a Korean name alone, and one row under a Japanese name that sounds the same (it gets the Korean name below)
            if (! $row && $names['name_ja'] === '' && ($snd = self::hangulSound($name)) !== '') {
                $jaOnly ??= array_filter($db->table('av_actors')->where('name_romaji !=', '')->get()->getResultArray(), static fn ($r) => ! preg_match('/\p{Hangul}/u', $r['name']));
                $same = array_values(array_filter($jaOnly, static fn ($r) => self::sound($r['name_romaji']) === $snd));
                if (count($same) === 1) $row = $db->table('av_actors')->where('id', $same[0]['id'])->get()->getRowArray();
            }
            $made = false;
            $now = gmdate('Y-m-d H:i:s');
            if (! $row) {
                $db->table('av_actors')->insert(['name' => $name, 'created_at' => $now, 'updated_at' => $now] + $names);
                $row = $db->table('av_actors')->where('id', $db->insertID())->get()->getRowArray();
                $made = true;
            }
            $was = $row;
            foreach ($names as $col => $v) if ($row[$col] === '' && $v !== '') $row[$col] = $v;
            // made earlier from r18.dev alone (its name is the Japanese one): avdbs' Korean name takes its place
            if (preg_match('/\p{Hangul}/u', $name) && ! preg_match('/\p{Hangul}/u', $row['name']) && preg_match('/[\x{3040}-\x{30ff}\x{4e00}-\x{9fff}]/u', $row['name'])) $row['name'] = $name;
            $gone = array_values(array_filter(explode(',', $row['img_gone'])));
            $looked = array_key_exists('img', $p);   // the extension read the actor's page just now
            $fresh = false;
            if ($looked) {
                $bytes = preg_match('#^data:image/[a-z]+;base64,(.+)$#s', (string) $p['img'], $m) ? (string) base64_decode($m[1], true) : '';
                $fresh = $bytes !== '' && self::photoPut($row, 'avdbs', $bytes);
                $gone = $fresh ? array_diff($gone, ['avdbs']) : ($row['img_avdbs'] !== '' ? array_merge($gone, ['avdbs']) : $gone);
            }
            // DMM's: only when avdbs has none now; fetched when there is no copy yet, or again at a fresh look
            $image = trim((string) ($j['image'] ?? ''));
            if (! $fresh && ($row['img_avdbs'] === '' || in_array('avdbs', $gone, true)) && $image !== '' && ($row['img_dmm'] === '' || $looked)) {
                $bytes = self::dmmPhoto($image);
                $ok = $bytes !== '' && self::photoPut($row, 'dmm', $bytes);
                $gone = $ok ? array_diff($gone, ['dmm']) : ($row['img_dmm'] !== '' ? array_merge($gone, ['dmm']) : $gone);
            }
            $row['img_gone'] = implode(',', array_unique($gone));
            $set = array_diff_assoc(array_intersect_key($row, array_flip(['name', 'name_ja', 'name_kana', 'name_romaji', 'img_avdbs', 'img_dmm', 'img_gone'])), $was);
            if ($set) { $row['updated_at'] = $now; $db->table('av_actors')->where('id', $row['id'])->update($set + ['updated_at' => $now]); }
            elseif ($fresh) { $row['updated_at'] = $now; $db->table('av_actors')->where('id', $row['id'])->update(['updated_at' => $now]); }   // same type, new bytes
            $out[] = self::actorOut($row) + ['made' => $made];
        }
        $drop = (int) ($in['drop'] ?? 0);
        if ($drop && count($out) === 1 && $out[0]['id'] !== $drop && ($old = $db->table('av_actors')->where('id', $drop)->get()->getRowArray())
            && $old['img_manual'] === '' && ! preg_match('/\p{Hangul}/u', $old['name']) && strtotime($old['created_at'] . ' UTC') > time() - 3600) {
            $db->table('av_actors')->where('id', $drop)->delete();
            foreach (glob(WRITEPATH . 'actors/' . $drop . '-*') ?: [] as $f) @unlink($f);
        }
        return $this->response->setJSON(['actors' => $out]);
    }

    /** GET /avcode/actors?q= -> the actors (newest change first, 80) */
    public function actors()
    {
        $q = trim((string) $this->request->getGet('q'));
        $t = db_connect()->table('av_actors');
        if ($q !== '') $t->groupStart()->like('name', $q)->orLike('name_ja', $q)->orLike('name_kana', $q)->orLike('name_romaji', $q)->groupEnd();
        $rows = $t->orderBy('updated_at', 'DESC')->limit(80)->get()->getResultArray();
        return $this->response->setJSON(['actors' => array_map([self::class, 'actorOut'], $rows), 'total' => db_connect()->table('av_actors')->countAll()]);
    }

    /** POST /avcode/actors/save JSON {id (0 = new), name, name_ja, name_kana, name_romaji} */
    public function actorSave()
    {
        $in = $this->request->getJSON(true) ?: [];
        $row = [];
        foreach (['name', 'name_ja', 'name_kana', 'name_romaji'] as $k) $row[$k] = mb_substr(trim((string) ($in[$k] ?? '')), 0, 100);
        if ($row['name'] === '') return $this->response->setStatusCode(400)->setJSON(['error' => '이름을 입력하세요.']);
        $db = db_connect();
        $row['updated_at'] = gmdate('Y-m-d H:i:s');
        $id = (int) ($in['id'] ?? 0);
        if (! $id) {
            $t = $db->table('av_actors')->where('name', $row['name']);
            if ($row['name_ja'] !== '') $t->orWhere('name_ja', $row['name_ja']);
            if ($was = $t->get()->getRowArray()) return $this->response->setStatusCode(409)->setJSON(['error' => '이미 있는 배우: ' . $was['name'] . ($was['name_ja'] !== '' ? ' (' . $was['name_ja'] . ')' : '')]);
        }
        if ($id) $db->table('av_actors')->where('id', $id)->update($row);
        else { $db->table('av_actors')->insert($row + ['created_at' => $row['updated_at']]); $id = (int) $db->insertID(); }
        $a = $db->table('av_actors')->where('id', $id)->get()->getRowArray();
        return $a ? $this->response->setJSON(['actor' => self::actorOut($a)]) : $this->response->setStatusCode(404)->setJSON(['error' => '없는 배우']);
    }

    /** a Korean name's sounds, '' when it is not in Hangul */
    private static function hangulSound(string $name): string
    {
        return preg_match('/\p{Hangul}/u', $name) ? self::sound(self::hangulRomaji(preg_replace('/\s*[(（].*$/u', '', $name))) : '';
    }

    /** rows of one actor, the one to keep first: a Korean name, then the more photos, then the older row */
    private static function keepOrder(array $rows): array
    {
        $rank = static fn (array $a) => [preg_match('/\p{Hangul}/u', $a['name']) ? 0 : 1, -count(array_filter([$a['img_manual'], $a['img_avdbs'], $a['img_dmm']])), (int) $a['id']];
        usort($rows, static fn ($a, $b) => $rank($a) <=> $rank($b));
        return $rows;
    }

    /**
     * GET /avcode/actors/dups -> {groups: [[actor, ...], ...]}, each group rows that look like one actor, the one to keep
     * first: the same Japanese name, the same name, or a Korean name without a Japanese one that sounds like a row's romaji.
     */
    public function actorDups()
    {
        $rows = array_column(db_connect()->table('av_actors')->where('name !=', 'LTX')->get()->getResultArray(), null, 'id');
        $plain = static fn (string $s) => preg_replace('/\s+|\s*[(（].*$/u', '', $s);
        $keys = $up = [];
        foreach ($rows as $id => $a) {
            $up[$id] = $id;
            $ko = (bool) preg_match('/\p{Hangul}/u', $a['name']);
            $keys['n' . $plain($a['name'])][] = $id;
            if ($a['name_ja'] !== '') $keys['n' . $plain($a['name_ja'])][] = $id;
            if ($ko && $a['name_ja'] === '') $keys['s' . self::hangulSound($a['name'])][] = $id;
            elseif (! $ko && $a['name_romaji'] !== '') $keys['s' . self::sound($a['name_romaji'])][] = $id;
        }
        $top = static function ($i) use (&$up) { while ($up[$i] !== $i) $i = $up[$i]; return $i; };
        foreach ($keys as $k => $ids) if (strlen((string) $k) > 1) foreach ($ids as $i) $up[$top($i)] = $top($ids[0]);
        $g = [];
        foreach ($rows as $id => $a) $g[$top($id)][] = $a;
        $g = array_values(array_filter($g, static fn ($x) => count($x) > 1));
        return $this->response->setJSON(['groups' => array_map(static fn ($x) => array_map([self::class, 'actorOut'], self::keepOrder($x)), $g)]);
    }

    /**
     * POST /avcode/actors/merge JSON {ids: [...], keep: id | 0} - several rows of one actor become one. The one kept (keep, else by
     * keepOrder) takes the names and photos it lacks from the others. An NFO names a photo by the row's number, so the numbers
     * that go keep answering with the kept actor's photo (writable/avcode-actormerged.json).
     */
    public function actorMerge()
    {
        $in = $this->request->getJSON(true) ?: [];
        $db = db_connect();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($in['ids'] ?? [])))));
        $rows = $ids ? self::keepOrder($db->table('av_actors')->whereIn('id', $ids)->get()->getResultArray()) : [];
        if (count($rows) < 2) return $this->response->setStatusCode(400)->setJSON(['error' => '합칠 배우를 2명 이상 고르세요.']);
        $k = array_search((int) ($in['keep'] ?? 0), array_map('intval', array_column($rows, 'id')), true);
        $keep = array_splice($rows, $k === false ? 0 : $k, 1)[0];
        $moved = self::store('actormerged');
        foreach ($rows as $o) {
            foreach (['name_ja', 'name_kana', 'name_romaji'] as $c) if ($keep[$c] === '') $keep[$c] = $o[$c];
            foreach (self::SRC as $s) {
                if ($keep['img_' . $s] !== '' || $o['img_' . $s] === '') continue;
                if (! @rename(self::photoFile($o, $s), WRITEPATH . 'actors/' . $keep['id'] . '-' . $s . '.' . $o['img_' . $s])) continue;
                $keep['img_' . $s] = $o['img_' . $s];
                if (in_array($s, explode(',', $o['img_gone']), true)) $keep['img_gone'] = trim($keep['img_gone'] . ',' . $s, ',');
            }
            foreach ($moved as $from => $to) if ((int) $to === (int) $o['id']) $moved[$from] = (int) $keep['id'];
            $moved[$o['id']] = (int) $keep['id'];
        }
        $keep['updated_at'] = gmdate('Y-m-d H:i:s');
        self::store('actormerged', $moved);
        $db->transStart();
        $db->table('av_actors')->where('id', $keep['id'])->update(array_intersect_key($keep, array_flip(['name_ja', 'name_kana', 'name_romaji', 'img_manual', 'img_avdbs', 'img_dmm', 'img_gone', 'updated_at'])));
        self::actorsDrop(array_column($rows, 'id'));
        $db->transComplete();
        return $this->response->setJSON(['actor' => self::actorOut($db->table('av_actors')->where('id', $keep['id'])->get()->getRowArray()), 'gone' => array_map('intval', array_column($rows, 'id'))]);
    }

    /** POST /avcode/actors/delete JSON {ids: [...]} - the rows and their photos; an NFO that names such a photo shows none */
    public function actorDelete()
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) (($this->request->getJSON(true) ?: [])['ids'] ?? [])))));
        if (! $ids) return $this->response->setStatusCode(400)->setJSON(['error' => '지울 배우가 없습니다.']);
        self::actorsDrop($ids);
        return $this->response->setJSON(['gone' => $ids]);
    }

    private static function actorsDrop(array $ids): void
    {
        db_connect()->table('av_actors')->whereIn('id', $ids)->delete();
        foreach ($ids as $id) foreach (glob(WRITEPATH . 'actors/' . (int) $id . '-*') ?: [] as $f) @unlink($f);
    }

    /** POST /avcode/actors/pick JSON {id, src: manual | avdbs | dmm | ''} - which kept photo is the actor's ('' = manual, avdbs, dmm in that order) */
    public function actorPick()
    {
        $in = $this->request->getJSON(true) ?: [];
        $db = db_connect();
        $a = $db->table('av_actors')->where('id', (int) ($in['id'] ?? 0))->get()->getRowArray();
        $src = (string) ($in['src'] ?? '');
        if (! $a || ($src !== '' && (! in_array($src, self::SRC, true) || $a['img_' . $src] === ''))) return $this->response->setStatusCode(400)->setJSON(['error' => '그 사진이 없습니다.']);
        $db->table('av_actors')->where('id', $a['id'])->update(['img_pick' => $src, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        return $this->response->setJSON(['actor' => self::actorOut($db->table('av_actors')->where('id', $a['id'])->get()->getRowArray())]);
    }

    /**
     * POST /avcode/actors/dmm JSON {id} - DMM's photo for one actor, asked for by hand. Its file name is not in the actor's
     * record, so: the name r18.dev gave in a search kept in av_codes (found by the Japanese name), else guesses from the
     * English name ("Nao Satsuki" -> satsuki_nao, satuki_nao, ...; DMM answers a missing one with a redirect).
     */
    public function actorDmm()
    {
        $in = $this->request->getJSON(true) ?: [];
        $db = db_connect();
        $a = $db->table('av_actors')->where('id', (int) ($in['id'] ?? 0))->get()->getRowArray();
        if (! $a) return $this->response->setStatusCode(404)->setJSON(['error' => '없는 배우']);
        session_write_close();
        $names = [];
        if ($a['name_ja'] !== '') {
            foreach ($db->table('av_codes')->like('data', $a['name_ja'])->limit(5)->get()->getResultArray() as $r) {
                foreach ((array) ((json_decode((string) $r['data'], true) ?: [])['r18']['actresses'] ?? []) as $x) {
                    if (($x['kanji'] ?? '') === $a['name_ja'] && trim((string) ($x['image'] ?? '')) !== '') $names[] = basename(trim((string) $x['image']));
                }
            }
        }
        $w = preg_split('/[^a-z]+/', strtolower($a['name_romaji']), -1, PREG_SPLIT_NO_EMPTY);
        if (count($w) === 2) {
            // the other way of writing the same sounds (shi/si, tsu/tu, chi/ti, fu/hu, ji/zi), family name first, then given name first
            $kun = static fn (string $x) => str_replace(['sha', 'shu', 'sho', 'cha', 'chu', 'cho', 'ja', 'ju', 'jo', 'shi', 'chi', 'tsu', 'fu', 'ji'],
                                                        ['sya', 'syu', 'syo', 'tya', 'tyu', 'tyo', 'zya', 'zyu', 'zyo', 'si', 'ti', 'tu', 'hu', 'zi'], $x);
            foreach ([[$w[1], $w[0]], [$w[0], $w[1]]] as [$x, $y]) foreach ([[$x, $y], [$kun($x), $kun($y)], [$kun($x), $y], [$x, $kun($y)]] as [$p, $q]) $names[] = $p . '_' . $q . '.jpg';
        }
        $names = array_values(array_unique($names));
        $gone = array_values(array_filter(explode(',', $a['img_gone'])));
        foreach ($names as $n) {
            if (! preg_match('/^[a-z0-9_-]+\.jpe?g$/i', $n)) continue;
            $ch = curl_init(self::ACTOR_IMG . $n);   // no redirects: a missing photo answers 302
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => self::UA]);
            $body = curl_exec($ch);
            $st = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($st === 200 && is_string($body) && self::photoPut($a, 'dmm', $body)) {
                $db->table('av_actors')->where('id', $a['id'])->update(['img_dmm' => $a['img_dmm'], 'img_gone' => implode(',', array_diff($gone, ['dmm'])), 'updated_at' => gmdate('Y-m-d H:i:s')]);
                return $this->response->setJSON(['actor' => self::actorOut($db->table('av_actors')->where('id', $a['id'])->get()->getRowArray()), 'found' => $n]);
            }
        }
        if ($a['img_dmm'] !== '' && $names) {   // looked and not there any more: the kept copy is all there is
            $db->table('av_actors')->where('id', $a['id'])->update(['img_gone' => implode(',', array_unique(array_merge($gone, ['dmm']))), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        }
        return $this->response->setJSON(['actor' => self::actorOut($db->table('av_actors')->where('id', $a['id'])->get()->getRowArray()), 'found' => '', 'tried' => $names]);
    }

    /** POST /avcode/actors/unimage JSON {id} - the photo put in by hand is removed; the actor's photo is avdbs' or DMM's again */
    public function actorUnimage()
    {
        $in = $this->request->getJSON(true) ?: [];
        $db = db_connect();
        $a = $db->table('av_actors')->where('id', (int) ($in['id'] ?? 0))->get()->getRowArray();
        if (! $a || $a['img_manual'] === '') return $this->response->setStatusCode(400)->setJSON(['error' => '수동 사진이 없습니다.']);
        foreach (glob(WRITEPATH . 'actors/' . $a['id'] . '-manual.*') ?: [] as $old) @unlink($old);
        $db->table('av_actors')->where('id', $a['id'])->update(['img_manual' => '', 'img_pick' => $a['img_pick'] === 'manual' ? '' : $a['img_pick'], 'updated_at' => gmdate('Y-m-d H:i:s')]);
        return $this->response->setJSON(['actor' => self::actorOut($db->table('av_actors')->where('id', $a['id'])->get()->getRowArray())]);
    }

    /** GET /avcode/actors/img/{id}/{src} - one of the actor's kept photos, to choose from */
    public function actorSrc(int $id, string $src)
    {
        $a = db_connect()->table('av_actors')->where('id', $id)->get()->getRowArray();
        if (! $a || ! in_array($src, self::SRC, true) || $a['img_' . $src] === '' || ! is_file(self::photoFile($a, $src))) return $this->response->setStatusCode(404)->setBody('not found');
        session_write_close();
        return $this->response->setContentType(array_search($a['img_' . $src], self::IMG_EXT, true) ?: 'image/jpeg')->setHeader('Cache-Control', 'private, max-age=86400')->setBody((string) file_get_contents(self::photoFile($a, $src)));
    }

    /** POST /avcode/actors/image/{id} multipart file -> the actor's own ("manual") photo (jpg, png, webp); the address in the NFO files stays the same */
    public function actorImage(int $id)
    {
        $db = db_connect();
        $a = $db->table('av_actors')->where('id', $id)->get()->getRowArray();
        $f = $this->request->getFile('file');
        if (! $a || ! $f || ! $f->isValid()) return $this->response->setStatusCode(400)->setJSON(['error' => '파일이 없습니다.']);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$f->getMimeType()] ?? '';
        if ($ext === '' || $f->getSize() > 10 * 1024 * 1024) return $this->response->setStatusCode(400)->setJSON(['error' => 'JPG, PNG, WEBP (10MB 이하)만 됩니다.']);
        foreach (glob(WRITEPATH . 'actors/' . $id . '-manual.*') ?: [] as $old) @unlink($old);
        $f->move(WRITEPATH . 'actors', $id . '-manual.' . $ext, true);
        // a photo put in by hand comes first again, whatever was picked before
        $db->table('av_actors')->where('id', $id)->update(['img_manual' => $ext, 'img_pick' => '', 'updated_at' => gmdate('Y-m-d H:i:s')]);
        return $this->response->setJSON(['actor' => self::actorOut($db->table('av_actors')->where('id', $id)->get()->getRowArray())]);
    }

    /**
     * POST /avcode/nfo JSON {file, actors: [{name, thumb}]} -> writes <video name>.nfo beside the video: the <actor> entries
     * are replaced, everything else in an existing file stays. Only a video in a registered folder.
     */
    public function nfo()
    {
        $in = $this->request->getJSON(true) ?: [];
        [$file, $why] = self::videoIn((string) ($in['file'] ?? ''));
        if ($file === null) return $this->response->setStatusCode(400)->setJSON(['error' => $why]);
        session_write_close();
        $t = self::target($file);
        if ($t['why'] !== '') return $this->response->setStatusCode(400)->setJSON(['error' => $t['why']]);
        $nfo = $t['nfo'];
        [$doc, ] = self::nfoRead($nfo);
        if ($doc === null) return $this->response->setStatusCode(409)->setJSON(['error' => '기존 NFO를 읽을 수 없어(XML 아님) 그대로 두었습니다.']);
        $withActors = is_array($in['actors'] ?? null);   // absent: the actors in the file stay
        $actors = [];
        foreach ((array) ($in['actors'] ?? []) as $a) {
            $name = mb_substr(trim((string) ($a['name'] ?? '')), 0, 100);
            $thumb = trim((string) ($a['thumb'] ?? ''));
            if ($name === '') continue;
            $actors[] = ['name' => $name, 'thumb' => preg_match('#^https?://[^\s<>"]{4,400}$#', $thumb) ? $thumb : ''];
        }
        $root = $doc->documentElement;
        // the fields ticked on the page: each replaces the element of that name (Plex's NFO page lists title, originaltitle,
        // premiered, plot, director; sorttitle is Kodi's name, whether Plex reads it is not known)
        // <edition>: written here for a day (the code), Plex does not read it from an NFO and the user wants it out again
        foreach (iterator_to_array($root->childNodes) as $n) if ($n->nodeName === 'edition') $root->removeChild($n);
        // the rows not ticked on the page: their elements go out of the file (the title then falls back to the code, below)
        $drop = array_intersect(self::NFO_FIELDS, array_map('strval', (array) ($in['drop'] ?? [])));
        foreach (iterator_to_array($root->childNodes) as $n) if (in_array($n->nodeName, $drop, true)) $root->removeChild($n);
        foreach (self::NFO_FIELDS as $k) {
            $v = trim((string) (($in['fields'] ?? [])[$k] ?? ''));
            if ($v === '') continue;
            foreach (iterator_to_array($root->childNodes) as $n) if ($n->nodeName === $k) $root->removeChild($n);
            $el = $doc->createElement($k);
            $el->appendChild($doc->createTextNode(mb_substr($v, 0, 5000)));
            $root->insertBefore($el, $root->getElementsByTagName('actor')->item(0));
        }
        // Plex showed the actors of an NFO that had a <title> and ignored one that had only <actor> (2026-12-16, MIDA-895 against
        // NSODN-025): a file without a title gets the product code (the video's name when it has none) as its title. A title
        // typed in Plex itself stays as it is there.
        if ($root->getElementsByTagName('title')->length === 0) {
            $base = pathinfo($file, PATHINFO_FILENAME);
            $code = preg_match('/(?<![A-Za-z])([A-Za-z]{2,6})[-_ ]?(\d{2,5})(?!\d)/', $base, $m) ? strtoupper($m[1]) . '-' . $m[2] : $base;
            $t = $doc->createElement('title');
            $t->appendChild($doc->createTextNode($code));
            $root->insertBefore($t, $root->firstChild);
        }
        $doc->xmlStandalone = true;
        if ($withActors) foreach (iterator_to_array($root->childNodes) as $n) if ($n->nodeName === 'actor') $root->removeChild($n);
        foreach ($actors as $i => $a) {
            $el = $root->appendChild($doc->createElement('actor'));
            $el->appendChild($doc->createElement('name'))->appendChild($doc->createTextNode($a['name']));
            if ($a['thumb'] !== '') $el->appendChild($doc->createElement('thumb'))->appendChild($doc->createTextNode($a['thumb']));
            $el->appendChild($doc->createElement('order'))->appendChild($doc->createTextNode((string) $i));
        }
        $doc->encoding = 'UTF-8';
        if (@file_put_contents($nfo, $doc->saveXML()) === false) return $this->response->setStatusCode(500)->setJSON(['error' => 'NFO를 쓸 수 없습니다: ' . self::win($nfo)]);
        return $this->response->setJSON(['ok' => true, 'nfo' => self::win($nfo), 'actors' => self::nfoRead($nfo)[1], 'info' => self::nfoInfo($nfo),
            // tags: every part of a split work; tagrun: the files whose copy without tags was started
            'tags' => self::tagsOf($file), 'tagrun' => empty($in['tags']) ? [] : array_values(array_filter(array_keys(self::parts($file)[1] ?? [$file => '']), [self::class, 'tagsStrip']))]);
    }

    /** containers whose tags are taken out, with ffmpeg's name for each */
    private const TAG_FMT = ['mp4' => 'mp4', 'm4v' => 'mp4', 'mov' => 'mov', 'mkv' => 'matroska'];

    /**
     * Plex showed the title tag inside the video ("maxJAV.com") in place of the NFO's title (2026-12-26). A video that
     * carries a title, comment or artist tag is copied without its global tags (streams as they are, no re-encoding)
     * to "<name>.notag.part" beside it and put in its place, in the background (the file's time becomes now).
     * The page follows it with GET avcode/tags. The outcome also goes to writable/logs/avcode-tags.log.
     */
    /** the title, comment and artist tags inside a video: [[name, value], ...] */
    private static function tagsOf(string $video): array
    {
        $tags = (string) shell_exec('ffprobe -v error -show_entries format_tags=title,comment,artist -of default=nw=1 ' . escapeshellarg($video) . ' 2>/dev/null');
        preg_match_all('/^TAG:(\w+)=(.+)$/m', $tags, $m, PREG_SET_ORDER);
        return array_map(static fn ($x) => [strtolower($x[1]), mb_substr(trim($x[2]), 0, 80)], $m);
    }

    /** true when the copy was started (or is running already) */
    private static function tagsStrip(string $video): bool
    {
        $fmt = self::TAG_FMT[strtolower(pathinfo($video, PATHINFO_EXTENSION))] ?? '';
        if ($fmt === '' || ! self::tagsOf($video)) return false;
        $part = $video . '.notag.part';
        if (is_file($part)) return true;
        if (@disk_free_space(dirname($video)) < filesize($video) * 1.05) return false;
        $log = escapeshellarg(WRITEPATH . 'logs/avcode-tags.log');
        $v = escapeshellarg($video); $q = escapeshellarg($part);
        $sh = 'ffmpeg -nostdin -y -v error -i ' . $v . ' -map 0:v -map 0:a? -map 0:s? -c copy -map_metadata -1 -f ' . $fmt . ' ' . $q . ' 2>> ' . $log
            . ' && mv -f ' . $q . ' ' . $v . ' 2>> ' . $log
            . '; rc=$?; [ $rc -eq 0 ] || rm -f ' . $q . '; echo "$(date "+%F %T") rc=$rc ' . str_replace(['"', '$', '`', '\\'], '', $video) . '" >> ' . $log;
        shell_exec('setsid nohup sh -c ' . escapeshellarg($sh) . ' > /dev/null 2>&1 &');
        self::store('tagjobs', array_values(array_unique(array_merge(self::tagJobPaths(), [$video]))));
        return true;
    }

    /** the videos whose copy without tags is running (the ones started here whose ".notag.part" is still there) */
    private static function tagJobPaths(): array
    {
        return array_values(array_filter(self::store('tagjobs'), static fn ($v) => is_string($v) && is_file($v . '.notag.part')));
    }

    /** for the bar at the bottom of every page (Ops::status): [['name' => file name, 'pct' => 0-99], ...] */
    public static function tagJobs(): array
    {
        clearstatcache();
        return array_map(static fn ($v) => ['name' => basename($v), 'pct' => min(99, (int) floor(100 * @filesize($v . '.notag.part') / max(1, (int) @filesize($v))))], self::tagJobPaths());
    }

    /** GET /avcode/tags?file= -> the tags inside the video now, and how far the copy without them is (percent of the size) */
    public function tags()
    {
        [$file, $why] = self::videoIn((string) $this->request->getGet('file'));
        if ($file === null) return $this->response->setStatusCode(400)->setJSON(['error' => $why]);
        session_write_close();
        clearstatcache();
        $part = $file . '.notag.part';
        $run = is_file($part);
        return $this->response->setJSON(['run' => $run, 'pct' => $run ? min(99, (int) floor(100 * filesize($part) / max(1, filesize($file)))) : 0,
            'tags' => $run ? [] : self::tagsOf($file), 'can' => isset(self::TAG_FMT[strtolower(pathinfo($file, PATHINFO_EXTENSION))])]);
    }

    /**
     * 중복 검색 tab. GET /avcode/dups -> the folders asked the last time (the registered ones the first time).
     * POST JSON {folders: [paths]} -> every video under them (6 levels) read for its product code - letters, hyphen or
     * underscore or blank or nothing, number: "ABW-296", "abw296", "abw_296 2", "ABW-0296" are one code - and the codes
     * that more than one file has, each file with its size.
     */
    public function dups()
    {
        return $this->dupsRun();
    }

    /**
     * A video's name (no extension) -> [code, part] or null. "site.com@" in front is the uploader's address, not a code.
     * "FC2-PPV-2903593" is the FC2 form. What follows the code as a 1-2 digit number or one letter A-H is the part of
     * a split file ("savr00839_1_8k" -> SAVR-839 part 1, "ABC-123-B" -> part B).
     */
    public static function nameCode(string $name): ?array
    {
        if (($at = strrpos($name, '@')) !== false) $name = substr($name, $at + 1);
        if (preg_match('/(?<![A-Za-z])FC2[-_ ]?(?:PPV)?[-_ ]?(\d{5,8})(?!\d)/i', $name, $m, PREG_OFFSET_CAPTURE)) $code = 'FC2-PPV-' . $m[1][0];
        elseif (preg_match('/(?<![A-Za-z])([A-Za-z]{2,6})[-_ ]?(\d{2,5})(?!\d)/', $name, $m, PREG_OFFSET_CAPTURE)) $code = strtoupper($m[1][0]) . '-' . str_pad(ltrim($m[2][0], '0'), 3, '0', STR_PAD_LEFT);
        else return null;
        $rest = substr($name, $m[0][1] + strlen($m[0][0]));
        $part = preg_match('/^[-_ ]?(?:cd|part|pt)?[-_ ]?(\d{1,2}|[A-Ha-h])(?![A-Za-z0-9])/i', $rest, $p) ? strtoupper(ltrim($p[1], '0')) : '';
        return [$code, $part];
    }

    /** the 중복 검색 tab's lists {folders, exclude} as server paths, kept for next time: [folders, excluded (with the last /), folders not there] */
    private static function dupFolders(array $in): array
    {
        $dirs = $bad = $skip = [];
        foreach ((array) ($in['folders'] ?? []) as $p) {
            if (trim((string) $p) === '') continue;
            $d = self::drive((string) $p);
            if ($d !== null && is_dir($d)) $dirs[$d] = true; else $bad[] = trim((string) $p);
        }
        foreach ((array) ($in['exclude'] ?? []) as $p) {
            $d = self::drive((string) $p);
            if ($d !== null) $skip[rtrim($d, '/') . '/'] = true;
        }
        $dirs = array_keys($dirs);
        $skip = array_keys($skip);
        if ($dirs) {
            self::store('dupfolders', $dirs);
            self::store('dupexclude', array_map(static fn ($d) => rtrim($d, '/') ?: '/', $skip));
        }
        return [$dirs, $skip, $bad];
    }

    private static function noFolder(array $bad): string
    {
        return '폴더를 찾을 수 없습니다 (이 PC 드라이브의 경로만: 예 T:\\영상)' . ($bad ? ': ' . implode(', ', $bad) : '');
    }

    private function dupsRun()
    {
        session_write_close();
        if ($this->request->getMethod() !== 'POST') {
            $list = self::store('dupfolders') ?: self::store('folders');
            return $this->response->setJSON(['folders' => array_map([self::class, 'win'], $list), 'exclude' => array_map([self::class, 'win'], self::store('dupexclude'))]);
        }
        $in = $this->request->getJSON(true) ?: [];
        [$dirs, $skip, $bad] = self::dupFolders($in);
        if (! $dirs) return $this->response->setStatusCode(400)->setJSON(['error' => self::noFolder($bad)]);
        set_time_limit(600);
        $by = [];
        $seen = [];
        $n = $nocode = 0;
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
            $it->setMaxDepth(6);
            foreach ($it as $f) {
                if (! $f->isFile() || ! in_array(strtolower($f->getExtension()), self::VIDEO, true)) continue;
                $path = $f->getPathname();
                if (isset($seen[$path])) continue;   // a folder given inside another one
                if (stripos($path, '/$RECYCLE.BIN/') !== false) continue;   // each drive's recycle bin
                foreach ($skip as $x) if (str_starts_with($path, $x)) continue 2;
                $seen[$path] = true;
                $n++;
                $k = self::nameCode($f->getBasename('.' . $f->getExtension()));
                if ($k === null) { $nocode++; continue; }
                $by[$k[0]][] = ['show' => self::win($path), 'size' => (int) $f->getSize(), 'part' => $k[1]];
            }
        }
        $groups = [];
        foreach ($by as $code => $files) {
            // parts 1, 2, 3 of one work are not duplicates: only the same part twice, or a whole file beside parts
            $parts = array_column($files, 'part');
            if (count($files) < 2 || (count(array_unique($parts)) === count($parts) && ! in_array('', $parts, true))) continue;
            usort($files, static fn ($a, $b) => strnatcasecmp(basename(str_replace('\\', '/', $a['show'])), basename(str_replace('\\', '/', $b['show']))) ?: $b['size'] <=> $a['size']);   // by name ("A" before "B"), the same name: larger first
            $groups[] = ['code' => $code, 'files' => $files];
        }
        usort($groups, static fn ($a, $b) => strnatcasecmp($a['code'], $b['code']));
        return $this->response->setJSON(['folders' => array_map([self::class, 'win'], $dirs), 'bad' => $bad, 'videos' => $n, 'nocode' => $nocode, 'codes' => count($by), 'groups' => $groups, 'exclude' => array_map([self::class, 'win'], self::store('dupexclude'))]);
    }

    /** POST /avcode/dups/delete {file: "U:\\x\\a.mp4"} - deletes one video for good (no recycle bin from here); only inside the 중복 검색 folders */
    public function dupDelete()
    {
        session_write_close();
        $f = self::drive((string) (($this->request->getJSON(true) ?: [])['file'] ?? ''));
        $ok = false;
        if ($f !== null) foreach (self::store('dupfolders') as $d) if (str_starts_with($f, rtrim($d, '/') . '/')) $ok = true;
        if (! $ok || ! is_file($f) || ! in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), self::VIDEO, true)) return $this->response->setStatusCode(400)->setJSON(['error' => '검색 폴더 안의 영상이 아닙니다']);
        if (! @unlink($f)) return $this->response->setStatusCode(500)->setJSON(['error' => '삭제 실패 (사용 중이거나 권한 없음)']);
        log_message('notice', 'avcode dups: deleted ' . $f);
        db_connect()->table('av_files')->where('path', $f)->delete();   // 품번 관리 keeps the same list
        return $this->response->setJSON(['ok' => true]);
    }

    /** POST /avcode/dups/rename {file: "U:\\x\\a.mp4", name: "b"} - new name in the same folder, extension kept; only inside the 중복 검색 folders */
    public function dupRename()
    {
        session_write_close();
        $in = $this->request->getJSON(true) ?: [];
        $f = self::drive((string) ($in['file'] ?? ''));
        $ok = false;
        if ($f !== null) foreach (self::store('dupfolders') as $d) if (str_starts_with($f, rtrim($d, '/') . '/')) $ok = true;
        if (! $ok || ! is_file($f) || ! in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), self::VIDEO, true)) return $this->response->setStatusCode(400)->setJSON(['error' => '검색 폴더 안의 영상이 아닙니다']);
        $name = rtrim(trim((string) ($in['name'] ?? '')), '. ');
        if ($name === '' || preg_match('#[\\\\/:*?"<>|\x00-\x1f]#', $name)) return $this->response->setStatusCode(400)->setJSON(['error' => '쓸 수 없는 이름입니다 (\\ / : * ? " < > | 제외)']);
        $to = dirname($f) . '/' . $name . '.' . pathinfo($f, PATHINFO_EXTENSION);
        if ($to === $f) return $this->response->setJSON(['show' => self::win($f)]);
        // Windows names ignore case: "a.mp4" -> "A.mp4" is the same file, anything else that exists is taken
        if (file_exists($to) && strcasecmp($to, $f) !== 0) return $this->response->setStatusCode(400)->setJSON(['error' => '같은 이름의 파일이 이미 있습니다']);
        if (! @rename($f, $to)) return $this->response->setStatusCode(500)->setJSON(['error' => '이름 변경 실패 (사용 중이거나 권한 없음)']);
        db_connect()->table('av_files')->where('path', $f)->update(['path' => $to]);
        return $this->response->setJSON(['show' => self::win($to)]);
    }

    /**
     * POST /avcode/parts {file} - every part of the video's split work in its folder gets Plex's name "<CODE>-part<N>.<ext>";
     * files beside a part with the same name and more after it ("x.ko.srt", "x.nfo") go along. Nothing is renamed when a
     * new name is taken or two parts would get the same number.
     */
    public function partsRename()
    {
        session_write_close();
        [$file, $why] = self::videoIn((string) (($this->request->getJSON(true) ?: [])['file'] ?? ''));
        if ($file === null) return $this->response->setStatusCode(400)->setJSON(['error' => $why]);
        $pp = self::parts($file);
        if ($pp === null) return $this->response->setStatusCode(400)->setJSON(['error' => '분할 영상이 아닙니다 (같은 폴더에 같은 품번의 파트 2개 이상)']);
        $dir = dirname($file);
        $plan = $nos = [];
        foreach ($pp[1] as $p => $part) {
            $no = self::partNo($part);
            if (isset($nos[$no])) return $this->response->setStatusCode(400)->setJSON(['error' => '파트 번호가 겹칩니다: ' . basename($nos[$no]) . ', ' . basename($p)]);
            $nos[$no] = $p;
            $to = $dir . '/' . $pp[0] . '-part' . $no . '.' . pathinfo($p, PATHINFO_EXTENSION);
            if ($to === $p) continue;
            if (file_exists($to) && strcasecmp($to, $p) !== 0) return $this->response->setStatusCode(400)->setJSON(['error' => '같은 이름의 파일이 이미 있습니다: ' . self::win($to)]);
            $plan[$p] = $to;
        }
        $names = scandir($dir) ?: [];
        $done = [];
        foreach ($plan as $from => $to) {
            if (! @rename($from, $to)) return $this->response->setStatusCode(500)->setJSON(['error' => '이름 변경 실패 (사용 중이거나 권한 없음): ' . self::win($from), 'done' => $done]);
            db_connect()->table('av_files')->where('path', $from)->update(['path' => $to]);
            $done[] = basename($from) . ' -> ' . basename($to);
            $old = pathinfo($from, PATHINFO_FILENAME) . '.';
            $new = pathinfo($to, PATHINFO_FILENAME) . '.';
            foreach ($names as $n) {
                if (! str_starts_with($n, $old) || $dir . '/' . $n === $from || in_array(strtolower(pathinfo($n, PATHINFO_EXTENSION)), self::VIDEO, true)) continue;
                $dst = $dir . '/' . $new . substr($n, strlen($old));
                if (! file_exists($dst) && @rename($dir . '/' . $n, $dst)) $done[] = $n . ' -> ' . basename($dst);
            }
        }
        return $this->response->setJSON(['ok' => true, 'done' => $done]);
    }

    /**
     * 품번 관리. GET /avcode/lib -> every code that has a video under the scan folders (the 중복 검색 lists), by code,
     * with what av_codes knows about it. POST {scan: true} reads the folders again into av_files.
     */
    public function lib()
    {
        session_write_close();
        $db = db_connect();
        $dirs = self::store('dupfolders') ?: self::store('folders');
        if ($this->request->getMethod() === 'POST') {
            // the lists as the 중복 검색 tab shows them now; without them the ones kept
            $in = ($this->request->getJSON(true) ?: []);
            if (empty($in['folders'])) $in = ['folders' => array_map([self::class, 'win'], $dirs), 'exclude' => array_map([self::class, 'win'], self::store('dupexclude'))];
            [$dirs, $skip, $bad] = self::dupFolders($in);
            if (! $dirs) return $this->response->setStatusCode(400)->setJSON(['error' => self::noFolder($bad)]);
            set_time_limit(900);
            $rows = [];
            $seen = [];
            $nocode = 0;
            foreach ($dirs as $dir) {
                if (! is_dir($dir)) continue;
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
                $it->setMaxDepth(6);
                foreach ($it as $f) {
                    if (! $f->isFile() || ! in_array(strtolower($f->getExtension()), self::VIDEO, true)) continue;
                    $path = $f->getPathname();
                    if (isset($seen[$path]) || stripos($path, '/$RECYCLE.BIN/') !== false) continue;
                    foreach ($skip as $x) if (str_starts_with($path, $x)) continue 2;
                    $seen[$path] = true;
                    $k = self::nameCode($f->getBasename('.' . $f->getExtension()));
                    if ($k === null) { $nocode++; continue; }
                    $rows[] = ['code' => $k[0], 'part' => $k[1], 'path' => $path, 'size' => (int) $f->getSize()];
                }
            }
            $db->transStart();
            $db->table('av_files')->emptyTable();
            foreach (array_chunk($rows, 500) as $c) $db->table('av_files')->insertBatch($c);
            $db->transComplete();
            self::store('lib', ['scanned' => time(), 'nocode' => $nocode]);
            self::subIndex(true);
        }
        $info = [];
        foreach ($db->query('SELECT c.code, c.data, c.ko FROM av_codes c WHERE c.code IN (SELECT code FROM av_files)')->getResultArray() as $r) {
            $d = json_decode((string) $r['data'], true) ?: [];
            $act = (array) ($d['r18']['actresses'] ?? []);
            $info[$r['code']] = ['title' => (string) ($d['r18']['title_ja'] ?? '') ?: (string) ($d['missav']['title'] ?? ''),
                'cast' => array_values((array) ($d['avdbs']['cast'] ?? [])), 'jp' => array_column($act, 'kanji'),
                'find' => implode(' ', array_merge(array_column($act, 'kana'), array_column($act, 'romaji'))),
                'r18' => ! isset($d['r18']['error']), 'more' => isset($d['avdbs']['cast']) || ! isset($d['missav']['error']), 'ko' => strlen((string) $r['ko']) > 5];
        }
        $subs = self::subIndex();
        $codes = [];
        foreach ($db->table('av_files')->orderBy('code')->orderBy('part')->get()->getResultArray() as $f) {
            $codes[$f['code']] ??= ['code' => $f['code'], 'files' => [], 'info' => $info[$f['code']] ?? null,
                                    'subs' => array_map([self::class, 'win'], $subs['files'][$f['code']] ?? [])];
            $codes[$f['code']]['files'][] = ['show' => self::win($f['path']), 'size' => (int) $f['size'], 'part' => $f['part']];
        }
        uksort($codes, 'strnatcasecmp');
        foreach ($codes as &$c) usort($c['files'], static fn ($a, $b) => strnatcasecmp(basename(str_replace('\\', '/', $a['show'])), basename(str_replace('\\', '/', $b['show']))));
        unset($c);
        $m = self::store('lib');
        return $this->response->setJSON(['folders' => array_map([self::class, 'win'], $dirs), 'exclude' => array_map([self::class, 'win'], self::store('dupexclude')), 'bad' => $bad ?? [],
            'scanned' => isset($m['scanned']) ? date('m-d H:i', $m['scanned']) : '', 'nocode' => $m['nocode'] ?? 0, 'codes' => array_values($codes),
            'left' => count($codes) - count($info),
            'sub' => ['folders' => array_map([self::class, 'win'], self::subDirs()), 'files' => array_sum(array_map('count', $subs['files'])), 'codes' => count($subs['files'])]]);
    }

    /** the subtitle collection matched against 품번 관리: "자막 모음" at the top of any drive (S: on 2026-12-26, E: since the drives were changed) */
    private static function subDirs(): array
    {
        return glob('/mnt/?/자막 모음', GLOB_ONLYDIR) ?: [];
    }

    private const SUB_EXT  = ['smi', 'srt', 'ass', 'ssa', 'vtt', 'sub'];

    /**
     * The subtitle files of subDirs() by product code (the same code rule as the videos): ['built' => time,
     * 'files' => [code => [paths]]]. Kept in a file; read again by 폴더 스캔 or when there is none yet.
     */
    private static function subIndex(bool $fresh = false): array
    {
        $ix = self::store('subs');
        if (! $fresh && isset($ix['built'])) return $ix;
        $files = [];
        foreach (self::subDirs() as $dir) {
            if (! is_dir($dir)) continue;
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
            $it->setMaxDepth(6);
            foreach ($it as $f) {
                if (! $f->isFile() || ! in_array(strtolower($f->getExtension()), self::SUB_EXT, true)) continue;
                $k = self::nameCode($f->getBasename('.' . $f->getExtension()));
                if ($k !== null) $files[$k[0]][] = $f->getPathname();
            }
        }
        foreach ($files as &$l) sort($l, SORT_NATURAL | SORT_FLAG_CASE);
        unset($l);
        return self::store('subs', ['built' => time(), 'files' => $files]);
    }

    /** POST /avcode/lib/fill - r18.dev for a few of the scanned codes that have no record yet (the page calls it until none is left) */
    public function libFill()
    {
        session_write_close();
        set_time_limit(120);
        $db = db_connect();
        $q = 'FROM av_files f LEFT JOIN av_codes c ON c.code = f.code WHERE c.id IS NULL';
        $done = [];
        foreach ($db->query("SELECT DISTINCT f.code $q ORDER BY f.code LIMIT 1")->getResultArray() as $r) {
            $code = $r['code'];
            // r18.dev has no FC2 works: recorded as such without asking
            $r18 = str_starts_with($code, 'FC2') ? ['error' => 'r18.dev에 없는 계열'] : $this->r18($code);
            // only "no such work" (404) is an answer to keep; 429 (too many requests) and the like are tried again later
            if (isset($r18['error']) && ! in_array($r18['error'], ['HTTP 404', 'r18.dev에 없는 계열'], true)) {
                return $this->response->setJSON(['done' => [], 'wait' => $r18['error'], 'blocked' => $r18['error'] === self::R18_BLOCKED, 'left' => (int) $db->query("SELECT COUNT(DISTINCT f.code) n $q")->getRow()->n]);
            }
            $set = $this->gather($code, null, false, $r18);
            $now = gmdate('Y-m-d H:i:s');
            $db->table('av_codes')->ignore(true)->insert($set + ['code' => $code, 'searches' => 0, 'created_at' => $now]);
            $done[] = $code;
        }
        return $this->response->setJSON(['done' => $done, 'left' => (int) $db->query("SELECT COUNT(DISTINCT f.code) n $q")->getRow()->n]);
    }

    /** a video of the 중복 검색 / 품번 관리 folders, as a server path; null for anything else */
    private static function scanFile(string $p): ?string
    {
        $f = self::drive($p);
        if ($f === null || ! is_file($f) || ! in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), self::VIDEO, true)) return null;
        foreach (self::store('dupfolders') as $d) if (str_starts_with($f, rtrim($d, '/') . '/')) return $f;
        return null;
    }

    /**
     * 병합 / 변환. POST /avcode/merge {files: [...]} joins the files in the order given into one .mkv beside the first
     * (one file: only converted). Streams are copied; with a .wmv or .avi among them the picture is encoded to H.264
     * (the GPU's NVENC, preset p5, CQ 23, same size) and the sound still copied. ffmpeg runs on its own, one job at a
     * time: a request made meanwhile waits in a queue (refused when one of its files is already running or waiting)
     * and is started by the job before it (spark avcode:mergenext). The originals stay.
     * POST {cancel: true} stops the running one, {clear: true} empties the queue. GET -> how far it is.
     */
    public function merge()
    {
        session_write_close();
        if ($this->request->getMethod() === 'POST') {
            $in = $this->request->getJSON(true) ?: [];
            if (! empty($in['clear'])) self::store('mergeq', []);
            elseif (! empty($in['cancel'])) {
                $job = self::store('merge');
                if ($job && self::mergeRuns($job)) {
                    posix_kill(-(int) $job['pid'], 15);   // the job's shell goes with it, so what it would have done is done here
                    usleep(500000);
                    @unlink($job['out'] . '.part');
                    $job['error'] = '취소함';
                    self::store('merge', $job);
                    self::mergeNext();
                }
            } else {
                $files = array_values(array_unique(array_filter(array_map(static fn ($p) => self::scanFile((string) $p), (array) ($in['files'] ?? [])))));
                if (! $files || count($files) !== count((array) ($in['files'] ?? []))) return $this->response->setStatusCode(400)->setJSON(['error' => '검색 폴더 안의 영상이 아닌 파일이 있습니다']);
                // joined in the order of the names ("... A" before "... B", "-2" before "-10"), whatever order they were listed in
                usort($files, static fn ($a, $b) => strnatcasecmp(basename($a), basename($b)));
                $ext = array_map(static fn ($f) => strtolower(pathinfo($f, PATHINFO_EXTENSION)), $files);
                if (count($files) === 1 && ! array_intersect($ext, ['wmv', 'avi'])) return $this->response->setStatusCode(400)->setJSON(['error' => '파일 하나만 고르면 변환입니다: wmv, avi만 됩니다']);
                $lock = fopen(WRITEPATH . 'avcode-merge.lock', 'c');
                flock($lock, LOCK_EX);
                $job = self::store('merge');
                $busy = $job && self::mergeRuns($job) ? $job['files'] : [];
                $q = self::store('mergeq');
                foreach ($q as $w) $busy = array_merge($busy, $w);
                $dup = array_intersect($files, $busy);
                if (! $dup) { $q[] = $files; self::store('mergeq', $q); }
                flock($lock, LOCK_UN);
                if ($dup) return $this->response->setStatusCode(409)->setJSON(['error' => '이미 진행 중이거나 대기 중인 파일입니다: ' . basename(reset($dup))]);
                self::mergeNext();   // starts it now when nothing is running
            }
        }
        $job = self::store('merge');
        $o = ['queue' => array_map(static fn ($w) => count($w) . '개: ' . basename($w[0]), self::store('mergeq')), 'log' => self::store('mergelog')];
        if (! $job) return $this->response->setJSON($o + ['state' => 'none']);
        $o += ['out' => self::win($job['out']), 'n' => count($job['files']), 'enc' => $job['enc'], 'mins' => (int) round((time() - $job['started']) / 60)];
        if (self::mergeRuns($job)) {
            $us = preg_match_all('/^out_time_us=(\d+)/m', (string) @file_get_contents($job['tmp'] . '.prog'), $m) ? (int) end($m[1]) : 0;
            return $this->response->setJSON($o + ['state' => 'run', 'pct' => $job['total'] > 0 ? min(99, (int) floor($us / 10000 / $job['total'])) : 0]);
        }
        self::mergeNext();   // a job that ended without calling it (server restart): closed here
        return $this->response->setJSON(['state' => 'idle', 'log' => self::store('mergelog')] + $o);
    }

    private static function mergeRuns(array $j): bool
    {
        return ! empty($j['pid']) && empty($j['closed']) && ! is_file($j['tmp'] . '.rc') && posix_kill((int) $j['pid'], 0);
    }

    /** closes the job that ended (its file joins 품번 관리, its result goes to the log), then starts the first one waiting that can start */
    public static function mergeNext(): void
    {
        $lock = fopen(WRITEPATH . 'avcode-merge.lock', 'c');
        flock($lock, LOCK_EX);
        $job = self::store('merge');
        if ($job && self::mergeRuns($job)) { flock($lock, LOCK_UN); return; }
        $log = self::store('mergelog');
        $note = static function (string $out, string $res) use (&$log): void { array_unshift($log, date('m-d H:i') . ' ' . $res . ': ' . self::win($out)); $log = array_slice($log, 0, 8); };
        if ($job && empty($job['closed'])) {
            $rc = is_file($job['tmp'] . '.rc') ? trim((string) file_get_contents($job['tmp'] . '.rc')) : '';
            if ($rc === '0' && is_file($job['out'])) {
                $k = self::nameCode(pathinfo($job['out'], PATHINFO_FILENAME));
                if ($k) db_connect()->table('av_files')->insert(['code' => $k[0], 'part' => $k[1], 'path' => $job['out'], 'size' => (int) filesize($job['out'])]);
                $note($job['out'], '완료');
            } else {
                $err = array_slice(array_filter(explode("\n", (string) @file_get_contents($job['tmp'] . '.log'))), -2);
                $note($job['out'], '실패 (' . ($job['error'] ?? (trim(implode(' / ', $err)) ?: '중단됨')) . ')');
            }
            foreach (['.txt', '.prog', '.log', '.rc'] as $e) @unlink($job['tmp'] . $e);
            $job['closed'] = true;
            self::store('merge', $job);
        }
        $q = self::store('mergeq');
        while ($q) {
            $files = array_shift($q);
            $r = self::mergeStart($files);
            if (is_array($r)) { self::store('merge', $r); break; }
            $note($files[0], '실패 (' . $r . ')');
        }
        self::store('mergeq', $q);
        self::store('mergelog', $log);
        flock($lock, LOCK_UN);
    }

    /** starts ffmpeg for these files: the job, or why it could not start */
    private static function mergeStart(array $files)
    {
        foreach ($files as $f) if (! is_file($f)) return '파일이 없어졌습니다: ' . basename($f);
        $enc = (bool) array_intersect(array_map(static fn ($f) => strtolower(pathinfo($f, PATHINFO_EXTENSION)), $files), ['wmv', 'avi']);
        // the name: what the chosen names have in common ("DV-1195-1", "DV-1195-2" -> "DV-1195")
        $names = array_map(static fn ($f) => pathinfo($f, PATHINFO_FILENAME), $files);
        $base = $names[0];
        foreach ($names as $n) while ($base !== '' && ! str_starts_with($n, $base)) $base = mb_substr($base, 0, -1);
        $base = rtrim($base, " -_.([") ?: $names[0];
        $out = dirname($files[0]) . '/' . $base . '.mkv';
        if (file_exists($out)) $out = dirname($files[0]) . '/' . $base . (count($files) > 1 ? '_merged' : '_h264') . '.mkv';
        if (file_exists($out)) return '결과 파일이 이미 있습니다';
        $total = 0.0;
        foreach ($files as $f) $total += (float) shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($f) . ' 2>/dev/null');
        $tmp = WRITEPATH . 'avcode-merge-' . bin2hex(random_bytes(4));
        file_put_contents($tmp . '.txt', implode('', array_map(static fn ($f) => "file '" . str_replace("'", "'\\''", $f) . "'\n", $files)));
        $part = $out . '.part';
        $cmd = 'ffmpeg -nostdin -y -f concat -safe 0 -i ' . escapeshellarg($tmp . '.txt') . ' -map 0:v:0 -map 0:a? '
             . ($enc ? '-c:v h264_nvenc -preset p5 -rc vbr -cq 23 -b:v 0 -pix_fmt yuv420p' : '-c:v copy') . ' -c:a copy -f matroska -progress ' . escapeshellarg($tmp . '.prog')
             . ' -nostats ' . escapeshellarg($part) . ' 2> ' . escapeshellarg($tmp . '.log');
        $sh = $cmd . '; rc=$?; if [ $rc -eq 0 ]; then mv ' . escapeshellarg($part) . ' ' . escapeshellarg($out) . '; else rm -f ' . escapeshellarg($part) . '; fi; echo $rc > ' . escapeshellarg($tmp . '.rc')
            . '; php ' . escapeshellarg(ROOTPATH . 'spark') . ' avcode:mergenext > /dev/null 2>&1';
        $pid = (int) shell_exec('setsid nohup sh -c ' . escapeshellarg($sh) . ' > /dev/null 2>&1 & echo $!');
        if ($pid < 2) return 'ffmpeg를 시작하지 못했습니다';
        return ['pid' => $pid, 'tmp' => $tmp, 'out' => $out, 'files' => $files, 'total' => $total, 'enc' => $enc, 'started' => time()];
    }

    /** GET /avcode/dirs?path=U:\x -> the folders inside it, for picking one by mouse; no path -> the drives */
    public function dirs()
    {
        session_write_close();
        $p = trim((string) $this->request->getGet('path'));
        if ($p === '') {
            $out = [];
            foreach (glob('/mnt/[a-z]', GLOB_ONLYDIR) ?: [] as $d) $out[] = ['name' => self::win($d), 'path' => self::win($d)];
            return $this->response->setJSON(['path' => '', 'up' => null, 'dirs' => $out]);
        }
        $dir = self::drive($p);
        if ($dir === null || ! is_dir($dir)) return $this->response->setStatusCode(400)->setJSON(['error' => '폴더를 찾을 수 없습니다']);
        $out = [];
        foreach (@scandir($dir) ?: [] as $n) {
            if ($n[0] === '.' || $n[0] === '$' || $n === 'System Volume Information' || ! is_dir("$dir/$n")) continue;
            $out[] = ['name' => $n, 'path' => self::win(rtrim($dir, '/') . '/' . $n)];
        }
        return $this->response->setJSON(['path' => self::win($dir), 'up' => preg_match('#^/mnt/[a-z]/?$#', $dir) ? '' : self::win(dirname($dir)), 'dirs' => $out]);
    }

    /** GET /actorimg/<actor id>.jpg - the actor's photo, whatever its real type; no login (Plex fetches it) */
    public function actorimg(string $img)
    {
        $t = db_connect()->table('av_actors');
        $a = $t->where('id', (int) $img)->get()->getRowArray();
        if (! $a && ($to = (int) (self::store('actormerged')[(int) $img] ?? 0))) $a = $t->where('id', $to)->get()->getRowArray();   // merged into another
        $src = $a ? self::photoSrc($a) : '';
        if ($src === '' || ! is_file(self::photoFile($a, $src))) return $this->response->setStatusCode(404)->setBody('not found');
        return $this->response->setContentType(array_search($a['img_' . $src], self::IMG_EXT, true) ?: 'image/jpeg')->setHeader('Cache-Control', 'public, max-age=3600')->setBody((string) file_get_contents(self::photoFile($a, $src)));
    }
}
