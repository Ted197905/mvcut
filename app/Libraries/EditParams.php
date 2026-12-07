<?php

namespace App\Libraries;

/**
 * Validates and normalizes editor parameters sent by the browser.
 *
 * {
 *   "keep":   [[start, end], ...]        seconds, sorted, non-overlapping (segments to keep)
 *   "transform": {"rotate":0|90|180|270, "flipH":bool, "flipV":bool}
 *             applied first, so every coordinate below is in the rotated frame
 *   "crop":   {"x":0,"y":0,"w":W,"h":H} | null   source pixels
 *   "masks":  [{"x","y","w","h","style":"black|blur|fill|ai"}]
 *             or {"style":"track","x","y","at"}   click point, tracked by SAM 2
 *   "speed":  1.0                        0.25 .. 4
 *   "enhance": {"sharpen":"off|low|mid|high", "denoise":bool}
 *   "smooth":  "off|x2|x4|slow"          RIFE frame generation
 *   "restore": {"mode":"off|ai|ai2x", "model":"general|anime"}   Real-ESRGAN detail restore
 *   "expand":  {"w":1.0,"h":1.0}           ProPainter outpainting, 1.0 .. 2.0
 *   "erase":   {"quality":"fast|normal|fine"}   how finely the repaint runs
 *   "facetrack": {"x","y","at","aspect":"9:16|4:5|1:1|16:9|src","zoom":1.0..3.0,
 *                 "smooth":0..100,"edge":"blur|black","anchor":"center|upper"} | null
 *             keeps the face clicked at (x, y, at) in the middle of a moving window
 *   "clips":  [{"m","s","e","tr":{"t":TRANSITION,"d":sec}}]   tr = transition from the clip before (overlap)
 *   "subtitles": [{"template","font","size","color","anchor","x","y",
 *                  "cues":[{"start","end","text"} | {"kind":"fx","fx":EFFECT,"start","end"}
 *                          | {"kind":"asset","a":id,"start","end","x","y","w","opacity","blend","track":{"pts","ox","oy"}}]}]
 *             up to 5 layers (text and effects share them; a higher layer is drawn over a lower one),
 *             times on the sequence clock
 *   "keepAudio": true
 *   "output": {"format":"mp4|webm|gif", "audio":"auto|aac|mp3|opus|none",
 *              "height": 0|1080|720|480, "quality":"high|medium"}
 * }
 */
class EditParams
{
    /** Subtitle designs the editor offers; see JobRunner::subtitleStyle(). */
    public const TEMPLATES = [
        'outline', 'plain', 'box', 'whitebox', 'highlight',
        'heavy', 'blackbox', 'grayline', 'glow', 'softglow',
        'yellowline', 'invert', 'softbox', 'drop', 'neon',
    ];

    /** Clip transitions (ffmpeg xfade names); see JobRunner::buildEditCommand(). */
    public const TRANSITIONS = [
        'fade' => '디졸브', 'fadeblack' => '블랙', 'fadewhite' => '화이트 플래시',
        'slideleft' => '왼쪽 밀기', 'slideright' => '오른쪽 밀기', 'slideup' => '위로 밀기', 'slidedown' => '아래로 밀기',
        'wipeleft' => '왼쪽 닦기', 'wiperight' => '오른쪽 닦기', 'circleopen' => '원형 열기', 'circleclose' => '원형 닫기',
        'zoomin' => '줌 인', 'hblur' => '블러', 'pixelize' => '픽셀',
    ];

    /** Effects a layer item can apply to the picture under it; see JobRunner::effectFilter(). */
    public const EFFECTS = [
        'shake' => '흔들림', 'zoomin' => '줌 인', 'zoomout' => '줌 아웃', 'pulse' => '비트 줌',
        'flash' => '화이트 플래시', 'blackin' => '블랙 인', 'blackout' => '블랙 아웃',
        'bw' => '흑백', 'sepia' => '빈티지', 'invert' => '반전', 'blur' => '블러',
        'glitch' => '글리치', 'vhs' => 'VHS', 'vignette' => '비네팅',
    ];

    public const MAX_LAYERS = 5;

    public const BLENDS = ['normal', 'screen', 'add'];   // how an asset is laid over the picture

    /** Anchors shared by the watermark and the subtitles. */
    private const ANCHORS = ['nw', 'n', 'ne', 'w', 'c', 'e', 'sw', 's', 'se'];

    /**
     * Validates a watermark the user wants kept for next time. It has no video to
     * belong to, so the size is stored as a fraction of the frame height and the
     * position as an anchor; both are turned back into pixels by the editor.
     */
    public static function watermarkPreset(array $in): ?array
    {
        $text = trim(preg_replace('/[\r\n\t]+/u', ' ', (string) ($in['text'] ?? '')));
        if ($text === '') return null;
        $font = (string) ($in['font'] ?? '');
        if (! \App\Libraries\Fonts::has($font)) $font = \App\Libraries\Fonts::default();

        return [
            'text'      => mb_substr($text, 0, 120),
            'font'      => $font,
            'sizeRatio' => round(max(0.005, min(0.5, (float) ($in['sizeRatio'] ?? 0.05))), 5),
            'color'     => self::color($in['color'] ?? '#ffffff'),
            'opacity'   => round(max(0.05, min(1.0, (float) ($in['opacity'] ?? 0.85))), 3),
            'anchor'    => in_array($in['anchor'] ?? 'se', ['nw', 'n', 'ne', 'w', 'c', 'e', 'sw', 's', 'se'], true)
                           ? $in['anchor'] : 'se',
            'style'     => in_array($in['style'] ?? 'shadow', ['none', 'shadow', 'outline', 'box'], true)
                           ? $in['style'] : 'shadow',
        ];
    }

    /** True when the job would run one of the GPU models (RIFE, Real-ESRGAN, ProPainter, SAM 2). */
    public static function usesAi(array $p): bool
    {
        if (($p['smooth'] ?? 'off') !== 'off') return true;
        if (($p['restore']['mode'] ?? 'off') !== 'off') return true;
        if (($p['expand']['w'] ?? 1) > 1 || ($p['expand']['h'] ?? 1) > 1) return true;
        foreach ($p['masks'] ?? [] as $m) {
            if (in_array($m['style'] ?? '', ['ai', 'track'], true)) return true;
        }
        return false;
    }

    /** One subtitle line's own look; only the keys the editor actually set are kept. */
    private static function cueStyle(array $in, int $W, int $H): array
    {
        $ov = [];
        if (isset($in['template']) && in_array($in['template'], self::TEMPLATES, true)) $ov['template'] = $in['template'];
        if (isset($in['font']) && \App\Libraries\Fonts::has((string) $in['font'])) $ov['font'] = (string) $in['font'];
        if (isset($in['size'])) {
            $size = (int) round((float) $in['size']);
            if ($size >= 8) $ov['size'] = min(400, $size);
        }
        if (isset($in['color'])) $ov['color'] = self::color($in['color']);
        if (isset($in['anchor']) && in_array($in['anchor'], self::ANCHORS, true)) $ov['anchor'] = $in['anchor'];
        if (isset($in['x'])) $ov['x'] = max(0, min($W, (int) round((float) $in['x'])));
        if (isset($in['y'])) $ov['y'] = max(0, min($H, (int) round((float) $in['y'])));
        return $ov;
    }

    public static function normalize(array $in, array $media, array $pool = []): array
    {
        $dur = (float) $media['duration'];
        $W   = (int) $media['width'];
        $H   = (int) $media['height'];
        if ($dur <= 0 || $W <= 0 || $H <= 0) {
            throw new \InvalidArgumentException('원본 메타데이터가 없어 편집할 수 없습니다.');
        }

        // clips: the editor's top track - pieces of this video and of others from the library ($pool: id => media
        // row), in play order. The sequence they make is the clock of everything below (subtitle cues, track points),
        // so `keep` becomes the whole of it and the cut-and-join step of the encode reads `clips` instead.
        $clips = null;
        if (! empty($in['clips']) && is_array($in['clips'])) {
            $clips = [];
            foreach ($in['clips'] as $c) {
                $mid = (int) ($c['m'] ?? 0);
                $row = $mid === (int) $media['id'] ? $media : ($pool[$mid] ?? null);
                if (! $row) throw new \InvalidArgumentException('끼워 넣은 영상을 라이브러리에서 찾을 수 없습니다 (#' . $mid . ').');
                $md = (float) $row['duration'];
                $s  = max(0.0, min($md, (float) ($c['s'] ?? 0)));
                $e  = max(0.0, min($md, (float) ($c['e'] ?? 0)));
                if ($e - $s < 0.04) continue;
                $clip = ['m' => $mid, 's' => round($s, 3), 'e' => round($e, 3)];
                $tr = $c['tr'] ?? null;
                if (is_array($tr) && isset(self::TRANSITIONS[$tr['t'] ?? ''])) {
                    $clip['tr'] = ['t' => $tr['t'], 'd' => (float) ($tr['d'] ?? 0.5)];
                }
                $clips[] = $clip;
            }
            if ($clips === []) throw new \InvalidArgumentException('남길 구간이 없습니다.');
            if (count($clips) > 300) throw new \InvalidArgumentException('클립이 너무 많습니다 (300개까지).');
            // a transition overlaps the two clips by d: at most half of either, never on the first clip
            // (the editor's reflow() uses the same rule, so both clocks agree)
            $dur = 0.0;
            foreach ($clips as $i => &$c) {
                $len = $c['e'] - $c['s'];
                if (isset($c['tr'])) {
                    $prev = $i > 0 ? $clips[$i - 1]['e'] - $clips[$i - 1]['s'] : 0.0;
                    $d = round(min(max(0.1, min(2.0, $c['tr']['d'])), 0.5 * min($len, $prev)), 3);
                    if ($i === 0 || $d < 0.05) unset($c['tr']);
                    else { $c['tr']['d'] = $d; $dur -= $d; }
                }
                $dur += $len;
            }
            unset($c);
            $dur = round($dur, 3);
            $in['keep'] = [[0, $dur]];
        }

        // keep segments
        $keep = [];
        foreach ((array) ($in['keep'] ?? [[0, $dur]]) as $seg) {
            if (! is_array($seg) || count($seg) < 2) continue;
            $s = max(0.0, min($dur, (float) $seg[0]));
            $e = max(0.0, min($dur, (float) $seg[1]));
            if ($e - $s >= 0.04) $keep[] = [round($s, 3), round($e, 3)];
        }
        usort($keep, static fn ($a, $b) => $a[0] <=> $b[0]);
        for ($i = 1; $i < count($keep); $i++) {
            if ($keep[$i][0] < $keep[$i - 1][1]) throw new \InvalidArgumentException('구간이 겹칩니다.');
        }
        if ($keep === []) throw new \InvalidArgumentException('남길 구간이 없습니다.');

        // rotation and flips come first in the pipeline, so everything below - crop, masks,
        // watermark, subtitles - is measured on the rotated frame the editor shows
        $rot = (int) ($in['transform']['rotate'] ?? 0);
        if ($rot < 0) $rot += 360;
        if (! in_array($rot, [0, 90, 180, 270], true)) $rot = 0;
        $transform = ['rotate' => $rot,
                      'flipH'  => (bool) ($in['transform']['flipH'] ?? false),
                      'flipV'  => (bool) ($in['transform']['flipV'] ?? false)];
        if ($rot === 90 || $rot === 270) [$W, $H] = [$H, $W];

        // crop
        $crop = null;
        if (! empty($in['crop']) && is_array($in['crop'])) {
            $crop = self::rect($in['crop'], $W, $H);
            if ($crop['x'] === 0 && $crop['y'] === 0 && $crop['w'] === $W && $crop['h'] === $H) $crop = null;
        }

        // masks
        $masks = [];
        foreach ((array) ($in['masks'] ?? []) as $m) {
            if (! is_array($m)) continue;
            if (($m['style'] ?? '') === 'track') {
                $masks[] = [
                    'style' => 'track',
                    'x'     => max(0, min($W, (int) round((float) ($m['x'] ?? 0)))),
                    'y'     => max(0, min($H, (int) round((float) ($m['y'] ?? 0)))),
                    'at'    => max(0.0, min($dur, round((float) ($m['at'] ?? 0), 3))),
                ];
                continue;
            }
            $r = self::rect($m, $W, $H);
            $style = (string) ($m['style'] ?? 'black');
            $r['style'] = in_array($style, ['black', 'blur', 'fill', 'ai'], true) ? $style : 'black';
            $masks[] = $r;
        }

        // watermark
        $wm = null;
        if (! empty($in['watermark']) && is_array($in['watermark']) && trim((string) ($in['watermark']['text'] ?? '')) !== '') {
            $w = $in['watermark'];
            $font = (string) ($w['font'] ?? '');
            if (! \App\Libraries\Fonts::has($font)) $font = \App\Libraries\Fonts::default();
            $box = $crop ?: ['x' => 0, 'y' => 0, 'w' => $W, 'h' => $H];
            $size = (int) round((float) ($w['size'] ?? 0));
            if ($size < 8) $size = max(16, (int) round($box['h'] * 0.06));
            $size = max(8, min(400, $size));
            $wm = [
                'text'    => mb_substr(preg_replace('/[\r\n\t]+/u', ' ', (string) $w['text']), 0, 120),
                'font'    => $font,
                'size'    => $size,
                'color'   => self::color($w['color'] ?? '#ffffff'),
                'opacity' => max(0.05, min(1.0, (float) ($w['opacity'] ?? 0.85))),
                'x'       => max(0, min($box['w'], (int) round((float) ($w['x'] ?? 0)))),
                'y'       => max(0, min($box['h'], (int) round((float) ($w['y'] ?? 0)))),
                'anchor'  => in_array($w['anchor'] ?? 'nw', ['nw', 'n', 'ne', 'w', 'c', 'e', 'sw', 's', 'se'], true) ? $w['anchor'] : 'nw',
                'style'   => in_array($w['style'] ?? 'shadow', ['none', 'shadow', 'outline', 'box'], true) ? $w['style'] : 'shadow',
            ];
        }

        // enhance: compression cleanup + contrast adaptive sharpening
        $sharpen = (string) ($in['enhance']['sharpen'] ?? 'off');
        if (! in_array($sharpen, ['off', 'low', 'mid', 'high'], true)) $sharpen = 'off';
        $enhance = ['sharpen' => $sharpen, 'denoise' => (bool) ($in['enhance']['denoise'] ?? ($sharpen !== 'off'))];

        $rMode = (string) ($in['restore']['mode'] ?? 'off');
        if (! in_array($rMode, ['off', 'ai', 'ai2x'], true)) $rMode = 'off';
        $rModel = ($in['restore']['model'] ?? 'general') === 'anime' ? 'anime' : 'general';
        $restore = ['mode' => $rMode, 'model' => $rModel];

        $eq = (string) ($in['erase']['quality'] ?? 'normal');
        if (! in_array($eq, ['fast', 'normal', 'fine'], true)) $eq = 'normal';
        $erase = ['quality' => $eq];

        $face = null;
        if (! empty($in['facetrack']) && is_array($in['facetrack']) && isset($in['facetrack']['x'], $in['facetrack']['y'])) {
            $f = $in['facetrack'];
            $face = [
                'x'      => max(0, min($W, (int) round((float) $f['x']))),
                'y'      => max(0, min($H, (int) round((float) $f['y']))),
                'at'     => max(0.0, min($dur, round((float) ($f['at'] ?? 0), 3))),
                'aspect' => in_array($f['aspect'] ?? '', ['9:16', '4:5', '1:1', '16:9', 'src'], true) ? $f['aspect'] : '9:16',
                'zoom'   => round(max(1.0, min(3.0, (float) ($f['zoom'] ?? 1.5))), 2),
                'smooth' => max(0, min(100, (int) ($f['smooth'] ?? 0))),
                'edge'   => ($f['edge'] ?? 'blur') === 'black' ? 'black' : 'blur',   // older 'clamp' -> blur
                'anchor' => ($f['anchor'] ?? '') === 'upper' ? 'upper' : 'center',
            ];
        }

        $ew = round(max(1.0, min(2.0, (float) ($in['expand']['w'] ?? 1))), 2);
        $eh = round(max(1.0, min(2.0, (float) ($in['expand']['h'] ?? 1))), 2);
        $expand = ['w' => $ew, 'h' => $eh];

        // layers: at most five, each a list of timed items - styled text, or an effect on the picture under it
        $subs = [];
        $assets = null;   // the user's asset library, read when a layer first uses one
        foreach (array_slice((array) ($in['subtitles'] ?? []), 0, self::MAX_LAYERS) as $layer) {
            if (! is_array($layer)) continue;
            $cues = [];
            foreach (array_slice((array) ($layer['cues'] ?? []), 0, 200) as $c) {
                if (($c['kind'] ?? '') === 'fx') {
                    $fx = (string) ($c['fx'] ?? '');
                    if (! isset(self::EFFECTS[$fx])) continue;
                    $cs = max(0.0, min($dur, (float) ($c['start'] ?? 0)));
                    $ce = max(0.0, min($dur, (float) ($c['end'] ?? 0)));
                    if ($ce - $cs >= 0.05) $cues[] = ['kind' => 'fx', 'fx' => $fx, 'start' => round($cs, 3), 'end' => round($ce, 3)];
                    continue;
                }
                // an asset from the user's library laid over the picture: centre x/y and width in frame px (like text,
                // measured on the cropped frame). track: the spot it follows - pts [dt from the item's start, x, y] on
                // the uncropped frame - and where the asset's centre sits from that spot (ox, oy)
                if (($c['kind'] ?? '') === 'asset') {
                    $assets ??= (new \App\Models\AssetModel())->mine((int) ($media['user_id'] ?? 0));
                    $aid = (int) ($c['a'] ?? 0);
                    $cs = max(0.0, min($dur, (float) ($c['start'] ?? 0)));
                    $ce = max(0.0, min($dur, (float) ($c['end'] ?? 0)));
                    if (! isset($assets[$aid]) || $ce - $cs < 0.05) continue;
                    $big = 4 * max($W, $H);
                    $px  = static fn ($v, $d) => (int) round(max(-$big, min($big, (float) ($v ?? $d))));
                    $cue = ['kind' => 'asset', 'a' => $aid, 'start' => round($cs, 3), 'end' => round($ce, 3),
                            'x' => $px($c['x'] ?? null, $W / 2), 'y' => $px($c['y'] ?? null, $H / 2),
                            'w' => max(8, min($big, (int) round((float) ($c['w'] ?? $W / 4)))),
                            'opacity' => round(max(0.05, min(1.0, (float) ($c['opacity'] ?? 1))), 2),
                            'blend' => in_array($c['blend'] ?? '', self::BLENDS, true) ? $c['blend'] : 'normal'];
                    if (! empty($c['track']['pts']) && is_array($c['track']['pts'])) {
                        $pts = [];
                        foreach (array_slice($c['track']['pts'], 0, 4000) as $q) {
                            if (is_array($q) && count($q) >= 3) $pts[] = [round((float) $q[0], 3), $px($q[1], 0), $px($q[2], 0)];
                        }
                        if (count($pts) >= 2) $cue['track'] = ['pts' => $pts, 'ox' => $px($c['track']['ox'] ?? 0, 0), 'oy' => $px($c['track']['oy'] ?? 0, 0)];
                    }
                    $cues[] = $cue;
                    continue;
                }
                $text = trim(preg_replace('/[\r\t]+/u', ' ', (string) ($c['text'] ?? '')));
                if ($text === '') continue;
                $cs = max(0.0, min($dur, (float) ($c['start'] ?? 0)));
                $ce = max(0.0, min($dur, (float) ($c['end'] ?? 0)));
                if ($ce - $cs < 0.05) continue;
                $cue = ['start' => round($cs, 3), 'end' => round($ce, 3),
                        'text' => mb_substr($text, 0, 200)];
                // the original-language line an auto subtitle was translated from (shown, never rendered)
                $srcText = trim(preg_replace('/[\r\t]+/u', ' ', (string) ($c['src'] ?? '')));
                if ($srcText !== '') $cue['src'] = mb_substr($srcText, 0, 200);
                // a single line may override the layer's look
                $ov = self::cueStyle((array) ($c['style'] ?? []), $W, $H);
                if ($ov !== []) $cue['style'] = $ov;
                $cues[] = $cue;
            }
            if ($cues === []) continue;
            usort($cues, static fn ($a, $b) => $a['start'] <=> $b['start']);

            $font = (string) ($layer['font'] ?? '');
            if (! \App\Libraries\Fonts::has($font)) $font = \App\Libraries\Fonts::default();
            $size = (int) round((float) ($layer['size'] ?? 0));
            if ($size < 8) $size = max(20, (int) round($H * 0.045));
            $subs[] = [
                'template' => in_array($layer['template'] ?? 'outline',
                                       self::TEMPLATES, true)
                              ? $layer['template'] : 'outline',
                'font'   => $font,
                'size'   => max(8, min(400, $size)),
                'color'  => self::color($layer['color'] ?? '#ffffff'),
                'anchor' => in_array($layer['anchor'] ?? 's', self::ANCHORS, true) ? $layer['anchor'] : 's',
                'x'      => max(0, min($W, (int) round((float) ($layer['x'] ?? $W / 2)))),
                'y'      => max(0, min($H, (int) round((float) ($layer['y'] ?? $H * 0.85)))),
                'cues'   => $cues,
            ];
        }

        $smooth = (string) ($in['smooth'] ?? 'off');
        if (! in_array($smooth, ['off', 'x2', 'x4', 'slow'], true)) $smooth = 'off';

        $speed = (float) ($in['speed'] ?? 1);
        if ($speed < 0.25 || $speed > 4) throw new \InvalidArgumentException('속도는 0.25x~4x 사이여야 합니다.');

        $fmt = $in['output']['format'] ?? 'mp4';
        if (! in_array($fmt, ['mp4', 'webm', 'gif'], true)) $fmt = 'mp4';
        $height = (int) ($in['output']['height'] ?? 0);
        if (! in_array($height, [0, 1080, 720, 480, 360], true)) $height = 0;
        $quality = ($in['output']['quality'] ?? 'high') === 'medium' ? 'medium' : 'high';

        // audio is picked apart from the video format; the container limits what fits in it
        $audio = (string) ($in['output']['audio'] ?? 'auto');
        if (! in_array($audio, ['auto', 'aac', 'mp3', 'opus', 'none'], true)) $audio = 'auto';
        if (isset($in['keepAudio']) && ! $in['keepAudio']) $audio = 'none';   // older payloads
        $bgm = (int) ($in['output']['bgm'] ?? 0);
        if ($bgm > 0 && ! (new \App\Models\BgmModel())->find($bgm)) $bgm = 0;
        if ($bgm > 0 && $audio === 'none') $audio = 'auto';   // a chosen track means sound is wanted
        $audio = match ($fmt) {
            'gif'  => 'none',
            'webm' => in_array($audio, ['auto', 'opus', 'none'], true) ? $audio : 'auto',
            default => $audio === 'opus' ? 'auto' : $audio,
        };

        return [
            'clips'     => $clips,
            'keep'      => $keep,
            'transform' => $transform,
            'crop'      => $crop,
            'masks'     => $masks,
            'watermark' => $wm,
            'enhance'   => $enhance,
            'smooth'    => $smooth,
            'restore'   => $restore,
            'expand'    => $expand,
            'erase'     => $erase,
            'facetrack' => $face,
            'subtitles' => $subs,
            'speed'     => round($speed, 3),
            'keepAudio' => $audio !== 'none',
            'output'    => ['format' => $fmt, 'audio' => $audio, 'height' => $height, 'quality' => $quality, 'bgm' => $audio === 'none' ? 0 : $bgm],
        ];
    }

    private static function color(string $c): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : '#ffffff';
    }

    private static function rect(array $r, int $W, int $H): array
    {
        $x = (int) round((float) ($r['x'] ?? 0));
        $y = (int) round((float) ($r['y'] ?? 0));
        $w = (int) round((float) ($r['w'] ?? $W));
        $h = (int) round((float) ($r['h'] ?? $H));
        $x = max(0, min($W - 2, $x));
        $y = max(0, min($H - 2, $y));
        $w = max(2, min($W - $x, $w));
        $h = max(2, min($H - $y, $h));
        // even dimensions for yuv420p encoders
        $w -= $w % 2; $h -= $h % 2; $x -= $x % 2; $y -= $y % 2;
        return ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }

    /**
     * Plain-language list of what was applied, stored as the result's description so the
     * library shows how a file was made without reading the parameter JSON.
     */
    public static function summary(array $p, array $src): string
    {
        $fmtTime = static function (float $t): string {
            $m = (int) floor($t / 60); $sec = $t - $m * 60;
            return $m > 0 ? sprintf('%d:%05.2f', $m, $sec) : sprintf('%.2f초', $sec);
        };
        $lines = [];

        if (! empty($p['clips'])) {
            $others = count(array_unique(array_filter(array_column($p['clips'], 'm'), static fn ($m) => (int) $m !== (int) $src['id'])));
            $total  = array_sum(array_map(static fn ($c) => $c['e'] - $c['s'] - ($c['tr']['d'] ?? 0), $p['clips']));   // transitions overlap
            $one    = count($p['clips']) === 1 && ! $others && $p['clips'][0]['s'] <= 0.05 && abs($p['clips'][0]['e'] - (float) $src['duration']) <= 0.05;
            if (! $one) $lines[] = '클립: ' . count($p['clips']) . '개' . ($others ? ' (다른 영상 ' . $others . '개 포함)' : '') . ' · 합계 ' . $fmtTime($total);
            $trs = array_values(array_filter(array_map(static fn ($c) => $c['tr']['t'] ?? null, $p['clips'])));
            if ($trs) $lines[] = '전환 효과: ' . count($trs) . '곳 · ' . implode(', ', array_unique(array_map(static fn ($t) => self::TRANSITIONS[$t], $trs)));
            $p['keep'] = [[0, (float) $src['duration']]];   // nothing more to say about ranges
        }
        $n = count($p['keep']);
        $kept = array_sum(array_map(static fn ($seg) => $seg[1] - $seg[0], $p['keep']));
        $whole = $n === 1 && $p['keep'][0][0] <= 0.05 && abs($p['keep'][0][1] - (float) $src['duration']) <= 0.05;
        if (! $whole) {
            $parts = array_map(static fn ($seg) => $fmtTime($seg[0]) . ' ~ ' . $fmtTime($seg[1]), $p['keep']);
            $lines[] = '구간: ' . $n . '개 남김 (' . implode(', ', array_slice($parts, 0, 4))
                     . ($n > 4 ? ' 외 ' . ($n - 4) . '개' : '') . ') · 합계 ' . $fmtTime($kept);
        }

        if ($p['crop']) {
            $c = $p['crop'];
            $lines[] = '화면 자르기: ' . $c['w'] . '×' . $c['h'] . ' (원본 ' . $src['width'] . '×' . $src['height']
                     . ' 중 ' . $c['x'] . ',' . $c['y'] . ' 위치)';
        }

        $byStyle = [];
        foreach ($p['masks'] as $m) {
            $label = match ($m['style']) {
                'blur' => '블러', 'fill' => '배경 채우기', 'ai' => 'AI 지우기',
                'track' => '대상 추적 지우기', default => '검정',
            };
            $byStyle[$label] = ($byStyle[$label] ?? 0) + 1;
        }
        if ($byStyle) {
            $parts = [];
            foreach ($byStyle as $label => $cnt) $parts[] = $label . ' ' . $cnt . '개';
            $ai = isset($byStyle['AI 지우기']) || isset($byStyle['대상 추적 지우기']);
            $q  = $p['erase']['quality'] ?? 'normal';
            $lines[] = '가리기: ' . implode(', ', $parts)
                     . ($ai ? ' · 정밀도 ' . match ($q) { 'fast' => '빠르게', 'fine' => '정밀', default => '보통' } : '');
        }

        $t = $p['transform'] ?? [];
        if (! empty($t['rotate']) || ! empty($t['flipH']) || ! empty($t['flipV'])) {
            $bits = [];
            if (! empty($t['rotate'])) $bits[] = match ((int) $t['rotate']) {
                90 => '시계 90도', 180 => '180도', 270 => '반시계 90도', default => '',
            };
            if (! empty($t['flipH'])) $bits[] = '좌우 반전';
            if (! empty($t['flipV'])) $bits[] = '상하 반전';
            $lines[] = '회전: ' . implode(' · ', array_filter($bits));
        }

        if (! empty($p['watermark'])) {
            $w = $p['watermark'];
            $font = \App\Libraries\Fonts::label($w['font']);
            $lines[] = '워터마크: "' . $w['text'] . '" · ' . $font . ' ' . $w['size'] . 'px · '
                     . $w['color'] . ' · 불투명도 ' . (int) round($w['opacity'] * 100) . '%';
        }

        foreach ($p['subtitles'] ?? [] as $i => $sub) {
            $tpl = match ($sub['template']) {
                'plain' => '기본', 'box' => '반투명 박스', 'whitebox' => '흰 박스',
                'highlight' => '노란 강조', 'heavy' => '굵은 외곽선', 'blackbox' => '검정 박스',
                'grayline' => '회색 외곽선', 'glow' => '외곽선 + 번짐', 'softglow' => '번짐',
                'yellowline' => '노랑 굵은 외곽선', 'invert' => '검정 글자 + 흰 외곽선',
                'softbox' => '흰 반투명 박스', 'drop' => '큰 그림자', 'neon' => '네온',
                default => '외곽선',
            };
            $own = count(array_filter($sub['cues'], static fn ($c) => ! empty($c['style'])));
            $fx = array_values(array_filter($sub['cues'], static fn ($c) => ($c['kind'] ?? '') === 'fx'));
            $as = count(array_filter($sub['cues'], static fn ($c) => ($c['kind'] ?? '') === 'asset'));
            $texts = count($sub['cues']) - count($fx) - $as;
            $parts = [];
            if ($texts) $parts[] = '텍스트 ' . $texts . '개 · ' . $tpl . ' · '
                     . \App\Libraries\Fonts::label($sub['font']) . ' ' . $sub['size'] . 'px · ' . $sub['color']
                     . ($own ? ' · 개별 스타일 ' . $own . '개' : '');
            if ($fx) $parts[] = '효과 ' . implode(', ', array_unique(array_map(static fn ($c) => self::EFFECTS[$c['fx']], $fx)));
            if ($as) $parts[] = '에셋 ' . $as . '개';
            $lines[] = '레이어 ' . ($i + 1) . ': ' . implode(' · ', $parts);
        }

        if ($p['speed'] != 1.0) {
            $lines[] = '속도: ' . rtrim(rtrim(number_format($p['speed'], 2), '0'), '.') . '배'
                     . ($p['speed'] < 1 ? ' (슬로우)' : '') . ' · ' . ($p['keepAudio'] ? '오디오 유지' : '무음');
        }

        $sharpen = $p['enhance']['sharpen'] ?? 'off';
        if ($sharpen !== 'off') {
            $lines[] = '화질: ' . match ($sharpen) { 'low' => '약하게', 'high' => '강하게', default => '보통' }
                     . ' 선명화' . (! empty($p['enhance']['denoise']) ? ' · 압축 노이즈 정리' : '');
        }

        $mode = $p['restore']['mode'] ?? 'off';
        if ($mode !== 'off') {
            $lines[] = 'AI 복원: ' . ($mode === 'ai2x' ? '2배 확대' : '디테일 복원')
                     . ' · ' . (($p['restore']['model'] ?? 'general') === 'anime' ? '애니메이션 모델' : '실사 모델');
        }

        $smooth = $p['smooth'] ?? 'off';
        if ($smooth !== 'off') {
            $lines[] = '프레임 생성: ' . match ($smooth) {
                'x2' => '2배 (부드럽게)', 'x4' => '4배 (부드럽게)', default => '슬로우 보정',
            };
        }

        if (! empty($p['facetrack'])) {
            $f = $p['facetrack'];
            $lines[] = '얼굴 추적: ' . ($f['aspect'] === 'src' ? '원본 비율' : $f['aspect'])
                     . ' · ' . rtrim(rtrim(number_format($f['zoom'], 2), '0'), '.') . '배 확대'
                     . ' · 얼굴 ' . (($f['anchor'] ?? 'center') === 'upper' ? '위쪽' : '가운데')
                     . ($f['smooth'] > 0 ? ' · 부드러움 ' . $f['smooth'] : ' · 고정')
                     . ($f['edge'] === 'black' ? ' · 바깥 검정' : ' · 바깥 블러 배경');
        }

        $ex = $p['expand'] ?? ['w' => 1, 'h' => 1];
        if ($ex['w'] > 1 || $ex['h'] > 1) {
            $lines[] = '프레임 확장: 가로 ' . rtrim(rtrim(number_format($ex['w'], 2), '0'), '.') . '배 · 세로 '
                     . rtrim(rtrim(number_format($ex['h'], 2), '0'), '.') . '배 (바깥 영역 AI 생성)';
        }

        $o = $p['output'];
        $lines[] = '출력: ' . strtoupper($o['format'])
                 . ' · ' . ($o['height'] > 0 ? $o['height'] . 'p' : '원본 해상도')
                 . ' · ' . ($o['quality'] === 'medium' ? '작은 용량' : '높은 품질');
        if (! empty($o['bgm'])) {
            $track = (new \App\Models\BgmModel())->find((int) $o['bgm']);
            $lines[] = '배경음: ' . ($track['name'] ?? ('#' . (int) $o['bgm'])) . ' (원본 소리 제외, 정상 속도)';
        }

        return "[적용한 처리]\n" . implode("\n", $lines);
    }

    /** Total output duration in seconds. */
    public static function outputDuration(array $p): float
    {
        $t = 0.0;
        foreach ($p['keep'] as [$s, $e]) $t += $e - $s;
        return $t / $p['speed'];
    }
}
