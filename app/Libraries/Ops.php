<?php

namespace App\Libraries;

/**
 * What MV Cut runs by itself, for the admin status bar and 설정 > 자동 기능: the worker's two switches
 * (kept in writable/ops.json), the models loaded in Ollama and the media jobs running.
 */
class Ops
{
    /** name => [group, label, what it does] */
    public const PARTS = [
        'mvcut_cleanup' => ['MV Cut', '미디어 정리', '6시간마다, 지운 항목의 남은 파일, 업로드 조각, 오래된 작업 기록 정리'],
        'worker'        => ['MV Cut', '미디어 작업', '편집/변환/가져오기 작업 처리 (꺼지면 새 작업을 받지 않고 대기열에 둠)'],
    ];
    public const HOLD_AFTER = 300;   // seconds a chat or translation model stays loaded after its last answer

    /** ['sw' => [name => bool], 'saved' => [name => bool] (the values before a pause), 'pause' => unix or 0] */
    private static function store(?array $set = null): array
    {
        $f = WRITEPATH . 'ops.json';
        if ($set !== null) { file_put_contents($f, json_encode($set), LOCK_EX); return $set; }
        $j = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return (is_array($j) ? $j : []) + ['sw' => [], 'saved' => [], 'pause' => 0];
    }

    /** A switch; on unless switched off. */
    public static function on(string $name): bool
    {
        return (bool) (self::store()['sw'][$name] ?? true);
    }

    public static function status(int $userId): array
    {
        $parts = [];
        foreach (self::PARTS as $name => [$group, $label, $about]) {
            $parts[] = ['name' => $name, 'group' => $group, 'label' => $label, 'about' => $about, 'on' => self::on($name)];
        }
        $models = [];
        $url = rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/');
        $ps  = json_decode((string) @file_get_contents($url . '/api/ps', false, stream_context_create(['http' => ['timeout' => 2]])), true);
        foreach ($ps['models'] ?? [] as $m) {
            $models[] = ['name' => $m['name'], 'vram' => round(($m['size_vram'] ?? 0) / 1e9, 1), 'size' => round(($m['size'] ?? 0) / 1e9, 1)];
        }
        $jobs = [];
        $now  = time();
        foreach (db_connect()->table('jobs')->select('id, type, progress, user_id, started_at')->where('status', 'running')->get()->getResultArray() as $j) {
            $jobs[] = ['id' => (int) $j['id'], 'type' => $j['type'], 'progress' => (int) $j['progress'], 'mine' => (int) $j['user_id'] === $userId,
                       'since' => $j['started_at'] ? $now - strtotime($j['started_at']) : null];
        }
        // 품번 검색: videos being copied without their inside tags (started by "NFO 수정")
        return ['parts' => $parts, 'models' => $models, 'jobs' => $jobs, 'paused' => self::paused(), 'tagjobs' => \App\Controllers\Avcode::tagJobs()];
    }

    /** ['since' => unix] while 일시 정지 is on, null otherwise. */
    public static function paused(): ?array
    {
        $at = (int) self::store()['pause'];
        return $at ? ['since' => $at] : null;
    }

    /** 일시 정지: both switches off (their values remembered), every model unloaded from Ollama. */
    public static function pause(): void
    {
        $s = self::store();
        foreach (array_keys(self::PARTS) as $name) {
            if (! isset($s['saved'][$name])) $s['saved'][$name] = (bool) ($s['sw'][$name] ?? true);
            $s['sw'][$name] = false;
        }
        $s['pause'] = time();
        self::store($s);
        self::unloadAll();
        \App\Libraries\AppLog::info('ops', 'pause', 'all parts paused, models unloaded');
    }

    /** 재개: every switch back to what it was before the pause. */
    public static function resume(): void
    {
        $s = self::store();
        foreach ($s['saved'] as $name => $was) $s['sw'][$name] = (bool) $was;
        $s['saved'] = [];
        $s['pause'] = 0;
        self::store($s);
        \App\Libraries\AppLog::info('ops', 'resume', 'switches restored');
    }

    public static function setSwitch(string $name, bool $on): void
    {
        if (! isset(self::PARTS[$name])) return;
        $s = self::store();
        $s['sw'][$name] = $on;
        self::store($s);
    }

    /** Unloads every model Ollama has in memory. */
    public static function unloadAll(): void
    {
        self::unloadOthers('');
    }

    /** Unloads every model but $keep (the chat's own), so it gets the memory. */
    public static function unloadOthers(string $keep): void
    {
        $url = rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/');
        $ps  = json_decode((string) @file_get_contents($url . '/api/ps', false, stream_context_create(['http' => ['timeout' => 2]])), true);
        foreach ($ps['models'] ?? [] as $m) {
            $name = (string) $m['name'];
            if ($name !== $keep && $name !== $keep . ':latest') self::unload($name);
        }
    }

    /** Unloads one model from Ollama (frees GPU / RAM; the next call that needs it loads it again). */
    public static function unload(string $model): void
    {
        $url = rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/');
        @file_get_contents($url . '/api/generate', false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => 'Content-Type: application/json', 'timeout' => 20,
            'content' => json_encode(['model' => $model, 'keep_alive' => 0])]]));
    }
}
