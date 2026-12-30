<?php

namespace App\Libraries;

class MediaSupport
{
    public const IMPORT_HOSTS = [
        'instagram.com', 'www.instagram.com',
        'facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.watch', 'fb.com',
        'x.com', 'twitter.com', 'www.x.com', 'www.twitter.com', 'mobile.twitter.com',
        'threads.net', 'www.threads.net', 'threads.com', 'www.threads.com',
        'youtube.com', 'www.youtube.com', 'youtu.be', 'm.youtube.com',
        'tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com',
    ];

    /** Can the browser <video> play the original as-is? */
    public static function browserPlayable(array $m): bool
    {
        if ($m['media_type'] !== 'video') return false;
        $containerOk = in_array($m['container'], ['mov', 'mp4', 'm4a', '3gp', '3g2', 'mj2', 'matroska', 'webm'], true);
        $codecOk     = in_array($m['vcodec'], ['h264', 'vp8', 'vp9', 'av1'], true);
        $audioOk     = empty($m['acodec']) || in_array($m['acodec'], ['aac', 'mp3', 'opus', 'vorbis', 'flac'], true);
        return $containerOk && $codecOk && $audioOk;
    }

    /**
     * Comparable identity of a post link, so the same post shared with different tracking
     * parameters or hosts (youtu.be / youtube.com, twitter.com / x.com, m.) still matches.
     */
    public static function urlKey(string $url): string
    {
        $u = parse_url(trim($url));
        if (! $u || empty($u['host'])) return strtolower(trim($url));
        $host = preg_replace('/^(www\.|m\.|mobile\.|vm\.|vt\.)/', '', strtolower($u['host']));
        $path = rtrim((string) ($u['path'] ?? ''), '/');
        parse_str((string) ($u['query'] ?? ''), $q);
        if ($host === 'youtu.be') return 'yt:' . ltrim($path, '/');
        if (str_ends_with($host, 'youtube.com')) {
            if (! empty($q['v'])) return 'yt:' . $q['v'];
            if (preg_match('#/(shorts|live|embed)/([\w-]+)#', $path, $m)) return 'yt:' . $m[2];
        }
        if (in_array($host, ['x.com', 'twitter.com'], true) && preg_match('#/status(?:es)?/(\d+)#', $path, $m)) return 'x:' . $m[1];
        if ($host === 'instagram.com' && preg_match('#/(?:p|reels?|tv)/([\w-]+)#', $path, $m)) return 'ig:' . $m[1];
        if (str_ends_with($host, 'tiktok.com') && preg_match('#/(?:video|photo)/(\d+)#', $path, $m)) return 'tt:' . $m[1];
        if (str_starts_with($host, 'threads.') && preg_match('#/post/([\w-]+)#', $path, $m)) return 'th:' . $m[1];
        if (str_contains($host, 'facebook.com') || $host === 'fb.watch') {
            foreach (['story_fbid', 'v', 'fbid'] as $k) if (! empty($q[$k])) return 'fb:' . $q[$k];
            if (preg_match('#/(?:reel|videos|posts)/([\w.-]+)$#', $path, $m)) return 'fb:' . $m[1];
            return 'fb:' . $host . $path;
        }
        return $host . $path;   // other sites: host + path, query dropped
    }

    /** "MP4 · H264" for a video, "" otherwise. */
    public static function formatLabel(array $m): string
    {
        if ($m['media_type'] !== 'video') return '';
        $ext = strtoupper(pathinfo((string) $m['filename'], PATHINFO_EXTENSION));
        return implode(' · ', array_unique(array_filter([$ext, strtoupper((string) $m['vcodec'])])));
    }

    /**
     * Why X would refuse this video ("AV1", "WEBM"), or null when it can be posted as is.
     * X takes MP4/MOV (and GIF); AV1 and VP9 streams are rejected even inside MP4.
     */
    public static function xUnsupported(array $m): ?string
    {
        if ($m['media_type'] !== 'video') return null;
        if (in_array($m['vcodec'], ['av1', 'vp9'], true)) return strtoupper((string) $m['vcodec']);
        $ext = strtolower(pathinfo((string) $m['filename'], PATHINFO_EXTENSION));
        return in_array($ext, ['mp4', 'mov', 'm4v', 'gif'], true) ? null : strtoupper($ext);
    }

    /** Should we build a lightweight proxy for editing? */
    public static function needsProxy(array $m): bool
    {
        if ($m['media_type'] !== 'video') return false;
        if (! self::browserPlayable($m)) return true;
        if ((int) $m['height'] > 1080 || (int) $m['width'] > 1920) return true;
        $dur = (float) $m['duration'];
        if ($dur > 0 && ((int) $m['size'] * 8 / $dur) > 12_000_000) return true; // > 12 Mbps
        return false;
    }

    /**
     * What each platform can actually do right now.
     *  full    - yt-dlp extractor works without credentials
     *  images  - no video extractor, but og:image scraping works
     *  login   - extractor exists but the site demands cookies
     *  none    - no extractor and the page is JS-only
     */
    public const PLATFORM_SUPPORT = [
        'youtube'   => ['label' => 'YouTube',   'level' => 'full'],
        'x'         => ['label' => 'X',         'level' => 'full'],
        'facebook'  => ['label' => 'Facebook',  'level' => 'full'],
        'instagram' => ['label' => 'Instagram', 'level' => 'login'],
        'threads'   => ['label' => 'Threads',   'level' => 'none'],
        'tiktok'    => ['label' => 'TikTok',    'level' => 'full'],
    ];

    /**
     * Netscape cookies.txt for a platform, placed on the server by the operator.
     * Never in git; see docs/deploy.html.
     */
    /**
     * yt-dlp with the platform's cookies. X: when x.com rejects the main account's cookies
     * ("Could not authenticate you" - logged out, or the file was exported from a logged-out tab),
     * the second X account's cookies (xprobe) are tried, since fetching media needs any login, not that one.
     */
    public static function ytdlpRun(array $args, string $platform, int $timeout, ?callable $onLine = null, int $idle = 0): array
    {
        $c = self::cookieFile($platform);
        $r = Ffmpeg::run($c && $platform !== 'youtube' ? [...$args, '--cookies', $c] : $args, $timeout, [], $onLine, $idle);
        // YouTube: signed in only for a video that asks for the age, so the account is not behind every download
        if ($platform === 'youtube' && $r['code'] !== 0 && str_contains($r['stderr'], 'confirm your age')) {
            if ($c) {
                $r = Ffmpeg::run([...$args, '--cookies', $c], $timeout, [], $onLine, $idle);
                if ($r['code'] !== 0) $r['stderr'] = "YouTube 로그인 쿠키로도 받지 못했습니다 (쿠키 만료 또는 성인인증 안 된 계정).\n" . $r['stderr'];
                else Cookies::clearFailure('youtube');
            } else $r['stderr'] = "연령 제한 영상입니다. 설정에서 성인인증된 계정의 YouTube 로그인 쿠키를 등록한 뒤 재시도하세요.\n" . $r['stderr'];
        }
        if ($platform === 'x' && $r['code'] !== 0 && str_contains($r['stderr'], 'Could not authenticate')
            && ($p = self::cookieFile('xprobe')) && $p !== $c) {
            $r = Ffmpeg::run([...$args, '--cookies', $p], $timeout);
            $r['fallback'] = 'xprobe';
            if ($r['code'] !== 0) $r['stderr'] = "X 로그인 쿠키가 거부되어 X 부계정 쿠키로 다시 시도했습니다.\n" . $r['stderr'];
        }
        // some public reels give yt-dlp an unparsable page when logged in but parse fine logged out
        if ($platform === 'facebook' && $c && $r['code'] !== 0 && str_contains($r['stderr'], 'Cannot parse data')) {
            $r = Ffmpeg::run($args, $timeout);
            $r['fallback'] = 'nocookie';
        }
        return $r;
    }

    public static function cookieFile(string $platform): ?string
    {
        if (! preg_match('/^[a-z]+$/', $platform)) return null;
        $p = ROOTPATH . 'secrets/cookies_' . $platform . '.txt';
        if (! is_readable($p) || filesize($p) === 0) return null;
        // yt-dlp writes its cookie jar back into the --cookies file after every run, which put
        // TikTok's browser-bound _waftokenid into the uploaded file and 403'd every later import.
        // Hand out a fresh working copy (minus the platform's dropped cookies) instead.
        $dir = WRITEPATH . 'cookies';
        if (! is_dir($dir) && ! @mkdir($dir, 0770, true)) return $p;
        $drop = \App\Libraries\Cookies::PLATFORMS[$platform]['drop'] ?? [];
        $raw  = (string) file_get_contents($p);
        if ($drop) {
            $raw = implode("\n", array_filter(preg_split('/\r\n|\n/', $raw),
                static fn ($l) => ! in_array(explode("\t", $l)[5] ?? '', $drop, true))) . "\n";
        }
        $copy = $dir . '/cookies_' . $platform . '.txt';
        if (@file_put_contents($copy, $raw) === false) return $p;
        @chmod($copy, 0660);
        return $copy;
    }

    /** Support level for a platform: full | login | none. Cookies raise a login-gated platform to full. */
    public static function supportLevel(string $platform): string
    {
        $level = (string) (self::PLATFORM_SUPPORT[$platform]['level'] ?? 'full');
        if ($level === 'login' && self::cookieFile($platform)) return 'full';
        return $level;
    }

    /** User-facing explanation when a platform cannot be imported. */
    public static function unsupportedReason(string $platform): ?string
    {
        $level = self::supportLevel($platform);
        return match ($level) {
            'none'  => 'Threads는 게시물 내용을 로그인 없이 내려주지 않아 자동 가져오기를 지원하지 않습니다. 영상을 직접 저장한 뒤 위 업로드 영역에 올려 주세요. 같은 게시물이 Instagram에도 올라와 있다면 Instagram 링크로 시도해 볼 수 있습니다.',
            'login' => 'Instagram은 현재 로그인 없이는 게시물을 내려주지 않습니다. 영상을 직접 저장한 뒤 업로드하거나, 공개 링크가 있는 다른 플랫폼 주소를 사용해 주세요.',
            default => null,
        };
    }

    /** Platform key from URL, or null when not allowed. */
    public static function platformOf(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($host === '' || ! in_array($scheme, ['http', 'https'], true) || ! in_array($host, self::IMPORT_HOSTS, true)) return null;
        if (str_contains($host, 'instagram')) return 'instagram';
        if (str_contains($host, 'facebook') || str_starts_with($host, 'fb.')) return 'facebook';
        if (str_contains($host, 'twitter') || $host === 'x.com' || $host === 'www.x.com') return 'x';
        if (str_contains($host, 'threads')) return 'threads';
        if (str_contains($host, 'youtu')) return 'youtube';
        if (str_contains($host, 'tiktok')) return 'tiktok';
        return null;
    }

    /** Host suffixes the image fetcher may download from (social CDNs). */
    public const IMAGE_HOSTS = [
        'cdninstagram.com', 'fbcdn.net', 'instagram.com', 'facebook.com',
        'twimg.com', 'twitter.com', 'x.com',
        'threads.net', 'threads.com',
        'ytimg.com', 'ggpht.com', 'googleusercontent.com', 'youtube.com',
        'tiktokcdn.com', 'tiktokcdn-us.com', 'tiktok.com', 'ibyteimg.com', 'byteimg.com',
    ];

    /** True when the URL is https, on an allowed CDN host, and not pointing at a private address. */
    /**
     * Width and height of remote images, read from the first bytes of each file so the
     * resource list can show a size before anything is downloaded. Keyed like $urls.
     */
    /**
     * The text to carry into a new post elsewhere: the post's own words only.
     * The account handle, the "3시간" header of a quoted post, our processing notes and
     * the comment section that the scraper swept up are all left out.
     */
    /** Text for a new X post: the title on top, then the post body (once, never twice). */
    public static function shareText(array $item): string
    {
        if (trim((string) ($item['x_text'] ?? '')) !== '') return trim((string) $item['x_text']);   // edited on the library page
        $body  = self::shareBody($item);
        $title = self::shareTitle($item);
        if ($title === '' || $body === '') return $body !== '' ? $body : $title;

        $flat = static fn (string $s) => mb_strtolower(preg_replace('/\s+/u', '', $s));
        $fb = $flat($body);
        // an imported title is "account - opening of the post": drop it when it only repeats the body
        $tail = preg_replace('/(\.{3}|…)$/u', '', trim(preg_split('/\s+-\s+/u', $title, 2)[1] ?? ''));
        foreach ([preg_replace('/(\.{3}|…)$/u', '', $title), $tail] as $t) {
            if ($t !== '' && str_contains($fb, $flat($t))) return $body;
        }
        if (str_contains($flat($title), $fb)) return $title;
        return $title . "\n\n" . $body;
    }

    /** The title without what MV Cut appended to it (format, edit or split suffixes) and without an @handle. */
    public static function shareTitle(array $item): string
    {
        $t = trim((string) ($item['title'] ?? ''));
        do {
            $before = $t;
            $t = preg_replace('/\s+-\s+(?:edit|(?:MP4|MOV|WEBM|MKV|GIF|JPG|JPEG|PNG|WEBP)(?:\s+\d+(?:p|px))?)$/iu', '', $t);
            $t = preg_replace('/\s+#\d+$/u', '', $t);
            $t = trim(preg_replace('/\s+-$/u', '', $t));
        } while ($t !== $before);
        $t = trim(preg_replace('/^@[A-Za-z0-9._]+\s*/u', '', $t));
        return in_array($t, ['동영상', '이미지', 'video', 'image'], true) ? '' : $t;
    }

    public static function shareBody(array $item): string
    {
        $body = trim((string) ($item['description'] ?? ''));
        $body = trim(preg_split('/\n*\[(?:적용한 처리|실패한 처리|처리 시간)\]/u', $body)[0]);
        $lines = preg_split('/\R/u', $body);

        $age = '/^\d[\d,.]*\s*(초|분|시간|일|주|개월|년)$/u';
        // The scraped text opens with the post header: the account (sometimes two, joined by
        // "및") and how long ago it was posted. Everything up to that "6일" line goes, as long
        // as those lines are short enough to be names rather than the post's own sentences.
        foreach (array_slice($lines, 0, 6) as $i => $l) {
            if (! preg_match($age, trim($l))) continue;
            $names = array_slice($lines, 0, $i);
            $short = array_filter($names, static fn ($n) => mb_strlen(trim($n)) <= 40);
            if (count($short) === count($names)) array_splice($lines, 0, $i + 1);
            break;
        }
        while ($lines !== [] && (trim($lines[0]) === '' || preg_match($age, trim($lines[0])))) array_shift($lines);

        $stop = '/^(번역 보기|답글 달기|더 보기|좋아요\s*[\d,]+개|답글\s*[\d,]+개\s*모두 보기)$/u';
        $keep = [];
        foreach ($lines as $l) {
            if (preg_match($stop, trim($l))) break;   // the comment section starts here
            $keep[] = $l;
        }
        $body = implode("\n", $keep);
        // links do not travel: t.co shorteners and source links only clutter the new post
        $body = preg_replace('~\b(?:https?://|www\.)\S+~iu', '', $body);
        $body = preg_replace('/[ \t]+/u', ' ', $body);
        $body = trim(preg_replace('/\n{3,}/u', "\n\n", implode("\n", array_map('rtrim', preg_split('/\R/u', $body)))));
        if ($body !== '') return $body;

        return '';   // an upload or an edit result has no post text: shareText() falls back to the title
    }

    public static function imageSizes(array $urls, int $timeout = 10): array
    {
        $urls = array_filter($urls, static fn ($u) => is_string($u) && self::imageUrlAllowed($u));
        if ($urls === [] || ! function_exists('curl_multi_init')) return [];

        $mh = curl_multi_init();
        $handles = [];
        foreach ($urls as $k => $u) {
            $ch = curl_init($u);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_RANGE          => '0-131071',   // the header is at the front of the file
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
                                          . '(KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$k] = $ch;
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 0.5);
        } while ($running && $status === CURLM_OK);

        $out = [];
        foreach ($handles as $k => $ch) {
            $body = (string) curl_multi_getcontent($ch);
            $size = $body !== '' ? @getimagesizefromstring($body) : false;
            if ($size && $size[0] > 0 && $size[1] > 0) $out[$k] = ['w' => (int) $size[0], 'h' => (int) $size[1]];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }

    public static function imageUrlAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) return false;
        $host = strtolower($parts['host']);
        $ok = false;
        foreach (self::IMAGE_HOSTS as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) { $ok = true; break; }
        }
        if (! $ok) return false;
        return self::hostIsPublic($host);
    }

    public static function hostIsPublic(string $host): bool
    {
        $ips = @gethostbynamel($host) ?: [];
        if ($ips === []) return false;
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        }
        return true;
    }

    /** Fetches a page and extracts og:image / twitter:image candidates. */
    public static function scrapeImages(string $url): array
    {
        $out = Ffmpeg::run(['curl', '-sL', '--max-redirs', '3', '--max-time', '25', '--compressed',
            '-A', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            '-H', 'Accept-Language: en-US,en;q=0.9', $url], 30);
        if ($out['code'] !== 0 || $out['stdout'] === '') return [];
        $html = $out['stdout'];
        $found = [];
        foreach (['og:image', 'og:image:secure_url', 'twitter:image', 'twitter:image:src'] as $prop) {
            if (preg_match_all('/<meta[^>]+(?:property|name)=["\']' . preg_quote($prop, '/') . '["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
                foreach ($m[1] as $u) $found[] = html_entity_decode($u, ENT_QUOTES | ENT_HTML5);
            }
            if (preg_match_all('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']' . preg_quote($prop, '/') . '["\']/i', $html, $m)) {
                foreach ($m[1] as $u) $found[] = html_entity_decode($u, ENT_QUOTES | ENT_HTML5);
            }
        }
        $urls = [];
        foreach (array_unique($found) as $u) {
            // a post whose media is hidden (X sensitive media) falls back to the author's avatar
            if (str_contains($u, '/profile_images/')) continue;
            if (self::imageUrlAllowed($u)) $urls[] = $u;
        }
        return array_slice($urls, 0, 20);
    }

    /** Social titles are often a whole caption; keep the first clause and a sane length. */
    /** 3200 -> "3.2천", 128811 -> "12.9만" (Korean compact) */
    /**
     * Curates the fields worth keeping out of a yt-dlp info dict.
     * Everything is optional: the extractors differ per platform.
     */
    public static function curateInfo(array $info): array
    {
        $pick = static function (array $keys) use ($info) {
            foreach ($keys as $k) {
                if (isset($info[$k]) && $info[$k] !== '' && $info[$k] !== []) return $info[$k];
            }
            return null;
        };
        $meta = [
            'channel'      => $pick(['channel', 'uploader']),
            'handle'       => $pick(['uploader_id']),
            'channel_url'  => $pick(['channel_url', 'uploader_url']),
            'subscribers'  => isset($info['channel_follower_count']) ? (int) $info['channel_follower_count'] : null,
            'categories'   => isset($info['categories']) && is_array($info['categories']) ? array_slice($info['categories'], 0, 6) : null,
            'tags'         => isset($info['tags']) && is_array($info['tags']) ? array_slice($info['tags'], 0, 30) : null,
            'language'     => $pick(['language']),
            'availability' => $pick(['availability']),
            'age_limit'    => isset($info['age_limit']) && $info['age_limit'] > 0 ? (int) $info['age_limit'] : null,
            'media_type'   => $pick(['media_type']),
            'live_status'  => $pick(['live_status']),
            'source_res'   => $pick(['resolution']),
            'source_fps'   => isset($info['fps']) ? (float) $info['fps'] : null,
            'format_note'  => $pick(['format_note']),
            'dynamic_range'=> $pick(['dynamic_range']),
            'thumbnail'    => $pick(['thumbnail']),
            'webpage_url'  => $pick(['webpage_url', 'original_url']),
            'timestamp'    => isset($info['timestamp']) ? (int) $info['timestamp'] : null,
            'extractor'    => $pick(['extractor_key', 'extractor']),
        ];
        // the avatar is not in the video info dict; ask the channel page (cached per channel)
        if (! empty($meta['channel_url'])) {
            $avatar = self::channelAvatar((string) $meta['channel_url'], (string) ($info['channel_id'] ?? $meta['channel_url']));
            if ($avatar) $meta['avatar'] = $avatar;
        }
        return array_filter($meta, static fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** Largest square channel thumbnail via yt-dlp, cached for a week. */
    public static function channelAvatar(string $channelUrl, string $cacheKey): ?string
    {
        $key = 'avatar_' . md5($cacheKey);
        $hit = cache($key);
        if ($hit !== null) return $hit ?: null;

        $found = '';
        $bin   = self::ytdlp();
        if ($bin) {
            $out = Ffmpeg::run([$bin, '-J', '--no-warnings', '--playlist-items', '0', '--socket-timeout', '15', $channelUrl], 60);
            $j   = trim($out['stdout']) !== '' ? json_decode($out['stdout'], true) : null;
            if (is_array($j)) {
                $best = null;
                foreach ($j['thumbnails'] ?? [] as $t) {
                    $url = (string) ($t['url'] ?? '');
                    if ($url === '' || ! self::imageUrlAllowed($url)) continue;
                    $id = (string) ($t['id'] ?? '');
                    $w  = (int) ($t['width'] ?? 0);
                    $h  = (int) ($t['height'] ?? 0);
                    if ($id === 'avatar_uncropped') { $best = $url; break; }
                    if ($w > 0 && $w === $h && (! $best || $w > 0)) $best = $url;
                }
                $found = (string) ($best ?? '');
            }
        }
        cache()->save($key, $found, 604800);
        return $found ?: null;
    }

    /** "1.7천" -> 1700, "1.2만" -> 12000, "35" -> 35. Returns null when it is not a count. */
    public static function parseCountKo(string $v): ?int
    {
        $v = trim(str_replace(',', '', $v));
        if (! preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*(천|만|억|K|M|B)?$/iu', $v, $m)) return null;
        $mul = match (strtoupper($m[2] ?? '')) {
            '천', 'K' => 1000,
            '만'      => 10000,
            '억'      => 100000000,
            'M'       => 1000000,
            'B'       => 1000000000,
            default   => 1,
        };
        return (int) round(((float) $m[1]) * $mul);
    }

    public static function countKo(int $n): string
    {
        if ($n < 1000) return number_format($n);
        $trim = static fn (float $v) => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
        if ($n < 10000) return $trim($n / 1000) . '천';
        if ($n < 100000000) return $trim($n / 10000) . '만';
        return $trim($n / 100000000) . '억';
    }

    /** yt-dlp upload_date "20260901" -> "2026년 9월 1일" */
    public static function uploadDateKo(?string $ymd): ?string
    {
        if (! $ymd || ! preg_match('/^(\d{4})(\d{2})(\d{2})$/', $ymd, $m)) return null;
        return sprintf('%d년 %d월 %d일', (int) $m[1], (int) $m[2], (int) $m[3]);
    }

    /** Escapes text, then turns URLs and #hashtags into links. Keeps line breaks. */
    public static function richText(string $text, string $platform = ''): string
    {
        $hashBase = match ($platform) {
            'youtube'  => 'https://www.youtube.com/hashtag/',
            'x'        => 'https://x.com/hashtag/',
            'instagram'=> 'https://www.instagram.com/explore/tags/',
            'threads'  => 'https://www.threads.com/search?q=%23',
            'facebook' => 'https://www.facebook.com/hashtag/',
            'tiktok'   => 'https://www.tiktok.com/tag/',
            default    => null,
        };
        $out = esc($text);
        $out = preg_replace_callback('~https?://[^\s<]+~u', static function ($m) {
            $url = rtrim($m[0], '.,)');
            $tail = substr($m[0], strlen($url));
            $label = mb_strlen($url) > 60 ? mb_substr($url, 0, 57) . '…' : $url;
            return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer nofollow">' . $label . '</a>' . $tail;
        }, $out);
        $out = preg_replace_callback('/(^|[\s(])#([\p{L}\p{N}_]{1,60})/u', static function ($m) use ($hashBase) {
            if (! $hashBase) return $m[1] . '<span class="tag">#' . $m[2] . '</span>';
            return $m[1] . '<a class="tag" href="' . $hashBase . rawurlencode($m[2]) . '" target="_blank" rel="noopener noreferrer nofollow">#' . $m[2] . '</a>';
        }, $out);
        return nl2br($out, false);
    }

    public static function size(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return number_format($bytes / 1024) . ' KB';
        if ($bytes < 1073741824) return number_format($bytes / 1048576, 1) . ' MB';
        return number_format($bytes / 1073741824, 2) . ' GB';
    }

    public static function tidyTitle(string $raw, string $fallback = 'imported'): string
    {
        $t = preg_replace('/\s+/u', ' ', trim($raw));
        foreach ([' | ', ' — ', ' · '] as $sep) {
            $pos = mb_strpos($t, $sep);
            if ($pos !== false && $pos >= 8) { $t = mb_substr($t, 0, $pos); break; }
        }
        $t = preg_replace('/\s*(https?:\/\/\S+)\s*/u', ' ', $t);
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        if (mb_strlen($t) > 90) {
            $cut = mb_substr($t, 0, 90);
            $sp  = mb_strrpos($cut, ' ');
            $t   = rtrim($sp > 40 ? mb_substr($cut, 0, $sp) : $cut) . '…';
        }
        return $t !== '' ? $t : $fallback;
    }

    public static function ytdlp(): ?string
    {
        foreach ([ROOTPATH . 'bin/yt-dlp', '/usr/local/bin/yt-dlp', '/usr/bin/yt-dlp'] as $p) {
            if (is_executable($p)) return $p;
        }
        return null;
    }

    /** True when the headless renderer is installed on this server. */
    public static function rendererReady(): bool
    {
        return is_file(ROOTPATH . 'bin/render_media.py') && is_dir(ROOTPATH . 'browsers');
    }

    /**
     * Renders a JavaScript-only post in headless Chromium and returns the media it exposes.
     * Returns null when the renderer is missing or produced no usable JSON.
     *
     * @return array{ok:bool,redirected:bool,post:?array,title:string,description:string,text:string,videos:string[],images:string[]}|null
     */
    public static function render(string $url, int $timeout = 40): ?array
    {
        if (! self::rendererReady()) return null;
        $env = [
            'PLAYWRIGHT_BROWSERS_PATH' => rtrim(ROOTPATH, '/') . '/browsers',
            'HOME'                     => rtrim(WRITEPATH, '/'),
            'LANG'                     => 'C.UTF-8',
        ];
        $args = ['python3', ROOTPATH . 'bin/render_media.py', $url, '--timeout', (string) $timeout];
        if ($c = self::cookieFile((string) self::platformOf($url))) array_push($args, '--cookies', $c);
        $r = Ffmpeg::run($args, $timeout + 25, $env);
        $j = json_decode(trim($r['stdout']), true);
        if (! is_array($j)) return null;
        $keep = static fn (array $list): array => array_values(array_filter(
            array_map('strval', $list),
            static fn (string $u) => self::imageUrlAllowed($u)
        ));
        $post = is_array($j['post'] ?? null) ? $j['post'] : null;
        return [
            'ok'          => (bool) ($j['ok'] ?? false),
            'redirected'  => ($j['error'] ?? '') === 'redirected',
            'post'        => $post,
            'title'       => (string) ($j['title'] ?? ''),
            'description' => (string) ($j['description'] ?? ''),
            'text'        => (string) ($j['text'] ?? ''),
            'videos'      => $keep((array) ($j['videos'] ?? [])),
            'images'      => $keep((array) ($j['images'] ?? [])),
            // video url -> separate audio track (DASH), muxed by the importer
            'audio'       => array_filter((array) ($j['audio'] ?? []), static fn ($a, $v) => is_string($a) && self::imageUrlAllowed($a), ARRAY_FILTER_USE_BOTH),
        ];
    }
}
