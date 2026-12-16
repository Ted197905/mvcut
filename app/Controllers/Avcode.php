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
    /** hosts /avcode/proxy may fetch (it must not be an open proxy) */
    private const PROXY_HOSTS = ['r18.dev'];
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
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
            CURLOPT_ENCODING => '', CURLOPT_USERAGENT => self::UA,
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
    private static function r18data(string $code): array
    {
        [$st, $body, , $err] = self::get(sprintf(self::R18_DVD, rawurlencode($code)));
        $d = $st === 200 ? json_decode($body, true) : null;
        if (! is_array($d)) return ['error' => $err ?: "HTTP $st"];
        if (! empty($d['content_id'])) {
            [$st2, $b2] = self::get(sprintf(self::R18_COMBINED, rawurlencode((string) $d['content_id'])));
            $c = $st2 === 200 ? json_decode($b2, true) : null;
            if (is_array($c)) $d = array_merge($d, $c);
        }
        return $d;
    }

    private function r18(string $code): array
    {
        $d = self::r18data($code);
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
                'cover' => (string) ($d['jacket_full_url'] ?? ($d['images']['jacket_image']['large2'] ?? '')), 'ja' => array_keys($ja)];
    }

    /** GET /avcode/search?q=NNPJ-567 */
    public function search()
    {
        $code = self::code((string) $this->request->getGet('q'));
        if (strlen($code) < 3) return $this->response->setStatusCode(400)->setJSON(['error' => '품번을 입력하세요.']);
        $e = rawurlencode($code);
        session_write_close();
        $r18 = $this->r18($code);
        // the r18.dev page is addressed by content id (dvd_id= answers 404 for the page, 200 only for /json)
        $r18Page = 'https://r18.dev/videos/vod/movies/detail/-/' . (! empty($r18['content_id']) ? 'id=' . rawurlencode((string) $r18['content_id']) : "dvd_id=$e") . '/';
        return $this->response->setJSON([
            'code' => $code,
            'frames' => [
                ['r18.dev', $r18Page],
                ['Google "' . $code . '"', 'https://www.google.com/search?tbm=isch&q=' . rawurlencode('"' . $code . '"'), false],   // false: link only (Google Images needs its own scripts and origin, the proxy shows nothing)
                ['Google "' . $code . ' cover"', 'https://www.google.com/search?tbm=isch&q=' . rawurlencode($code . ' cover'), false],
            ],
            'missav' => $this->missav($code),
            'r18' => $r18,
        ]);
    }

    /** GET /avcode/proxy?url= - fetched here so X-Frame-Options / CSP of the site do not reach the iframe */
    public function proxy()
    {
        $url = (string) $this->request->getGet('url');
        $allowed = static fn (string $u): bool => (bool) preg_match('#^https://#i', $u) && array_filter(self::PROXY_HOSTS,
            static fn ($h) => ($host = strtolower((string) parse_url($u, PHP_URL_HOST))) === $h || str_ends_with($host, '.' . $h));
        if (! $allowed($url)) return $this->response->setStatusCode(400)->setBody('허용되지 않은 주소');
        session_write_close();
        [$st, $html, $final, $err] = self::get($url);
        if (! $allowed($final)) return $this->response->setStatusCode(400)->setBody('허용되지 않은 주소로 넘어감');   // a redirect left the list
        // the page's scripts must not run as this site (they would act with the admin's login): opaque origin; no popups (avdbs and Google opened tabs by themselves)
        $this->response->setHeader('Content-Security-Policy', 'sandbox allow-scripts allow-forms');
        if ($html === '') return $this->response->setStatusCode(502)->setBody('가져오기 실패: ' . esc($err ?: "HTTP $st"));
        $html = preg_replace('#<meta[^>]+http-equiv=["\']?Content-Security-Policy[^>]*>#i', '', $html);
        $base = '<base href="' . esc($final, 'attr') . '" target="_blank">';
        $html = preg_match('#<head\b[^>]*>#i', $html) ? preg_replace('#(<head\b[^>]*>)#i', '$1' . $base, $html, 1) : $base . $html;
        return $this->response->setStatusCode($st ?: 200)->setContentType('text/html; charset=UTF-8')->setBody($html);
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
    private const TG_PROMPT = "You are a professional Japanese (ja) to Korean (ko) translator. Your goal is to accurately convey the meaning and nuances of the original Japanese text while adhering to Korean grammar, vocabulary, and cultural sensitivities.\nKeep every line on its own line, in the same order; leave the part before each colon, product codes, dates and numbers as they are.\nProduce only the Korean translation, without any additional explanations or commentary. Please translate the following Japanese text into Korean:\n\n\n";

    /** One Ollama chat, read as a stream so an aborted answer keeps what was written: [text, error, seconds] */
    private static function ask(array $m, string $text, float $temp, float $left): array
    {
        $payload = [
            'model' => $m['model'], 'stream' => true, 'think' => false, 'keep_alive' => (O::HOLD_AFTER / 60) . 'm',
            'messages' => [
                ['role' => 'system', 'content' => '일본어를 자연스러운 한국어로 번역하는 번역가. 줄 구조와 "키:" 부분은 그대로 두고 값만 번역한다. 품번, 날짜, 숫자, 영문 이름은 그대로 둔다. 번역문만 출력한다.'],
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
        O::hold();   // like the chat pages: the automatic work waits and its models leave the GPU
        O::unloadOthers($m['model']);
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
        O::hold();
        @file_put_contents(WRITEPATH . 'logs/avcode-translate.log', json_encode([
            'at' => date('Y-m-d H:i:s'), 'model' => $m['model'], 'code' => mb_substr((string) ($in['code'] ?? ''), 0, 20), 'lines' => count($src), 'chars' => mb_strlen($text),
            'sec' => round(microtime(true) - $t0, 1), 'rounds' => $rounds, 'skipped' => $skipped, 'fail' => $fail,
        ], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        if (! $out) return $this->response->setStatusCode(502)->setJSON(['error' => ($tg ? 'TranslateGemma: ' : 'Gemma4: ') . ($fail ?: '빈 응답')]);
        return $this->response->setJSON(['ko' => implode("\n", $out), 'skipped' => $skipped]);
    }
    // ---- 폴더 NFO: the actors of each video in a folder of this PC, kept in <video name>.nfo (Kodi form; Plex 1.43.1+ reads it)

    private const VIDEO = ['mp4', 'mkv', 'avi', 'wmv', 'mov', 'm4v', 'ts', 'mpg', 'iso', 'webm'];
    private const ACTOR_IMG = 'https://pics.dmm.co.jp/mono/actjpgs/';

    /** "T:\dir\x" or "/mnt/t/dir/x" -> the real path, only inside a Windows drive of this PC (/mnt/<letter>/) */
    private static function drive(string $p): ?string
    {
        $p = trim(trim($p), "\"'");
        if (preg_match('#^([A-Za-z]):[\\\\/]*(.*)$#s', $p, $m)) $p = '/mnt/' . strtolower($m[1]) . '/' . str_replace('\\', '/', $m[2]);
        $r = realpath($p);
        return $r !== false && preg_match('#^/mnt/[a-z](/|$)#', $r) ? $r : null;
    }

    /** the product code in a file name: letters, hyphen, number ("abw296", "ABW-296", "abw_296") */
    private static function codeIn(string $name): string
    {
        return preg_match('/(?<![A-Za-z])([A-Za-z]{2,6})[-_ ]?(\d{2,5})(?!\d)/', $name, $m) ? strtoupper($m[1]) . '-' . $m[2] : '';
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

    /** GET /avcode/folder?path= -> the videos under it (3 levels), each with its code and what its .nfo says */
    public function folder()
    {
        $dir = self::drive((string) $this->request->getGet('path'));
        if ($dir === null || ! is_dir($dir)) return $this->response->setStatusCode(400)->setJSON(['error' => '폴더를 찾을 수 없습니다 (이 PC 드라이브의 경로만: 예 T:\\영상)']);
        session_write_close();
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD);
        $it->setMaxDepth(3);
        foreach ($it as $f) {
            if (! $f->isFile() || ! in_array(strtolower($f->getExtension()), self::VIDEO, true)) continue;
            $path = $f->getPathname();
            $nfo = self::nfoPath($path);
            [$doc, $actors] = self::nfoRead($nfo);
            $files[] = ['file' => $path, 'name' => ltrim(substr($path, strlen($dir)), '/'), 'code' => self::codeIn($f->getBasename('.' . $f->getExtension())),
                        'nfo' => is_file($nfo), 'bad' => $doc === null, 'actors' => $actors];
            if (count($files) >= 1000) break;
        }
        usort($files, static fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
        return $this->response->setJSON(['dir' => $dir, 'files' => $files]);
    }

    /** GET /avcode/cast?q=ABW-296 -> the actresses r18.dev lists (names and DMM's photo address) */
    public function cast()
    {
        $code = self::code((string) $this->request->getGet('q'));
        if (strlen($code) < 3) return $this->response->setStatusCode(400)->setJSON(['error' => '품번 없음']);
        session_write_close();
        $d = self::r18data($code);
        if (isset($d['error'])) return $this->response->setJSON(['code' => $code, 'actresses' => [], 'error' => 'r18.dev: ' . $d['error']]);
        $list = [];
        foreach ((array) ($d['actresses'] ?? []) as $a) {
            if (! is_array($a)) continue;
            $img = trim((string) ($a['image_url'] ?? ''));
            $list[] = ['kanji' => (string) ($a['name_kanji'] ?? ''), 'kana' => (string) ($a['name_kana'] ?? ''), 'romaji' => (string) ($a['name_romaji'] ?? ''),
                       'image' => $img === '' ? '' : (str_starts_with($img, 'http') ? $img : self::ACTOR_IMG . $img)];
        }
        return $this->response->setJSON(['code' => $code, 'actresses' => $list]);
    }

    /**
     * POST /avcode/nfo JSON {file, actors: [{name, thumb}]} -> writes <video name>.nfo beside the video: the <actor> entries
     * are replaced, everything else in an existing file stays. A DMM photo address is fetched once into writable/actors and
     * the NFO gets this site's address for it (GET /actorimg/<file>, open to all: Plex reads it without a login).
     */
    public function nfo()
    {
        $in = $this->request->getJSON(true) ?: [];
        $file = self::drive((string) ($in['file'] ?? ''));
        if ($file === null || ! is_file($file) || ! in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::VIDEO, true)) {
            return $this->response->setStatusCode(400)->setJSON(['error' => '영상 파일을 찾을 수 없습니다.']);
        }
        session_write_close();
        $nfo = self::nfoPath($file);
        [$doc, ] = self::nfoRead($nfo);
        if ($doc === null) return $this->response->setStatusCode(409)->setJSON(['error' => '기존 NFO를 읽을 수 없어(XML 아님) 그대로 두었습니다.']);
        $actors = [];
        foreach ((array) ($in['actors'] ?? []) as $a) {
            $name = mb_substr(trim((string) ($a['name'] ?? '')), 0, 100);
            $thumb = trim((string) ($a['thumb'] ?? ''));
            if ($name === '') continue;
            if (! preg_match('#^https?://[^\s<>"]{4,400}$#', $thumb)) $thumb = '';
            if (preg_match('#^' . preg_quote(self::ACTOR_IMG, '#') . '([a-z0-9_-]+\.jpg)$#i', $thumb, $m)) {   // DMM's photo -> kept here
                $img = strtolower($m[1]);
                $dst = WRITEPATH . 'actors/' . $img;
                if (! is_file($dst)) {
                    [$st, $body] = self::get($thumb);
                    if ($st === 200 && str_starts_with((string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($body), 'image/')) {
                        if (! is_dir(dirname($dst))) mkdir(dirname($dst), 0775, true);
                        file_put_contents($dst, $body);
                    }
                }
                $thumb = is_file($dst) ? site_url('actorimg/' . $img) : '';
            }
            $actors[] = ['name' => $name, 'thumb' => $thumb];
        }
        $root = $doc->documentElement;
        foreach (iterator_to_array($root->childNodes) as $n) if ($n->nodeName === 'actor') $root->removeChild($n);
        foreach ($actors as $i => $a) {
            $el = $root->appendChild($doc->createElement('actor'));
            $el->appendChild($doc->createElement('name'))->appendChild($doc->createTextNode($a['name']));
            if ($a['thumb'] !== '') $el->appendChild($doc->createElement('thumb'))->appendChild($doc->createTextNode($a['thumb']));
            $el->appendChild($doc->createElement('order'))->appendChild($doc->createTextNode((string) $i));
        }
        $doc->encoding = 'UTF-8';
        if (@file_put_contents($nfo, $doc->saveXML()) === false) return $this->response->setStatusCode(500)->setJSON(['error' => 'NFO를 쓸 수 없습니다: ' . $nfo]);
        return $this->response->setJSON(['ok' => true, 'nfo' => $nfo, 'actors' => $actors]);
    }

    /** GET /actorimg/<name>.jpg - an actress photo kept by nfo(); no login (Plex fetches it) */
    public function actorimg(string $img)
    {
        $path = WRITEPATH . 'actors/' . $img;
        if (! preg_match('/^[a-z0-9_-]+\.jpg$/', $img) || ! is_file($path)) return $this->response->setStatusCode(404)->setBody('not found');
        return $this->response->setContentType('image/jpeg')->setHeader('Cache-Control', 'public, max-age=604800')->setBody((string) file_get_contents($path));
    }
}
