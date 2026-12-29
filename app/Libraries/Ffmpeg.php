<?php

namespace App\Libraries;

/**
 * Thin wrapper around ffprobe / ffmpeg. All arguments are passed as arrays
 * (no shell string interpolation).
 */
class Ffmpeg
{
    public static function available(): bool
    {
        return self::bin('ffprobe') !== null && self::bin('ffmpeg') !== null;
    }

    public static function bin(string $name): ?string
    {
        static $cache = [];
        if (! array_key_exists($name, $cache)) {
            $out = self::run(['which', $name]);
            $cache[$name] = ($out['code'] === 0 && trim($out['stdout']) !== '') ? trim($out['stdout']) : null;
        }
        return $cache[$name];
    }

    /**
     * True for an animated WebP. ffprobe reports these as a still image, so the container
     * is read directly: an extended (VP8X) file carrying an ANIM chunk is animated.
     */
    public static function webpAnimated(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (! $fh) return false;
        $head = (string) fread($fh, 1024);
        fclose($fh);
        return str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP'
            && substr($head, 12, 4) === 'VP8X' && str_contains($head, 'ANIM');
    }

    /** Returns normalized metadata, or null if ffprobe is unavailable/failed. */
    public static function probe(string $path): ?array
    {
        $bin = self::bin('ffprobe');
        if (! $bin) {
            return null;
        }
        $out = self::run([$bin, '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $path]);
        if ($out['code'] !== 0) {
            return null;
        }
        $j = json_decode($out['stdout'], true);
        if (! is_array($j)) {
            return null;
        }
        $v = null; $a = null;
        foreach ($j['streams'] ?? [] as $s) {
            if ($s['codec_type'] === 'video' && $v === null) $v = $s;
            if ($s['codec_type'] === 'audio' && $a === null) $a = $s;
        }
        $fmt = $j['format'] ?? [];
        $formatName = explode(',', $fmt['format_name'] ?? '')[0];
        $duration = isset($fmt['duration']) ? (float) $fmt['duration'] : null;
        $isImage = $v !== null && ($a === null) && (($duration === null || $duration < 0.05) || in_array($formatName, ['image2', 'png_pipe', 'jpeg_pipe', 'webp_pipe', 'gif'], true));
        if ($formatName === 'gif' && ($duration ?? 0) > 0.05) $isImage = false;

        $fps = null;
        if ($v && ! empty($v['avg_frame_rate']) && $v['avg_frame_rate'] !== '0/0') {
            [$n, $d] = array_pad(explode('/', $v['avg_frame_rate']), 2, 1);
            if ((float) $d > 0) $fps = round((float) $n / (float) $d, 3);
        }
        return [
            'media_type' => $v ? ($isImage ? 'image' : 'video') : ($a ? 'audio' : 'unknown'),
            'container'  => $formatName ?: null,
            'vcodec'     => $v['codec_name'] ?? null,
            'acodec'     => $a['codec_name'] ?? null,
            'width'      => $v['width'] ?? null,
            'height'     => $v['height'] ?? null,
            'duration'   => $isImage ? null : $duration,
            'fps'        => $isImage ? null : $fps,
        ];
    }

    /** Writes a 480px-wide JPEG thumbnail. Returns true on success. */
    public static function thumbnail(string $src, string $dest, ?float $duration = null): bool
    {
        $bin = self::bin('ffmpeg');
        if (! $bin) {
            return false;
        }
        $args = [$bin, '-v', 'error', '-y'];
        if ($duration !== null && $duration > 2) {
            $args[] = '-ss'; $args[] = (string) min(3, $duration / 4);
        }
        array_push($args, '-i', $src, '-frames:v', '1', '-vf', 'scale=480:-2', '-q:v', '4', $dest);
        $out = self::run($args, 60);
        return $out['code'] === 0 && is_file($dest) && filesize($dest) > 0;
    }

    /** Writes a horizontal filmstrip sprite with evenly spaced frames. Returns frame count or 0. */
    public static function filmstrip(string $src, string $dest, float $duration, int $frames = 40, int $frameW = 160): int
    {
        $bin = self::bin('ffmpeg');
        if (! $bin || $duration <= 0) {
            return 0;
        }
        $frames = max(8, min($frames, (int) ceil($duration * 2)));
        // select one frame nearest each of N evenly spaced timestamps (uniform even for sparse keyframes)
        $step = $duration / $frames * 0.95; // slightly under so frame-time quantization never leaves tiles empty
        // a long video: keyframes alone (seconds apart, against a frame every 15 s or more), a full decode ran into the limit
        $args = [$bin, '-v', 'error', '-y', ...($duration > 600 ? ['-skip_frame', 'nokey'] : []), '-i', $src,
            '-vf', sprintf("select='isnan(prev_selected_t)+gte(t-prev_selected_t\\,%.6f)',scale=%d:-2,tile=%dx1", $step, $frameW, $frames),
            '-vsync', '0', '-frames:v', '1', '-q:v', '5', $dest];
        $out = self::run($args, 600);
        return ($out['code'] === 0 && is_file($dest)) ? $frames : 0;
    }

    public static function hasNvenc(): bool
    {
        // the worker runs for days: re-check every 10 minutes, since the WSL GPU driver can break
        // (nvenc then segfaults) or come back after a WSL restart
        static $ok = null, $at = 0;
        if ($ok === null || time() - $at > 600) {
            $at = time();
            $bin = self::bin('ffmpeg');
            $out = $bin ? self::run([$bin, '-hide_banner', '-encoders']) : ['stdout' => ''];
            $ok = str_contains($out['stdout'], 'h264_nvenc') && (file_exists('/dev/dxg') || file_exists('/dev/nvidia0'))
                // listed is not enough: actually encode a few frames
                && self::run([$bin, '-v', 'error', '-f', 'lavfi', '-i', 'testsrc=d=0.2:s=256x256', '-c:v', 'h264_nvenc', '-f', 'null', '-'], 20)['code'] === 0;
        }
        return $ok;
    }

    /** Python interpreter for the bin/*.py helpers, or null when the ML libs are missing. */
    public static function python(): ?string
    {
        if (! is_dir(ROOTPATH . 'pylibs')) return null;
        foreach (['/usr/bin/python3', '/usr/local/bin/python3'] as $p) {
            if (is_executable($p)) return $p;
        }
        return null;
    }

    /**
     * Set by the worker for the job in hand: returns true when the user has cancelled it, and every
     * process loop (here, JobRunner::runPython, JobRunner::runWithProgress) then kills its child.
     * @var callable|null
     */
    public static $abort = null;

    /** Polls the abort hook at most every 2 seconds. */
    public static function aborted(): bool
    {
        static $at = 0;
        if (! self::$abort || microtime(true) - $at < 2) return false;
        $at = microtime(true);
        return (bool) (self::$abort)();
    }

    /** @param callable|null $onLine called with every complete stdout line as it arrives */
    public static function run(array $args, int $timeout = 30, array $env = [], ?callable $onLine = null, int $idle = 0): array
    {
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $env = array_merge(['PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'], $env);
        $p = proc_open($args, $spec, $pipes, null, $env);
        if (! is_resource($p)) {
            return ['code' => -1, 'stdout' => '', 'stderr' => 'proc_open failed'];
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = ''; $stderr = ''; $start = $last = time(); $len = 0; $seen = 0;
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            if ($onLine) {
                while (($nl = strpos($stdout, "\n", $seen)) !== false) { $onLine(substr($stdout, $seen, $nl - $seen)); $seen = $nl + 1; }
            }
            $st = proc_get_status($p);
            if (! $st['running']) break;
            // $idle > 0: also stopped when it has printed nothing for that many seconds
            if (strlen($stdout) + strlen($stderr) !== $len) { $len = strlen($stdout) + strlen($stderr); $last = time(); }
            if ($idle > 0 && time() - $last > $idle) { proc_terminate($p, 9); $stderr .= "\ntimeout (no progress for {$idle}s)"; break; }
            if (time() - $start > $timeout) { proc_terminate($p, 9); $stderr .= "\ntimeout"; break; }
            if (self::aborted()) { proc_terminate($p, 9); $stderr .= "\ncancelled"; break; }
            usleep(50000);
        }
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($p);
        if (isset($st) && ! $st['running']) $code = $st['exitcode'];
        return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
    }
}
