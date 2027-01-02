<?php

namespace App\Libraries;

use App\Libraries\MediaIntake;
use App\Libraries\MediaSupport;
use App\Models\JobModel;
use App\Models\MediaModel;

/** Executes one job row. Currently: type=edit. */
class JobRunner
{
    private JobModel $jobs;
    private MediaModel $media;

    public function __construct()
    {
        $this->jobs  = new JobModel();
        $this->media = new MediaModel();
    }

    /** Atomically claim the oldest queued job. Returns the row or null. */
    public function claim(): ?array
    {
        $db = $this->jobs->db;
        $db->query("UPDATE jobs SET id = LAST_INSERT_ID(id), status = 'running', started_at = NOW(), updated_at = NOW() WHERE status = 'queued' ORDER BY id ASC LIMIT 1");
        if ($db->affectedRows() < 1) {
            return null;
        }
        $id = (int) $db->query('SELECT LAST_INSERT_ID() AS id')->getRow()->id;
        return $this->jobs->find($id);
    }

    /** True once the user pressed 중단 on this job (Jobs::cancel sets status 'cancelled'). */
    private function cancelled(int $id): bool
    {
        $row = $this->jobs->db->table('jobs')->select('status')->where('id', $id)->get()->getRowArray();
        return ($row['status'] ?? '') === 'cancelled';
    }

    public function run(array $job, ?callable $log = null): void
    {
        $log ??= static function (string $m): void {};
        Ffmpeg::$abort = fn () => $this->cancelled((int) $job['id']);
        try {
            $result = match ($job['type']) {
                'edit'    => $this->runEdit($job, $log),
                'convert' => $this->runConvert($job, $log),
                'proxy'   => $this->runProxy($job, $log),
                'import'  => $this->xReady($job, $this->runImport($job, $log), $log),
                'autosub' => $this->runAutosub($job, $log),
                default   => throw new \RuntimeException('unknown job type ' . $job['type']),
            };
            if ($this->cancelled((int) $job['id'])) throw new \RuntimeException('cancelled');
            $this->jobs->update($job['id'], ['status' => 'done', 'progress' => 100, 'result_media_id' => $result, 'finished_at' => date('Y-m-d H:i:s')]);
            $log("job {$job['id']} done -> media {$result}");
        } catch (\Throwable $e) {
            if ($this->cancelled((int) $job['id'])) {
                // a cancelled job ends as a failed one, so the queue offers 재시도 / 삭제 for it
                $this->jobs->update($job['id'], ['status' => 'failed', 'error' => '사용자가 중단했습니다', 'finished_at' => date('Y-m-d H:i:s')]);
                $log("job {$job['id']} cancelled");
            } else {
                $this->jobs->update($job['id'], ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => date('Y-m-d H:i:s')]);
                $log("job {$job['id']} FAILED: " . $e->getMessage());
            }
        }
        Ffmpeg::$abort = null;
    }

    private function runEdit(array $job, callable $log): int
    {
        $src = $this->media->find($job['media_id']);
        if (! $src) throw new \RuntimeException('source media missing');
        $raw = json_decode($job['params'], true) ?: [];
        $p = EditParams::normalize($raw, $src, $this->media->clipPool($raw, $src));
        return $this->encode($job, $src, $p, 'edit', ' - edit', json_encode($p, JSON_UNESCAPED_UNICODE), $log);
    }

    /**
     * Auto subtitles: speech (or burned-in captions) of the source video -> Korean cues,
     * written to <media dir>/autosub.json for the editor to pick up. The media is not changed.
     */
    private function runAutosub(array $job, callable $log): int
    {
        $src = $this->media->find($job['media_id']);
        if (! $src) throw new \RuntimeException('source media missing');
        $py = Ffmpeg::python();
        $whisper = glob(ROOTPATH . 'vendor_ml/asr/hf/models--Systran--faster-whisper-large-v3/snapshots/*')[0] ?? null;
        if (! $py || ! $whisper || ! is_file(ROOTPATH . 'bin/autosub.py')) throw new \RuntimeException('자동 자막 엔진이 설치되어 있지 않습니다.');
        $p   = json_decode($job['params'], true) ?: [];
        $dir = MediaModel::dir($src);
        $in  = $dir . '/' . $src['filename'];
        if (! is_file($in)) throw new \RuntimeException('source file missing');
        $out = $dir . '/autosub.json';
        @unlink($out);
        $lang = preg_match('/^[a-z]{2,3}$/', (string) ($p['lang'] ?? '')) ? $p['lang'] : 'auto';
        $context = trim(($src['title'] ?? '') . "\n" . mb_substr((string) ($src['description'] ?? ''), 0, 500));
        $args = [$py, ROOTPATH . 'bin/autosub.py', '--in', $in, '--out', $out, '--lang', $lang,
                 '--duration', (string) (float) $src['duration'], '--context', $context,
                 '--whisper', $whisper, '--sensevoice', ROOTPATH . 'vendor_ml/asr/sherpa-onnx-sense-voice-zh-en-ja-ko-yue-2024-07-17',
                 '--aligner', glob(ROOTPATH . 'vendor_ml/asr/hf/hub/models--MahmoudAshraf--mms-300m-1130-forced-aligner/snapshots/*')[0] ?? '',
                 '--ollama', getenv('OLLAMA_URL') ?: 'http://localhost:11434'];
        if ($m = getenv('AUTOSUB_LLM')) array_push($args, '--llm', $m);
        if ($m = getenv('AUTOSUB_VLM')) array_push($args, '--vlm', $m);
        $log('autosub ' . $lang . ' ' . basename($in));
        $this->jobs->update($job['id'], ['status' => 'running', 'progress' => 1]);
        $r = $this->runPython($args, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => max(1, min(99, $pct))]));
        if ($r['code'] !== 0 || ! is_file($out)) {
            $log('autosub failed: ' . mb_substr(trim($r['stderr']), -600));
            throw new \RuntimeException('자동 자막 실패: ' . mb_substr(trim(preg_replace('/^(progress \d+|.*Warning.*)$/m', '', $r['stderr'])), -300));
        }
        $j = json_decode((string) file_get_contents($out), true);
        $log('autosub done: ' . count($j['cues'] ?? []) . ' cues, ' . ($j['language'] ?? '?') . ' / ' . ($j['source'] ?? '?'));
        return (int) $src['id'];
    }

    private function runConvert(array $job, callable $log): int
    {
        $src = $this->media->find($job['media_id']);
        if (! $src) throw new \RuntimeException('source media missing');
        $c = json_decode($job['params'], true) ?: [];
        $drop = ! empty($c['delete_source']);   // bulk convert: remove the original once converted
        $keepTitle = ! empty($c['keep_title']); // the MP4 replaces the original, so it keeps the post's title
        unset($c['delete_source'], $c['keep_title']);   // not part of the cache key
        $key = json_encode(['convert' => $c]);
        if ($src['media_type'] === 'image') {
            return $this->convertImage($job, $src, $c, $key, $log);
        }
        $p = EditParams::normalize([
            'keep' => [[0, (float) $src['duration']]], 'crop' => null, 'masks' => [], 'speed' => 1, 'keepAudio' => true,
            'output' => ['format' => $c['format'] ?? 'mp4', 'height' => (int) ($c['height'] ?? 0), 'quality' => $c['quality'] ?? 'high'],
        ], $src);
        $suffix = ' - ' . strtoupper($p['output']['format']) . ($p['output']['height'] ? ' ' . $p['output']['height'] . 'p' : '');
        $result = $this->encode($job, $src, $p, 'convert', $suffix, $key, $log);
        if ($keepTitle) $this->media->update($result, ['title' => $src['title']]);
        if ($drop && $this->media->removeSource($src, (int) $job['id'])) $log("job {$job['id']} removed source media {$src['id']}");
        return $result;
    }

    private function convertImage(array $job, array $src, array $c, string $key, callable $log): int
    {
        $fmt = in_array($c['format'] ?? '', ['jpg', 'png', 'webp'], true) ? $c['format'] : 'jpg';
        $long = (int) ($c['long'] ?? 0);
        $suffix = ' - ' . strtoupper($fmt) . ($long ? ' ' . $long . 'px' : '');
        $srcPath = MediaModel::dir($src) . '/' . $src['filename'];
        $resultId = $this->media->insert([
            'user_id' => $src['user_id'], 'parent_id' => $src['id'], 'kind' => 'result', 'category' => $src['category'] ?? '', 'source_url' => $src['source_url'] ?? null, 'source' => 'convert',
            'title' => mb_substr($src['title'] . $suffix, 0, 255), 'filename' => 'result.' . $fmt,
            'media_type' => 'image', 'edit_params' => $key, 'status' => 'processing',
            'description' => $this->resultDescription($src, "[적용한 처리]\n출력: " . strtoupper($fmt)
                . ' · ' . ($long ? '긴 방향 ' . $long . 'px' : '원본 크기')
                . ($fmt === 'jpg' ? ' · 압축률 ' . max(10, min(100, (int) ($c['quality'] ?? 60))) . '%' : '')),
        ]);
        $row = $this->media->find($resultId); $dir = MediaModel::dir($row);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true)) throw new \RuntimeException('cannot create ' . $dir);
        MediaIntake::relax(dirname($dir)); MediaIntake::relax($dir);
        $out = $dir . '/result.' . $fmt;
        $args = [Ffmpeg::bin('ffmpeg'), '-y', '-v', 'error', '-i', $srcPath, '-frames:v', '1'];
        // scale by the long edge so portrait and landscape behave the same, and never upscale
        $sw = (int) $src['width']; $sh = (int) $src['height'];
        if ($long > 0 && $sw > 0 && $sh > 0 && $long < max($sw, $sh)) {
            $r = $long / max($sw, $sh);
            $args[] = '-vf';
            $args[] = 'scale=' . max(1, (int) round($sw * $r)) . ':' . max(1, (int) round($sh * $r)) . ':flags=lanczos';
        } elseif (! empty($c['height'])) {
            array_push($args, '-vf', "scale=-2:'min(ih," . (int) $c['height'] . ")'");
        }
        if ($fmt === 'jpg') {
            // 10..100 % -> ffmpeg -q:v 31..2 (lower is better)
            $pct = max(10, min(100, (int) ($c['quality'] ?? 60)));
            array_push($args, '-q:v', (string) (int) round(31 - (($pct - 10) / 90) * 29));
        }
        if ($fmt === 'webp') array_push($args, '-quality', '90');
        $args[] = $out;
        $r = Ffmpeg::run($args, 120);
        if ($r['code'] !== 0 || ! is_file($out)) { $this->media->delete($resultId); @rmdir($dir); throw new \RuntimeException('ffmpeg failed: ' . mb_substr($r['stderr'], -800)); }
        $this->finishMedia($resultId, $out, $dir, $log);
        return $resultId;
    }

    /**
     * Generates intermediate frames with RIFE and replaces the encoded file.
     * A failure here is not fatal: the un-smoothed result is still a valid export.
     */
    private function interpolate(array $job, string $out, array $p, array $src, string $smooth, int $at, int $span, callable $log): void
    {
        $py = Ffmpeg::python();
        if (! $py || ! is_file(ROOTPATH . 'bin/interpolate.py')) { $log('rife not installed, skipping'); return; }
        $meta = Ffmpeg::probe($out);
        $fps  = (float) ($meta['fps'] ?? 0);
        if ($fps <= 0) { $log('no fps on the encoded file, skipping'); return; }

        if ($smooth === 'slow') {
            // restore the frame rate the slowdown thinned out
            $target = min(60.0, (float) ($src['fps'] ?: 30));
            $factor = (int) max(2, min(8, round($target / max(0.1, $fps))));
        } else {
            $factor = $smooth === 'x4' ? 4 : 2;
        }

        $tmp  = preg_replace('/\.[^.]+$/', '', $out) . '.rife.mp4';
        $args = [$py, ROOTPATH . 'bin/interpolate.py', '--in', $out, '--out', $tmp,
                 '--factor', (string) $factor, '--rife', ROOTPATH . 'vendor_ml/Practical-RIFE'];
        // 1080p and above needs the half-scale flow estimate to fit in 10GB
        if ((int) ($meta['height'] ?? 0) >= 1080 || (int) ($meta['width'] ?? 0) >= 1080) {
            array_push($args, '--scale', '0.5');
        }
        $log('rife x' . $factor . ' ' . implode(' ', array_map('escapeshellarg', array_slice($args, 1))));
        $r = $this->runPython($args, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $at + (int) round($pct * $span / 100)]));
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            $log('rife failed, keeping the plain encode: ' . mb_substr(trim($r['stderr']), -600));
            $this->stageError('프레임 생성', $r['stderr']);
            return;
        }
        rename($tmp, $out);
    }

    /**
     * Mask rectangles marked 'ai', mapped from source pixels into the encoded frame:
     * the crop shifts them, an output height scales them.
     *
     * @return array<int,array{x:int,y:int,w:int,h:int}>
     */
    private function inpaintRects(array $p, array $src): array
    {
        $rects = array_values(array_filter($p['masks'], static fn ($m) => ($m['style'] ?? '') === 'ai'));
        if ($rects === []) return [];
        $ox = $p['crop']['x'] ?? 0; $oy = $p['crop']['y'] ?? 0;
        $ch = (int) ($p['crop']['h'] ?? self::frameSize($p, $src)[1]);
        $oh = (int) $p['output']['height'];
        $s  = ($oh > 0 && $ch > 0 && $oh < $ch) ? $oh / $ch : 1.0;
        $out = [];
        foreach ($rects as $m) {
            $out[] = [
                'x' => (int) round(($m['x'] - $ox) * $s), 'y' => (int) round(($m['y'] - $oy) * $s),
                'w' => (int) round($m['w'] * $s),         'h' => (int) round($m['h'] * $s),
            ];
        }
        return $out;
    }

    /**
     * Repaints the marked regions with ProPainter, which reads neighbouring frames, and
     * replaces the encoded file. As with the other GPU passes, a failure is not fatal.
     */
    private function inpaint(array $job, string $out, array $rects, array $p, int $at, int $span, callable $log): void
    {
        $py = Ffmpeg::python();
        if (! $py || ! is_file(ROOTPATH . 'bin/inpaint.py') || ! is_dir(ROOTPATH . 'vendor_ml/ProPainter')) {
            $log('propainter not installed, skipping');
            return;
        }
        $tmp  = preg_replace('/\.[^.]+$/', '', $out) . '.ip.mp4';
        $args = array_merge([$py, ROOTPATH . 'bin/inpaint.py', '--in', $out, '--out', $tmp,
                 '--rects', json_encode(array_values($rects)),
                 '--propainter', ROOTPATH . 'vendor_ml/ProPainter'], $this->eraseArgs($p));
        $log('propainter ' . implode(' ', array_map('escapeshellarg', array_slice($args, 1))));
        $r = $this->runPython($args, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $at + (int) round($pct * $span / 100)]));
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            $log('propainter failed, keeping the plain encode: ' . mb_substr(trim($r['stderr']), -600));
            $this->stageError('AI 지우기', $r['stderr']);
            return;
        }
        rename($tmp, $out);
    }

    /** Source seconds -> output seconds: the cut segments and the speed shift every time. */
    private static function outputTime(array $p, float $t): float
    {
        $elapsed = 0.0;
        foreach ($p['keep'] as [$ks, $ke]) {
            if ($t < $ks) break;
            $elapsed += ($t <= $ke ? $t - $ks : $ke - $ks);
            if ($t <= $ke) break;
        }
        return $elapsed / max(0.01, (float) $p['speed']);
    }

    /** The face-track click in encoded-frame pixels and output seconds, or null when off. */
    private function facePoint(array $p, array $src): ?array
    {
        $f = $p['facetrack'] ?? null;
        if (! $f) return null;
        $ox = $p['crop']['x'] ?? 0; $oy = $p['crop']['y'] ?? 0;
        $ch = (int) ($p['crop']['h'] ?? self::frameSize($p, $src)[1]);
        $oh = (int) $p['output']['height'];
        $s  = ($oh > 0 && $ch > 0 && $oh < $ch) ? $oh / $ch : 1.0;
        return $f + ['ox' => (int) round(($f['x'] - $ox) * $s), 'oy' => (int) round(($f['y'] - $oy) * $s),
                     'ot' => self::outputTime($p, (float) $f['at'])];
    }

    /**
     * Follows the clicked face and re-renders every frame through a window centred on it.
     * Not fatal: without a face the plain encode stays.
     */
    private function faceTrack(array $job, string $out, array $f, int $at, int $span, callable $log): void
    {
        $py = Ffmpeg::python();
        if (! $py || ! is_file(ROOTPATH . 'bin/facetrack.py') || ! is_dir(ROOTPATH . 'vendor_ml/face')) {
            $log('face models not installed, skipping');
            $this->stageError('얼굴 추적', 'not installed');
            return;
        }
        $meta = Ffmpeg::probe($out);
        $fps  = (float) ($meta['fps'] ?? 30);
        $tmp  = preg_replace('/\.([^.]+)$/', '.ft.$1', $out);
        $args = [$py, ROOTPATH . 'bin/facetrack.py', '--in', $out, '--out', $tmp,
                 '--x', (string) $f['ox'], '--y', (string) $f['oy'], '--frame', (string) (int) max(0, round($f['ot'] * $fps)),
                 '--aspect', $f['aspect'], '--zoom', (string) $f['zoom'], '--smooth', (string) $f['smooth'],
                 '--edge', $f['edge'], '--anchor-y', ($f['anchor'] ?? 'center') === 'upper' ? '0.35' : '0.5', '--models', ROOTPATH . 'vendor_ml/face'];
        $log('facetrack ' . implode(' ', array_map('escapeshellarg', array_slice($args, 1))));
        $r = $this->runPython($args, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $at + (int) round($pct * $span / 100)]));
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            $log('facetrack failed, keeping the plain encode: ' . mb_substr(trim($r['stderr']), -600));
            $this->stageError('얼굴 추적', $r['stderr']);
            return;
        }
        rename($tmp, $out);
    }

    /**
     * Click points for tracked removal, mapped into the encoded frame: crop shifts them,
     * the output height scales them, and the source time becomes the output time.
     *
     * @return array{points:array<int,array{x:int,y:int,label:int}>,at:float}|null
     */
    private function trackPoints(array $p, array $src): ?array
    {
        $pts = array_values(array_filter($p['masks'], static fn ($m) => ($m['style'] ?? '') === 'track'));
        if ($pts === []) return null;
        $ox = $p['crop']['x'] ?? 0; $oy = $p['crop']['y'] ?? 0;
        $ch = (int) ($p['crop']['h'] ?? self::frameSize($p, $src)[1]);
        $oh = (int) $p['output']['height'];
        $s  = ($oh > 0 && $ch > 0 && $oh < $ch) ? $oh / $ch : 1.0;

        $out = [];
        foreach ($pts as $m) {
            $out[] = ['x' => (int) round(($m['x'] - $ox) * $s), 'y' => (int) round(($m['y'] - $oy) * $s), 'label' => 1];
        }
        return ['points' => $out, 'at' => self::outputTime($p, (float) ($pts[0]['at'] ?? 0))];
    }

    /** Tracks the clicked object with SAM 2, then repaints it out with ProPainter. */
    private function trackErase(array $job, string $out, array $track, array $p, int $at, int $span, callable $log): void
    {
        $py = Ffmpeg::python();
        if (! $py || ! is_file(ROOTPATH . 'bin/segment.py') || ! is_dir(ROOTPATH . 'vendor_ml/sam2')) {
            $log('sam2 not installed, skipping');
            return;
        }
        $meta = Ffmpeg::probe($out);
        $fps  = (float) ($meta['fps'] ?? 30);
        $frame = (int) max(0, round($track['at'] * $fps));
        $dir   = dirname($out) . '/masks';
        MediaIntake::removeDir($dir);
        @mkdir($dir, 0775, true);

        $seg = [$py, ROOTPATH . 'bin/segment.py', '--in', $out, '--out-dir', $dir,
                '--points', json_encode($track['points']), '--frame', (string) $frame,
                '--weights-dir', ROOTPATH . 'vendor_ml/sam2'];
        $log('sam2 ' . implode(' ', array_map('escapeshellarg', array_slice($seg, 1))));
        $half = max(1, (int) round($span / 3));
        $r = $this->runPython($seg, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $at + (int) round($pct * $half / 100)]));
        if ($r['code'] !== 0) {
            $log('sam2 failed, skipping tracked removal: ' . mb_substr(trim($r['stderr']), -600));
            $this->stageError('대상 추적', $r['stderr']);
            MediaIntake::removeDir($dir);
            return;
        }

        $tmp = preg_replace('/\.[^.]+$/', '', $out) . '.tr.mp4';
        $ip  = array_merge([$py, ROOTPATH . 'bin/inpaint.py', '--in', $out, '--out', $tmp,
                '--mask-dir', $dir, '--propainter', ROOTPATH . 'vendor_ml/ProPainter'], $this->eraseArgs($p));
        $log('propainter track ' . implode(' ', array_map('escapeshellarg', array_slice($ip, 1))));
        $r = $this->runPython($ip, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $at + $half + (int) round($pct * ($span - $half) / 100)]));
        MediaIntake::removeDir($dir);
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            $log('propainter track failed, keeping the plain encode: ' . mb_substr(trim($r['stderr']), -600));
            $this->stageError('대상 추적 지우기', $r['stderr']);
            return;
        }
        rename($tmp, $out);
    }

    /** Grows the frame and lets ProPainter generate the new border. */
    private function outpaint(array $job, string $out, array $p, int $at, int $span, callable $log): void
    {
        $py = Ffmpeg::python();
        if (! $py || ! is_dir(ROOTPATH . 'vendor_ml/ProPainter')) { $log('propainter not installed, skipping'); return; }
        $tmp  = preg_replace('/\.[^.]+$/', '', $out) . '.ex.mp4';
        $args = array_merge([$py, ROOTPATH . 'bin/inpaint.py', '--in', $out, '--out', $tmp,
                 '--outpaint', sprintf('%.2f,%.2f', $p['expand']['h'], $p['expand']['w']),
                 '--propainter', ROOTPATH . 'vendor_ml/ProPainter'], $this->eraseArgs($p));
        $log('propainter expand ' . implode(' ', array_map('escapeshellarg', array_slice($args, 1))));
        $r = $this->runPython($args, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $at + (int) round($pct * $span / 100)]));
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            $log('propainter expand failed, keeping the plain encode: ' . mb_substr(trim($r['stderr']), -600));
            $this->stageError('프레임 확장', $r['stderr']);
            return;
        }
        rename($tmp, $out);
    }

    /**
     * Rebuilds detail with Real-ESRGAN and replaces the encoded file.
     * Like interpolation, a failure leaves the plain encode in place.
     */
    private function restore(array $job, string $out, array $p, int $at, int $span, callable $log): void
    {
        $py = Ffmpeg::python();
        if (! $py || ! is_file(ROOTPATH . 'bin/upscale.py')) { $log('real-esrgan not installed, skipping'); return; }
        $meta  = Ffmpeg::probe($out);
        $scale = ($p['restore']['mode'] ?? 'ai') === 'ai2x' ? '2.0' : '1.0';
        // the model works at 4x internally, so big frames need smaller tiles
        $tile  = max((int) ($meta['width'] ?? 0), (int) ($meta['height'] ?? 0)) >= 1440 ? '256' : '512';
        $tmp   = preg_replace('/\.[^.]+$/', '', $out) . '.sr.mp4';
        $args  = [$py, ROOTPATH . 'bin/upscale.py', '--in', $out, '--out', $tmp,
                  '--model', $p['restore']['model'] ?? 'general', '--out-scale', $scale,
                  '--tile', $tile, '--weights-dir', ROOTPATH . 'vendor_ml'];
        $log('real-esrgan ' . implode(' ', array_map('escapeshellarg', array_slice($args, 1))));
        $r = $this->runPython($args, fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $at + (int) round($pct * $span / 100)]));
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            $log('real-esrgan failed, keeping the plain encode: ' . mb_substr(trim($r['stderr']), -600));
            $this->stageError('AI 복원', $r['stderr']);
            return;
        }
        rename($tmp, $out);
    }

    /** Runs a bin/*.py helper, reporting its "progress N" lines. */
    /**
     * Asks Ollama to drop whatever it has on the GPU (a chat or translation model may still be loaded);
     * the editor's own GPU helpers need that memory.
     */
    public static function ollamaFree(): void
    {
        $url = rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/');
        $ctx = stream_context_create(['http' => ['timeout' => 5]]);
        $ps  = json_decode((string) @file_get_contents($url . '/api/ps', false, $ctx), true);
        foreach ($ps['models'] ?? [] as $m) {
            @file_get_contents($url . '/api/generate', false, stream_context_create(['http' => [
                'method' => 'POST', 'header' => 'Content-Type: application/json', 'timeout' => 20,
                'content' => json_encode(['model' => $m['name'], 'keep_alive' => 0])]]));
        }
    }

    private function runPython(array $args, callable $onProgress): array
    {
        self::ollamaFree();
        $env = [
            'PATH'            => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'PYTHONPATH'      => rtrim(ROOTPATH, '/') . '/pylibs',
            'LD_LIBRARY_PATH' => '/usr/lib/wsl/lib',
            'HOME'            => rtrim(WRITEPATH, '/'),
        ];
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($args, $spec, $pipes, null, $env);
        if (! is_resource($proc)) return ['code' => -1, 'stderr' => 'proc_open failed'];
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $err = ''; $buf = '';
        while (true) {
            $buf .= (string) stream_get_contents($pipes[2]);
            while (($nl = strpos($buf, "\n")) !== false) {
                $line = trim(substr($buf, 0, $nl)); $buf = substr($buf, $nl + 1);
                if (preg_match('/^progress (\d+)$/', $line, $m)) $onProgress((int) $m[1]);
                else $err .= $line . "\n";
            }
            stream_get_contents($pipes[1]);
            $st = proc_get_status($proc);
            if (! $st['running']) break;
            if (Ffmpeg::aborted()) { proc_terminate($proc, 9); $err .= "\ncancelled\n"; break; }
            usleep(200000);
        }
        $err .= (string) stream_get_contents($pipes[2]) . $buf;
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($proc);
        if (isset($st) && ! $st['running']) $code = $st['exitcode'];
        return ['code' => $code, 'stderr' => $err];
    }

    /** Build a browser-friendly 720p H.264 proxy next to the original. Returns the media id. */
    private function runProxy(array $job, callable $log): int
    {
        $src = $this->media->find($job['media_id']);
        if (! $src) throw new \RuntimeException('source media missing');
        $dir = MediaModel::dir($src);
        $srcPath = $dir . '/' . $src['filename'];
        $out = $dir . '/proxy.mp4';
        $hasAudio = ! empty($src['acodec']);
        $args = [Ffmpeg::bin('ffmpeg'), '-y', '-v', 'error', '-nostats', '-progress', 'pipe:1', '-i', $srcPath,
                 '-vf', "scale=-2:'min(ih,720)',format=yuv420p", '-map', '0:v:0'];
        if ($hasAudio) array_push($args, '-map', '0:a:0?', '-c:a', 'aac', '-b:a', '128k', '-ac', '2'); else $args[] = '-an';
        if (Ffmpeg::hasNvenc()) array_push($args, '-c:v', 'h264_nvenc', '-preset', 'p4', '-rc', 'vbr', '-cq', '28', '-b:v', '0', '-maxrate', '4M', '-bufsize', '8M', '-profile:v', 'main');
        else array_push($args, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '26');
        array_push($args, '-g', '30', '-movflags', '+faststart', $out);
        $log('proxy ffmpeg ' . implode(' ', array_map('escapeshellarg', array_slice($args, 1))));
        $r = $this->runWithProgress($args, max(0.1, (float) $src['duration']), fn (int $pct) => $this->jobs->update($job['id'], ['progress' => $pct]));
        if ($r['code'] !== 0 || ! is_file($out) || filesize($out) === 0) { @unlink($out); throw new \RuntimeException('proxy failed: ' . mb_substr(trim($r['stderr']), -1200)); }
        $upd = ['has_proxy' => 1];
        if (! $src['has_thumb'] && Ffmpeg::thumbnail($out, $dir . '/thumb.jpg', (float) $src['duration'])) $upd['has_thumb'] = 1;
        if (! is_file($dir . '/strip2.jpg') && $src['duration']) Ffmpeg::filmstrip($out, $dir . '/strip2.jpg', (float) $src['duration']);
        $this->media->update($src['id'], $upd);
        MediaIntake::relax($dir);
        return (int) $src['id'];
    }

    /** Download one item from a social URL with yt-dlp into a new media row. */
    /**
     * With "X 호환 자동 변환" on (the user's setting when the download ends), for every import: a video X cannot take (VP9/AV1, webm/mkv...) is converted to MP4 right
     * away and the original removed, so one click leaves a ready-to-post file in the library.
     * Returns the media the import job should report: the MP4 when it was converted.
     */
    private function xReady(array $job, int $mediaId, callable $log): int
    {
        if ($this->sameLink || ! (new \App\Models\UserModel())->xConvert((int) $job['user_id'])) return $mediaId;
        $m = $this->media->find($mediaId);
        if (! $m || $m['media_type'] !== 'video' || ! MediaSupport::xUnsupported($m)) return $mediaId;
        $log("media {$mediaId} is " . MediaSupport::xUnsupported($m) . ': converting to MP4 for X');
        $this->jobs->update($job['id'], ['progress' => 60]);
        // the original goes away, so its pending proxy job has nothing to do
        $this->jobs->where('media_id', $mediaId)->where('type', 'proxy')->where('status', 'queued')->delete();
        $cid = $this->jobs->insert(['user_id' => $job['user_id'], 'media_id' => $mediaId, 'type' => 'convert', 'status' => 'running',
                                    'params' => json_encode(['format' => 'mp4', 'height' => 0, 'quality' => 'high', 'delete_source' => true]),
                                    'started_at' => date('Y-m-d H:i:s')]);
        $this->parentJob = (int) $job['id'];
        try { $this->run($this->jobs->find($cid), $log); } finally { $this->parentJob = 0; }
        $cj = $this->jobs->find($cid);
        if ($cj['status'] !== 'done' || ! $cj['result_media_id']) {
            $log("conversion failed, keeping the original: " . ($cj['error'] ?? ''));
            return $mediaId;
        }
        // the convert job could not drop the original while this import job still held it
        if ($this->media->find($mediaId) && $this->media->removeSource($m, (int) $job['id'])) $log("removed original media {$mediaId}");
        // with the original gone the " - MP4" suffix says nothing: keep the post's own title
        $this->media->update($cj['result_media_id'], ['title' => $m['title']]);
        return (int) $cj['result_media_id'];
    }

    private function runImport(array $job, callable $log): int
    {
        $p = json_decode($job['params'], true) ?: [];
        $direct = ! empty($p['image_url']) || ! empty($p['video_url']);
        $bin = MediaSupport::ytdlp();
        if (! $bin && ! $direct) throw new \RuntimeException('yt-dlp not installed');
        $platform = MediaSupport::platformOf($p['url'] ?? '');
        if (! $platform) throw new \RuntimeException('url not allowed');
        $idx = max(1, (int) ($p['index'] ?? 1));
        // the same link came in meanwhile (SAVE pressed twice, two failed jobs retried): not downloaded again. What this
        // post's own jobs brought does not count; "force" is the library page's "그래도 가져오기"
        $this->sameLink = false;
        if (empty($p['force'])) {
            $own = empty($p['post_key']) ? [] : array_map('intval', array_column(db_connect()->table('jobs')->select('result_media_id')->where('type', 'import')
                ->like('params', '"post_key":"' . $p['post_key'] . '"')->where('result_media_id IS NOT NULL', null, false)->get()->getResultArray(), 'result_media_id'));
            if ($r = $this->media->fromUrl((int) $job['user_id'], (string) $p['url'], $own)) {
                $this->sameLink = true;
                $log('already in the library: media ' . $r['id']);
                return (int) $r['id'];
            }
        }
        $mediaId = $this->media->insert([
            'user_id' => $job['user_id'], 'kind' => 'original', 'source' => $platform, 'source_url' => mb_substr($p['url'], 0, 1000),
            'post_key' => $p['post_key'] ?? null, 'post_order' => (int) ($p['post_order'] ?? 0),
            'title' => MediaSupport::tidyTitle((string) $p['title'], $platform . ' import'), 'filename' => 'original.mp4', 'status' => 'processing',
        ]);
        $this->jobs->update($job['id'], ['media_id' => $mediaId]);
        $row = $this->media->find($mediaId); $dir = MediaModel::dir($row);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true)) throw new \RuntimeException('cannot create ' . $dir);
        MediaIntake::relax(dirname($dir)); MediaIntake::relax($dir);
        if (! empty($p['image_url'])) {
            return $this->importImage($job, $mediaId, $dir, $p, $log);
        }
        if (! empty($p['video_url'])) {
            return $this->importVideo($job, $mediaId, $dir, $p, $log);
        }
        // Threads: yt-dlp does not read it and its player hands out blob: addresses, so the headless browser (signed in
        // with the registered cookies) opens the post. Every video of the post is taken, or every picture when it has
        // no video: this job gets the first, the others get jobs of their own with the address found.
        if ($platform === 'threads') {
            $rd = MediaSupport::render((string) $p['url'], 45);
            $key = $rd && $rd['videos'] ? 'video_url' : 'image_url';
            $list = $rd ? ($rd['videos'] ?: $rd['images']) : [];
            if (! $list) {
                $this->media->delete($mediaId); @rmdir($dir);
                throw new \RuntimeException('Threads 게시물에서 영상이나 사진을 찾지 못했습니다 (설정의 Threads 로그인 쿠키를 확인하세요).');
            }
            if (empty($p['description']) && trim((string) $rd['text']) !== '') $p['description'] = mb_substr(trim((string) $rd['text']), 0, 5000);
            // no title came with the link: the page's own, else the first line of the post
            if (trim((string) $p['title']) === '' && ($t = trim((string) $rd['title']) ?: trim((string) strtok((string) ($p['description'] ?? ''), "\n"))) !== '') {
                $p['title'] = $t;
                $this->media->update($mediaId, ['title' => MediaSupport::tidyTitle($t, 'threads import')]);
            }
            $with = static function (array $p, string $u) use ($key, $rd): array {
                $p[$key] = $u;
                if ($key === 'video_url' && ! empty($rd['audio'][$u])) $p['audio_url'] = $rd['audio'][$u];
                return $p;
            };
            foreach (array_slice($list, 1, 19) as $k => $u) {
                $this->jobs->insert(['user_id' => $job['user_id'], 'type' => 'import', 'status' => 'queued',
                    'params' => json_encode($with(['index' => $k + 2, 'post_order' => $k + 1] + $p, $u), JSON_UNESCAPED_UNICODE)]);
            }
            $log('threads: ' . count($list) . ' ' . ($key === 'video_url' ? 'video(s)' : 'image(s)') . ' found in the headless browser');
            $p = $with($p, $list[0]);
            return $key === 'video_url' ? $this->importVideo($job, $mediaId, $dir, $p, $log) : $this->importImage($job, $mediaId, $dir, $p, $log);
        }
        // downloaded and merged on the server's own disk, then moved: the media folder is a Windows drive that writes at
        // about 20 MB/s. One worker runs, so whatever is in there was left by a run that was cut off.
        $tmp = WRITEPATH . 'ytdl';
        MediaIntake::removeDir($tmp);
        @mkdir($tmp, 0775, true);
        $args = [$bin, '--no-warnings', '--no-playlist', '--playlist-items', (string) $idx, '--socket-timeout', '30', '--retries', '3',
                 '-f', $platform === 'tiktok' ? 'b' : 'bv*[ext=mp4]+ba[ext=m4a]/bv*+ba/b', '--merge-output-format', 'mp4', '--no-mtime', '--write-info-json',
                 '-P', 'home:' . $dir, '-P', 'temp:' . $tmp, '-o', 'original.%(ext)s', '--print', 'after_move:filepath', '--print', 'title'];
        // TikTok's H.264 files are often a size below its H.265 ones: take the largest, then
        // H.264 when sizes tie; an H.265 result is re-encoded below for X
        if ($platform === 'tiktok') array_push($args, '-S', 'res,vcodec:h264,br');
        $args[] = $p['url'];
        $log('yt-dlp ' . implode(' ', array_map('escapeshellarg', array_slice($args, 1))));
        $this->jobs->update($job['id'], ['progress' => 5]);
        // "[download]  42.3% of ..." lines (--newline) drive the bar from 5% to 85%
        array_splice($args, 1, 0, ['--newline', '--progress']);   // --progress: --print silences them otherwise
        $lastPct = -1; $lastAt = 0.0;
        $onLine = function (string $l) use ($job, &$lastPct, &$lastAt): void {
            if (! preg_match('/^\[download\]\s+(\d+(?:\.\d+)?)%/', $l, $m)) return;
            $pct = 5 + (int) floor((float) $m[1] * 0.8);
            if ($pct !== $lastPct && microtime(true) - $lastAt > 1) {
                $this->jobs->update($job['id'], ['progress' => $pct]); $lastPct = $pct; $lastAt = microtime(true);
            }
        };
        // a long video may take hours; it is given up only after 15 minutes without a sign of progress
        $r = MediaSupport::ytdlpRun($args, $platform, 6 * 3600, $onLine, 900);
        // YouTube refuses the file now and then (403) and gives it to the next request with fresh addresses
        for ($n = 1; $n <= 2 && $r['code'] !== 0 && $platform === 'youtube' && str_contains($r['stderr'], 'HTTP Error 403'); $n++) {
            $log('YouTube 403, retry ' . $n);
            sleep(5 * $n);
            $r = MediaSupport::ytdlpRun($args, $platform, 6 * 3600, $onLine, 900);
        }
        if (! empty($r['fallback'])) $log($r['fallback'] === 'nocookie' ? 'Facebook page unparsable when logged in; retried without cookies' : 'X cookies rejected; used the probe account cookies');
        $files = glob($dir . '/original.*') ?: [];
        // In a carousel our list order is not the slide order, so the item we asked for can
        // be one of the photos. Ask the post which slide actually holds a video and retry.
        if (($r['code'] !== 0 || $files === []) && $platform === 'instagram'
            && str_contains($r['stderr'] . $r['stdout'], 'No video formats')) {
            $slide = $this->carouselVideoItem($bin, (string) $p['url'], $platform);
            if ($slide > 0 && $slide !== $idx) {
                $args[(int) array_search('--playlist-items', $args, true) + 1] = (string) $slide;
                $log('carousel: the video is slide ' . $slide . ', retrying');
                $r = MediaSupport::ytdlpRun($args, $platform, 900);
                $files = glob($dir . '/original.*') ?: [];
            }
        }
        MediaIntake::removeDir($tmp);
        // Facebook pages yt-dlp cannot parse (private-group posts, some reels): the headless browser,
        // signed in with the registered cookies, reads the DASH video + audio tracks off the page
        if (($r['code'] !== 0 || $files === []) && $platform === 'facebook' && MediaSupport::rendererReady()) {
            $log('yt-dlp could not parse the Facebook page; reading it in the headless browser');
            $rd = MediaSupport::render((string) $p['url'], 45);
            if ($rd && $rd['videos']) {
                foreach ($files as $f) @unlink($f);
                $p['video_url'] = $rd['videos'][0];
                if (! empty($rd['audio'][$p['video_url']])) $p['audio_url'] = $rd['audio'][$p['video_url']];
                return $this->importVideo($job, $mediaId, $dir, $p, $log);
            }
            $log('headless browser found no video either');
        }
        if ($r['code'] !== 0 || $files === []) {
            foreach ($files as $f) @unlink($f);
            $this->media->delete($mediaId); @rmdir($dir);
            throw new \RuntimeException('yt-dlp failed: ' . mb_substr(trim(preg_replace('/^ERROR:\s*/m', '', $r['stderr'])), -800));
        }
        $files = array_values(array_filter($files, static fn ($f) => ! str_ends_with($f, '.info.json')));
        if ($files === []) {
            $this->media->delete($mediaId); MediaIntake::removeDir($dir);
            throw new \RuntimeException('yt-dlp produced no media file');
        }
        $file = $files[0];
        if ($platform === 'tiktok' && (new \App\Models\UserModel())->xConvert((int) $job['user_id'])) $file = $this->hevcToH264($file, $log);
        $info = $this->applyInfoJson($mediaId, $dir, (string) ($p['platform'] ?? ''));
        // --print output also contains the file path; never let that become a title
        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $r['stdout'])),
            static fn ($l) => $l !== '' && ! str_starts_with($l, '/') && ! str_starts_with($l, '[download]')
        ));
        $title = MediaSupport::tidyTitle(
            (string) ($p['title'] ?: ($info['title'] ?? $lines[0] ?? '')),
            $platform . ' import'
        );
        $this->media->update($mediaId, ['filename' => basename($file), 'title' => $title]);
        $this->finishMedia($mediaId, $file, $dir, $log);
        $m = $this->media->find($mediaId);
        if (MediaSupport::needsProxy($m)) {
            $this->jobs->insert(['user_id' => $job['user_id'], 'media_id' => $mediaId, 'type' => 'proxy', 'params' => '{}', 'status' => 'queued']);
        }
        return $mediaId;
    }

    /** Re-encodes an H.265 download to high-quality H.264 (X does not take H.265). Returns the file to keep. */
    private function hevcToH264(string $file, callable $log): string
    {
        $pr = Ffmpeg::probe($file);
        if (! $pr || ($pr['vcodec'] ?? '') !== 'hevc') return $file;
        $out = preg_replace('/\.[^.\/]+$/', '', $file) . '.h264.mp4';
        $args = [Ffmpeg::bin('ffmpeg'), '-y', '-v', 'error', '-i', $file, '-map', '0:v:0', '-map', '0:a:0?'];
        if (Ffmpeg::hasNvenc()) array_push($args, '-c:v', 'h264_nvenc', '-preset', 'p6', '-tune', 'hq', '-rc', 'vbr', '-cq', '21', '-b:v', '0', '-maxrate', '4M', '-bufsize', '8M', '-profile:v', 'high');
        else array_push($args, '-c:v', 'libx264', '-preset', 'medium', '-crf', '18', '-profile:v', 'high');
        array_push($args, '-pix_fmt', 'yuv420p', '-c:a', 'copy', '-movflags', '+faststart', $out);
        $r = Ffmpeg::run($args, 600);
        if ($r['code'] !== 0 || ! is_file($out) || filesize($out) === 0) {
            @unlink($out);
            $log('hevc -> h264 failed, keeping the H.265 file: ' . mb_substr(trim($r['stderr']), -300));
            return $file;
        }
        @unlink($file);
        $final = dirname($file) . '/original.mp4';
        rename($out, $final);
        $log('tiktok: H.265 re-encoded to H.264');
        return $final;
    }

    /** Reads yt-dlp's .info.json (description, channel, counts) into the media row, then removes it. */
    private function applyInfoJson(int $mediaId, string $dir, string $platform): ?array
    {
        $json = glob($dir . '/*.info.json')[0] ?? null;
        if (! $json) return null;
        $info = json_decode((string) file_get_contents($json), true);
        @unlink($json);
        if (! is_array($info)) return null;
        $stats = array_filter([
            'view_count'    => isset($info['view_count']) ? (int) $info['view_count'] : null,
            'like_count'    => isset($info['like_count']) ? (int) $info['like_count'] : null,
            'comment_count' => isset($info['comment_count']) ? (int) $info['comment_count'] : null,
            'upload_date'   => $info['upload_date'] ?? null,
        ], static fn ($v) => $v !== null);
        $this->media->update($mediaId, [
            'description' => isset($info['description']) ? mb_substr((string) $info['description'], 0, 20000) : null,
            'uploader'    => isset($info['uploader']) || isset($info['channel'])
                ? mb_substr((string) ($info['uploader'] ?? $info['channel']), 0, 190) : null,
            'stats'       => $stats ? json_encode($stats, JSON_UNESCAPED_UNICODE) : null,
            'meta'        => json_encode(MediaSupport::curateInfo($info), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        return $info;
    }

    /** Which slide of a carousel holds the video, or 0 when yt-dlp cannot say. */
    private function carouselVideoItem(string $bin, string $url, string $platform): int
    {
        $args = [$bin, '-J', '--no-warnings', '--ignore-errors', '--skip-download'];
        $args[] = $url;
        $r = MediaSupport::ytdlpRun($args, $platform, 180);
        $j = json_decode($r['stdout'], true);
        foreach (($j['entries'] ?? []) as $i => $e) {
            if (! is_array($e)) continue;
            foreach (($e['formats'] ?? []) as $f) {
                if (($f['vcodec'] ?? 'none') !== 'none') return $i + 1;
            }
            if (! empty($e['duration'])) return $i + 1;
        }
        return 0;
    }

    /** Downloads a single image URL (already validated) into the media directory. */
    private function importImage(array $job, int $mediaId, string $dir, array $p, callable $log): int
    {
        $url = (string) $p['image_url'];
        $tmp = $dir . '/download.bin';
        $log('curl image ' . $url);
        $r = Ffmpeg::run(['curl', '-sL', '--max-redirs', '3', '--max-time', '120', '--max-filesize', '104857600',
            '-A', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            '-w', '%{url_effective}', '-o', $tmp, $url], 130);
        $effective = trim($r['stdout']);
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0 || ($effective !== '' && ! MediaSupport::imageUrlAllowed($effective))) {
            @unlink($tmp); $this->media->delete($mediaId); @rmdir($dir);
            throw new \RuntimeException('이미지를 내려받지 못했습니다.');
        }
        $meta = Ffmpeg::probe($tmp);
        $ext  = match ($meta['container'] ?? '') { 'png_pipe' => 'png', 'webp_pipe' => 'webp', 'gif' => 'gif', default => 'jpg' };
        $file = $dir . '/original.' . $ext;
        rename($tmp, $file);
        $this->media->update($mediaId, ['filename' => 'original.' . $ext] + $this->postFields($p));
        $this->finishMedia($mediaId, $file, $dir, $log);
        return $mediaId;
    }

    /** Description, author and counters the renderer read off the post page. */
    private function postFields(array $p): array
    {
        $out = [];
        if (! empty($p['description'])) $out['description'] = mb_substr((string) $p['description'], 0, 20000);
        if (! empty($p['uploader']))    $out['uploader']    = mb_substr((string) $p['uploader'], 0, 190);
        if (! empty($p['stats']) && is_array($p['stats'])) {
            $out['stats'] = json_encode($p['stats'], JSON_UNESCAPED_UNICODE);
        }
        return $out;
    }

    /**
     * Downloads a single media URL found by the headless renderer (already host-validated).
     * Used for platforms yt-dlp cannot read (Threads, logged-out Instagram).
     */
    private function importVideo(array $job, int $mediaId, string $dir, array $p, callable $log): int
    {
        $url = (string) $p['video_url'];
        $tmp = $dir . '/download.bin';
        $log('curl video ' . $url);
        $this->jobs->update($job['id'], ['progress' => 10]);
        $r = Ffmpeg::run(['curl', '-sL', '--max-redirs', '3', '--max-time', '600', '--max-filesize', '2147483648',
            '-A', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            '-w', '%{url_effective}', '-o', $tmp, $url], 620);
        $effective = trim($r['stdout']);
        if ($r['code'] !== 0 || ! is_file($tmp) || filesize($tmp) === 0 || ($effective !== '' && ! MediaSupport::imageUrlAllowed($effective))) {
            @unlink($tmp); $this->media->delete($mediaId); @rmdir($dir);
            throw new \RuntimeException('영상을 내려받지 못했습니다.');
        }
        $meta = Ffmpeg::probe($tmp);
        $still = in_array($meta['vcodec'] ?? '', ['mjpeg', 'png', 'webp', 'bmp'], true);
        if (empty($meta['vcodec']) || $still || (float) ($meta['duration'] ?? 0) < 0.3 || filesize($tmp) < 65536) {
            @unlink($tmp); $this->media->delete($mediaId); @rmdir($dir);
            throw new \RuntimeException('영상을 온전히 받지 못했습니다. 이 게시물은 분할 스트리밍이라 직접 내려받을 수 없습니다.');
        }
        $ext  = match ($meta['container'] ?? '') { 'matroska,webm' => 'webm', 'mov,mp4,m4a,3gp,3g2,mj2' => 'mp4', default => 'mp4' };
        $file = $dir . '/original.' . $ext;
        if (! empty($p['audio_url']) && empty($meta['acodec'])) {
            $this->muxAudio($tmp, (string) $p['audio_url'], $dir, $log);
            $ext = 'mp4'; $file = $dir . '/original.mp4';
        }
        rename($tmp, $file);
        $this->media->update($mediaId, ['filename' => 'original.' . $ext] + $this->postFields($p));
        $this->jobs->update($job['id'], ['progress' => 80]);
        $this->finishMedia($mediaId, $file, $dir, $log);
        $m = $this->media->find($mediaId);
        if (MediaSupport::needsProxy($m)) {
            $this->jobs->insert(['user_id' => $job['user_id'], 'media_id' => $mediaId, 'type' => 'proxy', 'params' => '{}', 'status' => 'queued']);
        }
        return $mediaId;
    }

    /** Adds a separately served audio track (DASH) to the downloaded video, in place. Skipped on failure. */
    private function muxAudio(string $video, string $audioUrl, string $dir, callable $log): void
    {
        $aud = $dir . '/audio.bin';
        $out = $dir . '/muxed.mp4';
        $log('curl audio ' . $audioUrl);
        $r = Ffmpeg::run(['curl', '-sL', '--max-redirs', '3', '--max-time', '300', '--max-filesize', '536870912',
            '-A', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36',
            '-w', '%{url_effective}', '-o', $aud, $audioUrl], 310);
        $effective = trim($r['stdout']);
        if ($r['code'] === 0 && is_file($aud) && filesize($aud) > 0 && ($effective === '' || MediaSupport::imageUrlAllowed($effective))) {
            $m = Ffmpeg::run(['ffmpeg', '-v', 'error', '-y', '-i', $video, '-i', $aud, '-map', '0:v:0', '-map', '1:a:0',
                '-c', 'copy', '-movflags', '+faststart', $out], 300);
            if ($m['code'] === 0 && is_file($out) && filesize($out) > 0) rename($out, $video);
            else $log('audio mux failed: ' . mb_substr($m['stderr'], 0, 300));
        } else {
            $log('audio download failed');
        }
        @unlink($aud); @unlink($out);
    }

    /**
     * A result keeps the post's own text, with what this job changed underneath it.
     * Re-editing a result must not stack the old blocks, so they are cut off first.
     */
    private function resultDescription(array $src, string $changes): string
    {
        $body = trim((string) ($src['description'] ?? ''));
        $body = trim(preg_split('/\n*\[(?:적용한 처리|실패한 처리|처리 시간)\]/u', $body)[0]);
        return $body !== '' ? mb_substr($body, 0, 20000) . "\n\n" . $changes : $changes;
    }

    /** Shared: run the edit pipeline and register the result media. */
    private function encode(array $job, array $src, array $p, string $source, string $titleSuffix, string $editParams, callable $log): int
    {
        $this->stageTimes = [];
        $srcPath = MediaModel::dir($src) . '/' . $src['filename'];
        if (! is_file($srcPath)) throw new \RuntimeException('source file missing');
        $fmt = $p['output']['format'];
        $resultId = $this->media->insert([
            'user_id' => $src['user_id'], 'parent_id' => $src['id'], 'kind' => 'result', 'category' => $src['category'] ?? '', 'source_url' => $src['source_url'] ?? null, 'source' => $source, 'origin' => $src['origin'] ?? 'manual',
            'title' => mb_substr($src['title'] . $titleSuffix, 0, 255), 'filename' => 'result.' . $fmt,
            'media_type' => 'video', 'edit_params' => $editParams, 'status' => 'processing',
            'description' => $this->resultDescription($src, EditParams::summary($p, $src)),
        ]);
        $row = $this->media->find($resultId);
        $dir = MediaModel::dir($row);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true)) throw new \RuntimeException('cannot create ' . $dir);
        MediaIntake::relax(dirname($dir)); MediaIntake::relax($dir);
        $out = $dir . '/result.' . $fmt;

        $cmd = $this->buildEditCommand($srcPath, $out, $p, $src);
        $log('ffmpeg ' . implode(' ', array_map('escapeshellarg', array_slice($cmd, 1))));
        $expected = max(0.1, EditParams::outputDuration($p));
        $smooth   = $p['smooth'] ?? 'off';
        $restore  = $p['restore']['mode'] ?? 'off';
        $aiRects  = $this->inpaintRects($p, $src);
        $track    = $this->trackPoints($p, $src);
        $face     = $this->facePoint($p, $src);
        $expand   = ($p['expand']['w'] ?? 1) > 1 || ($p['expand']['h'] ?? 1) > 1;
        $stages   = 1 + ($smooth !== 'off' ? 1 : 0) + ($restore !== 'off' ? 1 : 0)
                      + ($aiRects ? 1 : 0) + ($expand ? 1 : 0) + ($track ? 1 : 0) + ($face ? 1 : 0);
        $encMax   = $stages === 1 ? 100 : (int) round(100 / $stages / 2);   // the GPU passes take longer
        $t0 = microtime(true);
        $r = $this->runWithProgress($cmd, $expected, function (int $pct) use ($job, $encMax): void {
            $this->jobs->update($job['id'], ['progress' => (int) round($pct * $encMax / 100)]);
            if ($this->parentJob) $this->jobs->update($this->parentJob, ['progress' => 60 + (int) floor($pct * 0.39)]);
        });
        $this->stageTimes['인코딩'] = microtime(true) - $t0;
        foreach (glob($dir . '/{wm,sub*}.txt', GLOB_BRACE) ?: [] as $t) @unlink($t);
        if ($r['code'] !== 0 || ! is_file($out) || filesize($out) === 0) {
            @unlink($out); $this->media->delete($resultId); @rmdir($dir);
            throw new \RuntimeException('ffmpeg failed (' . $r['code'] . '): ' . mb_substr(trim($r['stderr']), -1500));
        }
        $span = $stages > 1 ? (int) floor((99 - $encMax) / ($stages - 1)) : 0;
        $at   = $encMax;
        $this->stageErrors = [];
        // tracked removal first, then boxes: both read the frames as shot
        if ($track && $fmt !== 'gif') {
            $this->timed('대상 추적 지우기', fn () => $this->trackErase($job, $out, $track, $p, $at, $span, $log));
            $at += $span;
        }
        if ($aiRects && $fmt !== 'gif') {
            $this->timed('AI 지우기', fn () => $this->inpaint($job, $out, $aiRects, $p, $at, $span, $log));
            $at += $span;
        }
        // the moving window comes after the erasers (they read the full frame) and before
        // expand/restore/RIFE, which then work on the smaller reframed picture
        if ($face && $fmt !== 'gif') {
            $this->timed('얼굴 추적', fn () => $this->faceTrack($job, $out, $face, $at, $span, $log));
            $at += $span;
        }
        if ($expand && $fmt !== 'gif') {
            $this->timed('프레임 확장', fn () => $this->outpaint($job, $out, $p, $at, $span, $log));
            $at += $span;
        }
        // restore next: RIFE then works from the cleaner frames
        if ($restore !== 'off' && $fmt !== 'gif') {
            $this->timed('AI 복원', fn () => $this->restore($job, $out, $p, $at, $span, $log));
            $at += $span;
        }
        if ($smooth !== 'off' && $fmt !== 'gif') {
            $this->timed('프레임 생성', fn () => $this->interpolate($job, $out, $p, $src, $smooth, $at, $span, $log));
        }

        $desc = EditParams::summary($p, $src);
        if ($this->stageErrors) {
            // a skipped GPU stage would otherwise look like it silently did nothing
            $desc .= "\n\n[실패한 처리]\n" . implode("\n", $this->stageErrors);
        }
        $parts = [];
        foreach ($this->stageTimes as $label => $secs) $parts[] = $label . ' ' . self::secs($secs);
        $desc .= "\n\n[처리 시간]\n" . implode(' · ', $parts)
               . ' · 합계 ' . self::secs(array_sum($this->stageTimes));
        $this->media->update($resultId, ['description' => $this->resultDescription($src, $desc)]);
        $this->finishMedia($resultId, $out, $dir, $log);
        return $resultId;
    }

    /** Probe + thumbnail + filmstrip, mark ready. */
    private function finishMedia(int $id, string $file, string $dir, callable $log): void
    {
        if ($converted = MediaIntake::toVideo($dir, basename($file))) {
            $log('animated webp converted to ' . $converted);
            $this->media->update($id, ['filename' => $converted]);
            $file = $dir . '/' . $converted;
        }
        $update = ['status' => 'ready', 'size' => filesize($file), 'mime' => mime_content_type($file) ?: null];
        if ($meta = Ffmpeg::probe($file)) {
            $update += $meta;
            if (in_array($meta['media_type'], ['video', 'image'], true) && Ffmpeg::thumbnail($file, $dir . '/thumb.jpg', $meta['duration'])) $update['has_thumb'] = 1;
            if ($meta['media_type'] === 'video' && $meta['duration']) Ffmpeg::filmstrip($file, $dir . '/strip2.jpg', (float) $meta['duration']);
        }
        $this->media->update($id, $update);
        MediaIntake::relax($dir);
    }

    /** Reasons a GPU stage was skipped, recorded on the result so the user sees them. */
    private array $stageErrors = [];

    /** runImport found the link in the library and downloaded nothing. */
    private bool $sameLink = false;

    /** The import whose X conversion is running: its bar goes on from 60% with the conversion. 0 = none. */
    private int $parentJob = 0;

    /** Wall-clock seconds per stage, reported on the result. */
    private array $stageTimes = [];

    /** Repaint quality: processing size and how much temporal context ProPainter gets. */
    private const ERASE_QUALITY = [
        'fast'   => ['long' => 384, 'neighbor' => 6,  'subvideo' => 40, 'raft' => 8,  'ref' => 12],
        'normal' => ['long' => 512, 'neighbor' => 10, 'subvideo' => 60, 'raft' => 12, 'ref' => 10],
        'fine'   => ['long' => 768, 'neighbor' => 10, 'subvideo' => 80, 'raft' => 20, 'ref' => 6],
    ];

    /** @return string[] extra argv for bin/inpaint.py */
    private function eraseArgs(array $p): array
    {
        $q = self::ERASE_QUALITY[$p['erase']['quality'] ?? 'normal'] ?? self::ERASE_QUALITY['normal'];
        return ['--proc-long', (string) $q['long'], '--neighbor', (string) $q['neighbor'],
                '--subvideo', (string) $q['subvideo'], '--raft_iter', (string) $q['raft'],
                '--ref-stride', (string) $q['ref']];
    }

    /** Runs $fn, recording how long it took under $label. */
    private function timed(string $label, callable $fn): void
    {
        $t0 = microtime(true);
        $fn();
        $this->stageTimes[$label] = ($this->stageTimes[$label] ?? 0) + (microtime(true) - $t0);
    }

    private static function secs(float $s): string
    {
        $s = (int) round($s);
        return $s >= 60 ? intdiv($s, 60) . '분 ' . ($s % 60) . '초' : $s . '초';
    }

    /** Turns a helper's stderr into one line a person can act on. */
    private function stageError(string $label, string $stderr): void
    {
        $why = match (true) {
            str_contains($stderr, 'out of memory')        => 'GPU 메모리가 부족했습니다. 해상도를 낮추거나 구간을 짧게 잘라 다시 시도해 주세요.',
            str_contains($stderr, 'cuda not available')   => 'GPU를 사용할 수 없습니다.',
            str_contains($stderr, 'not installed')        => '서버에 모델이 설치되어 있지 않습니다.',
            str_contains($stderr, 'no face at point')     => '지정한 위치에서 얼굴을 찾지 못했습니다. 얼굴이 정면에 가깝게 보이는 프레임에서 얼굴 가운데를 다시 지정해 주세요.',
            default                                       => '처리 중 오류가 났습니다.',
        };
        $this->stageErrors[] = $label . ': ' . $why;
    }

    /**
     * Rotation and flips, first in the chain and in that order; the editor's preview
     * composes them the same way.
     */
    /** The frame the edit coordinates live in: the source after rotation. */
    private static function frameSize(array $p, array $src): array
    {
        $w = (int) $src['width'];
        $h = (int) $src['height'];
        $r = (int) ($p['transform']['rotate'] ?? 0);
        return ($r === 90 || $r === 270) ? [$h, $w] : [$w, $h];
    }

    private static function transformFilters(array $t): array
    {
        // rotate first, then flip: a flip mirrors what the editor already shows rotated
        $out = match ((int) ($t['rotate'] ?? 0)) {
            90      => ['transpose=1'],            // clockwise
            180     => ['transpose=1', 'transpose=1'],
            270     => ['transpose=2'],            // counter-clockwise
            default => [],
        };
        if (! empty($t['flipH'])) $out[] = 'hflip';
        if (! empty($t['flipV'])) $out[] = 'vflip';
        return $out;
    }

    /** @return string[] argv */
    public function buildEditCommand(string $src, string $out, array $p, array $srcMeta): array
    {
        $fmt      = $p['output']['format'];
        $aFmt     = $p['output']['audio'] ?? ($p['keepAudio'] ? 'auto' : 'none');
        // a background track replaces the source audio: the source's audio streams are left out
        $bgm = null;
        if (! empty($p['output']['bgm']) && $aFmt !== 'none' && $fmt !== 'gif') {
            $row = (new \App\Models\BgmModel())->find((int) $p['output']['bgm']);
            if ($row && is_file(\App\Models\BgmModel::path($row))) $bgm = \App\Models\BgmModel::path($row);
        }
        $hasAudio = $bgm === null && ! empty($srcMeta['acodec']) && $aFmt !== 'none' && $fmt !== 'gif';
        $f        = [];
        $vin = []; $ain = [];
        $inputs = [$src];   // ffmpeg inputs: this video, then the other videos its clips come from
        if (! empty($p['clips'])) {
            // the editor's track: pieces of several videos in play order. Another video's picture is fitted inside
            // this one's frame with black bars and brought to its frame rate, a clip without sound gets silence
            $rows = $this->media->clipPool($p, $srcMeta);
            $idx  = [(int) $srcMeta['id'] => 0];
            $meta = [(int) $srcMeta['id'] => $srcMeta];
            foreach ($rows as $id => $row) {
                $path = MediaModel::dir($row) . '/' . $row['filename'];
                if (! is_file($path)) throw new \RuntimeException('끼워 넣은 영상 파일이 없습니다 (#' . $id . ')');
                $idx[(int) $id] = count($inputs); $meta[(int) $id] = $row; $inputs[] = $path;
            }
            $mixed = count($inputs) > 1;
            $anyAudio = (bool) array_filter($p['clips'], static fn ($c) => ! empty($meta[(int) $c['m']]['acodec']));
            $hasAudio = $bgm === null && $anyAudio && $aFmt !== 'none' && $fmt !== 'gif';
            $W = (int) $srcMeta['width']; $H = (int) $srcMeta['height'];
            $fps = min(60, (float) ($srcMeta['fps'] ?: 30));
            $withTr = (bool) array_filter($p['clips'], static fn ($c) => ! empty($c['tr']));
            foreach ($p['clips'] as $i => $c) {
                if (! isset($idx[(int) $c['m']])) throw new \RuntimeException('끼워 넣은 영상을 찾을 수 없습니다 (#' . $c['m'] . ')');
                $k = $idx[(int) $c['m']];
                $fit = $mixed ? sprintf(',scale=%d:%d:force_original_aspect_ratio=decrease,pad=%d:%d:(ow-iw)/2:(oh-ih)/2:black,setsar=1,fps=%.3f,format=yuv420p', $W, $H, $W, $H, $fps) : '';
                // xfade wants both sides at one rate, format and time base
                if ($withTr) $fit .= ($mixed ? '' : sprintf(',setsar=1,fps=%.3f,format=yuv420p', $fps)) . ',settb=AVTB';
                $f[] = sprintf('[%d:v]trim=start=%.3f:end=%.3f,setpts=PTS-STARTPTS%s[v%d]', $k, $c['s'], $c['e'], $fit, $i);
                $vin[] = "[v{$i}]";
                if ($hasAudio) {
                    $f[] = ! empty($meta[(int) $c['m']]['acodec'])
                        ? sprintf('[%d:a]atrim=start=%.3f:end=%.3f,asetpts=PTS-STARTPTS,aformat=sample_rates=48000:channel_layouts=stereo[a%d]', $k, $c['s'], $c['e'], $i)
                        : sprintf('anullsrc=r=48000:cl=stereo,atrim=0:%.3f[a%d]', $c['e'] - $c['s'], $i);
                    $ain[] = "[a{$i}]";
                }
            }
            $n = count($p['clips']);
        } else {
        $n = count($p['keep']);
        foreach ($p['keep'] as $i => [$s, $e]) {
            $f[] = sprintf('[0:v]trim=start=%.3f:end=%.3f,setpts=PTS-STARTPTS[v%d]', $s, $e, $i);
            $vin[] = "[v{$i}]";
            if ($hasAudio) {
                $f[] = sprintf('[0:a]atrim=start=%.3f:end=%.3f,asetpts=PTS-STARTPTS[a%d]', $s, $e, $i);
                $ain[] = "[a{$i}]";
            }
        }
        }
        if (! empty($withTr)) {
            // clips joined two at a time: a transition overlaps them (xfade / acrossfade), a plain cut concatenates
            $accV = $vin[0]; $accA = $hasAudio ? $ain[0] : null;
            $len = $p['clips'][0]['e'] - $p['clips'][0]['s'];
            for ($i = 1; $i < $n; $i++) {
                $c = $p['clips'][$i]; $cl = $c['e'] - $c['s'];
                $last = $i === $n - 1;
                $ov = $last ? '[vc]' : "[xv{$i}]"; $oa = $last ? '[ac]' : "[xa{$i}]";
                if (! empty($c['tr'])) {
                    $d = (float) $c['tr']['d'];
                    $f[] = sprintf('%s%sxfade=transition=%s:duration=%.3f:offset=%.3f%s', $accV, $vin[$i], $c['tr']['t'], $d, max(0, $len - $d), $ov);
                    if ($hasAudio) $f[] = sprintf('%s%sacrossfade=d=%.3f%s', $accA, $ain[$i], $d, $oa);
                    $len += $cl - $d;
                } else {
                    $f[] = $accV . $vin[$i] . 'concat=n=2:v=1:a=0' . $ov;
                    if ($hasAudio) $f[] = $accA . $ain[$i] . 'concat=n=2:v=0:a=1' . $oa;
                    $len += $cl;
                }
                $accV = $ov; $accA = $oa;
            }
            if ($n === 1) {
                $f[] = $vin[0] . 'null[vc]';
                if ($hasAudio) $f[] = $ain[0] . 'anull[ac]';
            }
        } elseif ($hasAudio) {
            $pairs = '';
            for ($i = 0; $i < $n; $i++) $pairs .= $vin[$i] . $ain[$i];
            $f[] = $pairs . "concat=n={$n}:v=1:a=1[vc][ac]";
        } else {
            $f[] = implode('', $vin) . "concat=n={$n}:v=1:a=0[vc]";
        }

        // video chain
        $v = '[vc]';
        $chain = self::transformFilters($p['transform'] ?? []);
        if ($p['crop']) {
            $c = $p['crop'];
            $chain[] = "crop={$c['w']}:{$c['h']}:{$c['x']}:{$c['y']}";
        }
        // masks are in source coordinates; after crop, shift them
        $ox = $p['crop']['x'] ?? 0; $oy = $p['crop']['y'] ?? 0;
        $label = 'vc';
        if ($chain) {
            $f[] = '[vc]' . implode(',', $chain) . '[v1]';
            $label = 'v1';
        }
        $mi = 0;
        foreach ($p['masks'] as $m) {
            if ($m['style'] === 'track') {
                continue;   // handled after the encode, by the tracker + inpainting pass
            }
            $x = $m['x'] - $ox; $y = $m['y'] - $oy;
            if ($m['style'] === 'ai') {
                continue;   // handled after the encode, by the inpainting pass
            }
            if ($m['style'] === 'fill') {
                // delogo interpolates the box from its border, so it needs one pixel of margin
                [$frameW, $frameH] = self::frameSize($p, $srcMeta);
                $fw = (int) ($p['crop']['w'] ?? $frameW);
                $fh = (int) ($p['crop']['h'] ?? $frameH);
                $dx = max(1, min($fw - 3, $x));
                $dy = max(1, min($fh - 3, $y));
                $dw = max(1, min($fw - $dx - 1, $m['w']));
                $dh = max(1, min($fh - $dy - 1, $m['h']));
                $f[] = "[{$label}]delogo=x={$dx}:y={$dy}:w={$dw}:h={$dh}[vm{$mi}]";
                $label = "vm{$mi}"; $mi++;
                continue;
            }
            if ($m['style'] === 'blur') {
                $f[] = "[{$label}]split[mb{$mi}][mm{$mi}]";
                $f[] = "[mm{$mi}]crop={$m['w']}:{$m['h']}:{$x}:{$y},boxblur=luma_radius=min(h\\,w)/12:luma_power=2[mr{$mi}]";
                $f[] = "[mb{$mi}][mr{$mi}]overlay={$x}:{$y}[vm{$mi}]";
            } else {
                $f[] = "[{$label}]drawbox=x={$x}:y={$y}:w={$m['w']}:h={$m['h']}:color=black@1:t=fill[vm{$mi}]";
            }
            $label = "vm{$mi}"; $mi++;
        }
        // layers, lowest first: text is drawn, an effect changes everything under it (video, lower layers) for its time.
        // Times follow the kept segments, because by this point the cut pieces are already concatenated
        [$frameW, $frameH] = self::frameSize($p, $srcMeta);
        $fw = (int) ($p['crop']['w'] ?? $frameW); $fh = (int) ($p['crop']['h'] ?? $frameH);
        $si = 0;
        $assetIn = [];   // extra ffmpeg inputs: the asset files, after the videos and the music
        $assetModel = null;
        foreach ($p['subtitles'] ?? [] as $li => $sub) {
            foreach ($sub['cues'] as $ci => $cue) {
                $span = [$this->timelinePos($p, $cue['start']), $this->timelinePos($p, $cue['end'])];
                if (($cue['kind'] ?? '') === 'asset') {
                    $assetModel ??= new \App\Models\AssetModel();
                    $row  = $assetModel->find((int) $cue['a']);
                    $path = $row ? \App\Models\AssetModel::renderPath($row) : '';
                    if (! $row || ! is_file($path) || $span[1] - $span[0] < 0.05) continue;
                    // a picture is held, a gif or a clip is looped, for as long as the item runs
                    $opt = match ($row['kind']) { 'video' => ['-stream_loop', '-1'], 'gif' => ['-ignore_loop', '0'], default => ['-loop', '1'] };
                    $in  = count($inputs) + ($bgm !== null ? 1 : 0) + count($assetIn);
                    $assetIn[] = array_merge($opt, ['-i', $path]);
                    $aw = max(2, (int) $cue['w']);
                    $ah = max(2, (int) round($aw * (int) $row['height'] / max(1, (int) $row['width'])));
                    $f[] = sprintf('[%d:v]trim=duration=%.3f,setpts=PTS-STARTPTS+%.3f/TB,scale=%d:%d,format=rgba%s[as%d]', $in, $span[1] - $span[0],
                                   $span[0], $aw, $ah, $cue['opacity'] < 1 ? sprintf(',colorchannelmixer=aa=%.2f', $cue['opacity']) : '', $si);
                    $ax = (int) $cue['x'] - intdiv($aw, 2); $ay = (int) $cue['y'] - intdiv($ah, 2);
                    $base = $label;
                    if (! empty($cue['track']['pts'])) {
                        // pinned to a tracked spot: the place changes frame by frame through overlay's x / y commands.
                        // The points are on the uncropped frame, the overlay on the cropped one
                        $t = $cue['track']; $lines = []; $last = null;
                        foreach ($t['pts'] as $q) {
                            $x = (int) $q[1] - $ox + (int) $t['ox'] - intdiv($aw, 2); $y = (int) $q[2] - $oy + (int) $t['oy'] - intdiv($ah, 2);
                            if ($last === null) { $ax = $x; $ay = $y; }
                            if ($last !== [$x, $y]) $lines[] = sprintf('%.3f overlay@as%d x %d, overlay@as%d y %d;', $this->timelinePos($p, min($cue['end'], $cue['start'] + (float) $q[0])), $si, $x, $si, $y);
                            $last = [$x, $y];
                        }
                        $cmd = rtrim(dirname($out), '/') . sprintf('/asset%d_%d.cmd', $li, $ci);
                        if ($lines && @file_put_contents($cmd, implode("\n", $lines) . "\n") !== false) {
                            $f[] = sprintf("[%s]sendcmd=f='%s'[sc%d]", $label, str_replace(['\\', ':', "'"], ['\\\\', '\\:', "\\'"], $cmd), $si);
                            $base = 'sc' . $si;
                        }
                    }
                    $on = sprintf("enable='between(t,%.3f,%.3f)'", $span[0], $span[1]);
                    if ($cue['blend'] === 'normal') {
                        $f[] = sprintf('[%s][as%d]overlay@as%d=x=%d:y=%d:%s[vs%d]', $base, $si, $si, $ax, $ay, $on, $si);
                    } else {
                        // screen / add: the asset on black the size of the frame, mixed in RGB (black changes nothing,
                        // which is what an effect clip shot on black needs)
                        $f[] = sprintf('[%s]split[am%d][an%d]', $base, $si, $si);
                        $f[] = sprintf('[an%d]drawbox=x=0:y=0:w=iw:h=ih:color=black:t=fill[ak%d]', $si, $si);
                        $f[] = sprintf('[ak%d][as%d]overlay@as%d=x=%d:y=%d:%s,format=gbrp[ao%d]', $si, $si, $si, $ax, $ay, $on, $si);
                        $f[] = sprintf('[am%d]format=gbrp[ar%d]', $si, $si);
                        $f[] = sprintf('[ar%d][ao%d]blend=all_mode=%s:%s[vs%d]', $si, $si, $cue['blend'] === 'add' ? 'addition' : 'screen', $on, $si);
                    }
                    $label = 'vs' . $si; $si++;
                    continue;
                }
                if (($cue['kind'] ?? '') === 'fx') {
                    $fx = self::effectFilter($cue['fx'], $span[0], $span[1], $fw, $fh);
                    if ($fx === null) continue;
                    $f[] = "[{$label}]split[fa{$si}][fb{$si}]";
                    $f[] = "[fb{$si}]{$fx}[fc{$si}]";
                    $f[] = sprintf("[fa%d][fc%d]overlay=0:0:enable='between(t,%.3f,%.3f)'[vs%d]", $si, $si, $span[0], $span[1], $si);
                    $label = 'vs' . $si; $si++;
                    continue;
                }
                // a design can need two passes: the halo first, the text over it
                foreach ($this->subtitleStyle($sub, $cue) as $pass) {
                    $draw = $this->drawtext($pass, $p['crop'], dirname($out),
                                            sprintf('sub%d_%d.txt', $li, $ci), $span);
                    if ($draw === 'null') continue;
                    $f[] = '[' . $label . ']' . $draw . '[vs' . $si . ']';
                    $label = 'vs' . $si; $si++;
                }
            }
        }
        // watermark: drawn over the layers, before speed/scale so the position stays in source pixels
        if (! empty($p['watermark'])) {
            $f[] = '[' . $label . ']' . $this->drawtext($p['watermark'], $p['crop'], dirname($out)) . '[vw]';
            $label = 'vw';
        }
        $post = [];
        // clean up compression noise first, then sharpen: the other order amplifies the noise
        $sharpen = $p['enhance']['sharpen'] ?? 'off';
        if ($sharpen !== 'off') {
            if (! empty($p['enhance']['denoise'])) $post[] = 'hqdn3d=2:1:3:3';
            $post[] = 'cas=strength=' . match ($sharpen) { 'low' => '0.25', 'high' => '0.75', default => '0.45' };
        }
        if ($p['speed'] != 1.0) {
            $post[] = sprintf('setpts=PTS/%.4f', $p['speed']);
            if (! empty($srcMeta['fps'])) {
                // Slowing down spreads the real frames apart. Left alone, ffmpeg pads the gaps
                // with duplicates and RIFE then interpolates between identical frames, which
                // looks exactly as choppy as no smoothing at all. Pinning the rate to the
                // thinned one keeps only the real frames for RIFE to fill in afterwards.
                $post[] = ($p['smooth'] ?? 'off') === 'slow' && $p['speed'] < 1
                    ? sprintf('fps=%.6f', max(0.1, (float) $srcMeta['fps'] * $p['speed']))
                    : sprintf('fps=%.3f', min(60, (float) $srcMeta['fps']));
            }
        }
        if ($p['output']['height'] > 0) $post[] = "scale=-2:'min(ih,{$p['output']['height']})'";
        if ($fmt === 'gif') {
            $post[] = 'fps=15';
            $f[] = "[{$label}]" . implode(',', $post) . ",split[g1][g2];[g1]palettegen=stats_mode=diff[pal];[g2][pal]paletteuse=dither=bayer:bayer_scale=5:diff_mode=rectangle[vout]";
        } else {
            $post[] = 'format=yuv420p';
            $f[] = "[{$label}]" . implode(',', $post) . '[vout]';
        }
        // audio chain
        if ($hasAudio) {
            $a = [];
            $sp = $p['speed'];
            while ($sp < 0.5) { $a[] = 'atempo=0.5'; $sp /= 0.5; }
            while ($sp > 2.0) { $a[] = 'atempo=2.0'; $sp /= 2.0; }
            if (abs($sp - 1.0) > 0.001) $a[] = sprintf('atempo=%.4f', $sp);
            $f[] = '[ac]' . ($a ? implode(',', $a) : 'anull') . '[aout]';
        }
        // background music: input 1 looped, at normal speed whatever the video speed, cut to the
        // output length with a short fade-out
        if ($bgm !== null) {
            $dur  = max(0.1, EditParams::outputDuration($p));
            $fade = min(1.5, $dur / 2);
            $f[] = sprintf('[%d:a]atrim=0:%.3f,asetpts=PTS-STARTPTS,afade=t=out:st=%.3f:d=%.3f,aresample=48000[aout]', count($inputs), $dur, $dur - $fade, $fade);
            $hasAudio = true;
        }

        $bin  = Ffmpeg::bin('ffmpeg');
        $args = [$bin, '-y', '-v', 'error', '-nostats', '-progress', 'pipe:1'];
        foreach ($inputs as $in) array_push($args, '-i', $in);
        if ($bgm !== null) array_push($args, '-stream_loop', '-1', '-i', $bgm);
        foreach ($assetIn as $a) array_push($args, ...$a);
        array_push($args, '-filter_complex', implode(';', $f), '-map', '[vout]');
        if ($hasAudio) { $args[] = '-map'; $args[] = '[aout]'; } else { $args[] = '-an'; }
        if ($bgm !== null) $args[] = '-shortest';

        $hq = $p['output']['quality'] === 'high';
        switch ($fmt) {
            case 'mp4':
                if (Ffmpeg::hasNvenc()) {
                    array_push($args, '-c:v', 'h264_nvenc', '-preset', 'p5', '-tune', 'hq', '-rc', 'vbr', '-cq', $hq ? '21' : '26', '-b:v', '0', '-maxrate', $hq ? '20M' : '8M', '-bufsize', '40M', '-profile:v', 'high');
                } else {
                    array_push($args, '-c:v', 'libx264', '-preset', 'medium', '-crf', $hq ? '19' : '24', '-profile:v', 'high');
                }
                if ($hasAudio) array_push($args, ...$this->audioArgs($aFmt, 'aac'));
                array_push($args, '-movflags', '+faststart');
                break;
            case 'webm':
                array_push($args, '-c:v', 'libvpx-vp9', '-crf', $hq ? '30' : '36', '-b:v', '0', '-row-mt', '1', '-deadline', 'good', '-cpu-used', '2');
                if ($hasAudio) array_push($args, ...$this->audioArgs($aFmt, 'opus'));
                break;
            case 'gif':
                break;
        }
        $args[] = $out;
        return $args;
    }

    /**
     * The filter chain of a layer effect, run on a copy of the picture that is laid over it between $s and $e.
     * Every chain keeps the frame size ($W x $H), so the copy fits exactly; t is the output clock.
     */
    private static function effectFilter(string $fx, float $s, float $e, int $W, int $H): ?string
    {
        $d = max(0.05, $e - $s);
        $u = sprintf('min(1,max(0,(t-%.3f)/%.3f))', $s, $d);   // 0 -> 1 across the item
        $zoom = static fn (string $z): string => sprintf("scale=w='trunc(iw*(%s)/2)*2':h='trunc(ih*(%s)/2)*2':eval=frame,crop=%d:%d", $z, $z, $W, $H);
        $chain = match ($fx) {
            'shake'    => sprintf("scale=trunc(iw*1.08/2)*2:trunc(ih*1.08/2)*2,crop=%d:%d:x='(iw-ow)/2*(1+sin(t*41))':y='(ih-oh)/2*(1+cos(t*37))'", $W, $H),
            'zoomin'   => $zoom("1+0.3*{$u}"),
            'zoomout'  => $zoom("1.3-0.3*{$u}"),
            'pulse'    => $zoom(sprintf('1+0.12*abs(sin(PI*2*(t-%.3f)))', $s)),
            'flash'    => sprintf("eq=brightness='0.9*max(0,1-(t-%.3f)/%.3f)':eval=frame", $s, min($d, 0.6)),
            'blackin'  => "eq=brightness='-1+{$u}':eval=frame",
            'blackout' => "eq=brightness='-{$u}':eval=frame",
            'bw'       => 'hue=s=0',
            'sepia'    => 'colorchannelmixer=.393:.769:.189:0:.349:.686:.168:0:.272:.534:.131',
            'invert'   => 'negate',
            'blur'     => 'boxblur=12:2',
            'glitch'   => 'rgbashift=rh=-12:bh=12:gv=3,noise=alls=18:allf=t',
            'vhs'      => 'eq=saturation=1.5:contrast=1.08,noise=alls=26:allf=t+u,rgbashift=rh=5:bh=-5,vignette=PI/5',
            'vignette' => 'vignette=PI/4',
            default    => null,
        };
        return $chain === null ? null : $chain . ',format=yuv420p';
    }

    /** ffmpeg arguments for the chosen audio codec; 'auto' takes the container's default. */
    private function audioArgs(string $audio, string $fallback): array
    {
        return match ($audio === 'auto' ? $fallback : $audio) {
            'mp3'   => ['-c:a', 'libmp3lame', '-b:a', '192k'],
            'opus'  => ['-c:a', 'libopus', '-b:a', '128k'],
            default => ['-c:a', 'aac', '-b:a', '160k'],
        };
    }

    /**
     * Builds a drawtext filter for the watermark. The text goes through a file
     * (textfile=) so Korean, quotes, colons and % never hit filtergraph escaping.
     * Coordinates are in cropped-frame pixels.
     */
    /** Source seconds -> seconds on the concatenated (pre-speed) timeline. */
    private function timelinePos(array $p, float $t): float
    {
        $elapsed = 0.0;
        foreach ($p['keep'] as [$ks, $ke]) {
            if ($t < $ks) break;
            $elapsed += ($t <= $ke ? $t - $ks : $ke - $ks);
            if ($t <= $ke) break;
        }
        return round($elapsed, 3);
    }

    /**
     * Turns a subtitle layer's template into drawtext option sets, one per pass.
     * Most designs need a single pass; the glow ones lay a wide, faint halo in the
     * text colour underneath and draw the text on top of it.
     */
    private function subtitleStyle(array $sub, array $cue): array
    {
        $sub  = array_merge($sub, $cue['style'] ?? []);   // one line's own look wins over the layer's
        $text = $cue['text'];
        // array_merge, not +: the template's colour has to win over the layer's own
        $pass = static fn (string $style, string $color, float $opacity = 1.0, float $halo = 0.0): array
            => array_merge($sub, ['text' => $text, 'style' => $style, 'color' => $color,
                                  'opacity' => $opacity, 'halo' => $halo]);
        $c = $sub['color'];

        return match ($sub['template']) {
            'plain'     => [$pass('shadow', $c)],
            'box'       => [$pass('box', $c)],
            'whitebox'  => [$pass('whitebox', '#111111')],
            'highlight' => [$pass('outline', '#ffd60a')],
            'heavy'     => [$pass('heavy', $c)],
            'blackbox'  => [$pass('blackbox', $c)],
            'grayline'  => [$pass('grayline', $c)],
            'glow'      => [$pass('halo', $c, 0.16, 0.24), $pass('halo', $c, 0.20, 0.16),
                            $pass('halo', $c, 0.24, 0.09), $pass('heavy', $c)],
            'softglow'  => [$pass('halo', $c, 0.10, 0.22), $pass('halo', $c, 0.18, 0.18),
                            $pass('halo', $c, 0.28, 0.14), $pass('none', $c)],
            'yellowline' => [$pass('heavy', '#ffd60a')],
            'invert'     => [$pass('whiteline', '#111111')],
            'softbox'    => [$pass('softbox', '#111111')],
            'drop'       => [$pass('drop', $c)],
            'neon'       => [$pass('halo', $c, 0.12, 0.26), $pass('halo', $c, 0.20, 0.18),
                             $pass('halo', $c, 0.30, 0.10), $pass('none', '#ffffff')],
            default     => [$pass('outline', $c)],
        };
    }

    private function drawtext(array $w, ?array $crop, string $workDir, string $file = 'wm.txt', ?array $span = null): string
    {
        $font = \App\Libraries\Fonts::path($w['font']) ?? \App\Libraries\Fonts::path(\App\Libraries\Fonts::default());
        if (! $font) return 'null';

        $txt = rtrim($workDir, '/') . '/' . $file;
        if (@file_put_contents($txt, $w['text']) === false) return 'null';
        @chmod($txt, 0664);

        // filtergraph escaping for values: backslash, colon, quote
        $esc = static fn (string $v): string => str_replace(['\\', ':', "'"], ['\\\\', '\\:', "\\'"], $v);

        $x = (int) $w['x'];
        $y = (int) $w['y'];
        $a = (string) $w['anchor'];
        $ax = str_contains($a, 'e') ? '-text_w' : (in_array($a, ['n', 's', 'c'], true) ? '-text_w/2' : '');
        $ay = str_starts_with($a, 's') ? '-text_h' : (in_array($a, ['w', 'e', 'c'], true) ? '-text_h/2' : '');

        $op   = round((float) $w['opacity'], 3);
        $args = [
            'fontfile=' . $esc($font),
            'textfile=' . $esc($txt),
            'expansion=none',   // the text is user input: no %{...} expansion, and a literal % is fine
            'fontsize=' . (int) $w['size'],
            'fontcolor=' . $w['color'] . '@' . $op,
            'x=' . $x . $ax,
            'y=' . $y . $ay,
        ];
        switch ($w['style']) {
            case 'outline':
                $args[] = 'borderw=' . max(1, (int) round($w['size'] * 0.06));
                $args[] = 'bordercolor=black@' . $op;
                break;
            case 'box':
                $args[] = 'box=1';
                $args[] = 'boxcolor=black@' . round(min(1.0, $op * 0.55), 3);
                $args[] = 'boxborderw=' . max(4, (int) round($w['size'] * 0.28));
                break;
            case 'shadow':
                $args[] = 'shadowcolor=black@' . round(min(1.0, $op * 0.7), 3);
                $args[] = 'shadowx=' . max(1, (int) round($w['size'] * 0.05));
                $args[] = 'shadowy=' . max(1, (int) round($w['size'] * 0.05));
                break;
            case 'whitebox':
                $args[] = 'box=1';
                $args[] = 'boxcolor=white@' . $op;
                $args[] = 'boxborderw=' . max(6, (int) round($w['size'] * 0.35));
                break;
            case 'heavy':
                $args[] = 'borderw=' . max(2, (int) round($w['size'] * 0.13));
                $args[] = 'bordercolor=black@' . $op;
                break;
            case 'grayline':
                $args[] = 'borderw=' . max(1, (int) round($w['size'] * 0.05));
                $args[] = 'bordercolor=#8a8a8a@' . $op;
                break;
            case 'blackbox':
                $args[] = 'box=1';
                $args[] = 'boxcolor=black@' . $op;
                $args[] = 'boxborderw=' . max(4, (int) round($w['size'] * 0.22));
                break;
            case 'whiteline':
                $args[] = 'borderw=' . max(2, (int) round($w['size'] * 0.13));
                $args[] = 'bordercolor=white@' . $op;
                break;
            case 'softbox':
                $args[] = 'box=1';
                $args[] = 'boxcolor=white@' . round(min(1.0, $op * 0.78), 3);
                $args[] = 'boxborderw=' . max(6, (int) round($w['size'] * 0.3));
                break;
            case 'drop':
                $args[] = 'shadowcolor=black@' . round(min(1.0, $op * 0.8), 3);
                $args[] = 'shadowx=' . max(2, (int) round($w['size'] * 0.12));
                $args[] = 'shadowy=' . max(2, (int) round($w['size'] * 0.12));
                break;
            case 'halo':
                // faint borders in the text colour, widest first: as near a glow as drawtext gets
                $args[] = 'borderw=' . max(2, (int) round($w['size'] * ((float) ($w['halo'] ?? 0) ?: 0.20)));
                $args[] = 'bordercolor=' . $w['color'] . '@' . $op;
                break;
            case 'none':
                break;
        }
        if ($span !== null) {
            $args[] = sprintf('enable=between(t\\,%.3f\\,%.3f)', $span[0], $span[1]);
        }
        return 'drawtext=' . implode(':', $args);
    }

    /** Runs ffmpeg, parsing -progress output to report percent. */
    private function runWithProgress(array $args, float $expected, callable $onProgress): array
    {
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($args, $spec, $pipes, null, ['PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin']);
        if (! is_resource($proc)) return ['code' => -1, 'stderr' => 'proc_open failed'];
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $buf = ''; $stderr = ''; $last = -1; $lastAt = 0;
        while (true) {
            $buf    .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            while (($nl = strpos($buf, "\n")) !== false) {
                $line = substr($buf, 0, $nl); $buf = substr($buf, $nl + 1);
                if (str_starts_with($line, 'out_time_us=') || str_starts_with($line, 'out_time_ms=')) {
                    $us  = (float) substr($line, 12);
                    $pct = (int) max(0, min(99, floor($us / 1e6 / $expected * 100)));
                    // only upwards: while the finished file is rewritten (+faststart) ffmpeg says out_time N/A, read as 0
                    if ($pct > $last && microtime(true) - $lastAt > 0.5) { $onProgress($pct); $last = $pct; $lastAt = microtime(true); }
                }
            }
            $st = proc_get_status($proc);
            if (! $st['running']) break;
            if (Ffmpeg::aborted()) { proc_terminate($proc, 9); $stderr .= "\ncancelled"; break; }
            usleep(100000);
        }
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($proc);
        if (isset($st) && ! $st['running']) $code = $st['exitcode'];
        return ['code' => $code, 'stderr' => $stderr];
    }
}
