<?php

namespace App\Libraries;

/**
 * The automatic work behind MV Cut, for the admin status bar: the hallyuwire collector's parts
 * (on/off in hallyuwire.switches, what each does now in hallyuwire.activity, see ops.py there),
 * the models loaded in Ollama and the media jobs of the worker.
 */
class Ops
{
    /** name => [group, label, what it does] */
    public const PARTS = [
        'collect'   => ['수집', '목록 수집', '커뮤니티, 한류 뉴스 사이트, 뉴스 검색 목록을 소스별 주기로 읽음 (켜진 소스 수는 수집 메뉴)'],
        'detail'    => ['수집', '본문 수집', '새 글의 본문, 댓글, 사진 주소'],
        'media'     => ['수집', '사진/영상 저장', '초안 글 먼저, 최신 순'],
        'judge'     => ['모델', '뉴스 판정', 'Nemotron 3.5 Bolt (GPU 3GB)'],
        'translate' => ['모델', '번역', 'TranslateGemma 4B (GPU 3GB)'],
        'drafts'    => ['모델', '초안 작성', 'Qwen4 35B (사진 읽기는 Qwen3-VL 8B), 06/12/18시 배치 (건수는 아래 초안 배치)'],
        'drafts_06' => ['초안', '06시 배치', '아침 06시 초안 배치 (선정 + 조사 + 작성). 끄면 이 시간대 배치만 건너뜀'],
        'drafts_12' => ['초안', '12시 배치', '낮 12시 초안 배치. 끄면 이 시간대 배치만 건너뜀'],
        'drafts_18' => ['초안', '18시 배치', '저녁 18시 초안 배치. 끄면 이 시간대 배치만 건너뜀'],
        'trends'    => ['수집', '트렌드 키워드', '10분마다, 커뮤니티 제목(수집이 꺼져 있으면 목록의 제목만 직접 읽음) + 구글 트렌드, 네이트, 시그널, X 트렌드 -> AI 썰 메뉴'],
        'ssul'      => ['모델', 'AI 썰 작성', '썰은 Gemma4, 트렌드 기사는 Qwen4. AI 썰 메뉴에서 요청한 글과 자동 트렌드 썰. 쓰는 동안 수집은 대기'],
        'fanfic'    => ['모델', '팬픽 썰 작성', 'Gemma4 / Qwen4, 팬픽 썰 메뉴에서 요청한 글과 0~8시 자동 작성 (가상 그룹, HL/BL/GL, 15세 수위). 쓰는 동안 수집은 대기'],
        'fanfic_trend' => ['수집', '팬픽 트렌드', '하루 2번, 팬픽 사이트 베스트 목록(제목/소개/수치), X 팬픽 글, 커뮤니티 제목을 읽고 수치와 정리(모델)를 만듦'],
        'hnews'     => ['수집', '한류 이슈 선정', '5분마다, 수집된 한류 글을 같은 사건끼리 묶고 점수를 매김 (모델 없음) -> 한류 뉴스 메뉴'],
        'hnews_ai'  => ['모델', '한류 뉴스 작성', 'Qwen4 35B, 한류 뉴스 메뉴에서 고른 이슈만 뉴스 글/사실 기반 썰로 쓰고 자료와 대조. 쓰는 동안 수집은 대기'],
        'hssul'     => ['수집', '한류 썰 수집', '30분마다(17/47분), 국내+해외 커뮤니티 목록에서 아이돌/배우 비하인드 글 제목을 골라 본문과 번역 저장 -> 한류 썰 메뉴'],
        'hssul_ai'  => ['모델', '한류 썰 생성', 'Qwen4 35B로 고른 글을 썰로, 이미지는 Qwen 프롬프트 + 로컬 MiniMax H3 Image(ComfyUI, 그릴 때만 실행, 한 장 약 2분). 쓰는 동안 수집은 대기'],
        'xviral'    => ['X', 'X 100만+ 수집', '매일 06:40, 24시간 안에 조회 100만 넘은 X 게시물'],
        'xquote'    => ['X', 'X 인용 대상', '부계정 제한 검사 25분 뒤마다(약 50분 간격, 08~24시), 게시 2시간 안에 조회 5만 넘은 한국어 게시물 검색 (부계정)'],
        'cleanup'   => ['수집', '오래된 수집 글 정리', '1시간마다, 14일 지난 글과 파일 삭제 (사용한 글은 보존)'],
        'mvcut_cleanup' => ['MV Cut', '미디어 정리', '6시간마다, 지운 항목의 남은 파일, 업로드 조각, 오래된 작업 기록 정리'],
        'autolib'   => ['MV Cut', '자동 수집 영상 -> 라이브러리', '5분마다, TikTok/Instagram/Facebook 릴스 계정의 단일 영상을 라이브러리에 "자동"으로 복사 (있거나 지웠던 링크는 건너뜀)'],
        'worker'    => ['MV Cut', '미디어 작업', '편집/변환/가져오기 작업 처리 (꺼지면 새 작업을 받지 않고 대기열에 둠)'],
    ];
    /** switches row that marks "everything paused" (updated_at = since when). */
    private const PAUSE = '_pause';

    /** A switch read by MV Cut itself (worker housekeeping); on unless switched off. */
    public static function on(string $name): bool
    {
        try {
            $row = db_connect()->table(self::t('switches'))->where('name', $name)->get()->getRowArray();
            return $row === null || (bool) $row['enabled'];
        } catch (\Throwable $e) {
            return true;
        }
    }
    private const BUSY_MAX = 900;   // a 'busy' row older than this (seconds) is a process that died mid-step

    private static function t(string $table): string
    {
        return env('hallyuwire.db', 'hallyuwire') . '.' . $table;
    }

    public static function status(int $userId): array
    {
        $db  = db_connect();
        $sw  = array_column($db->table(self::t('switches'))->get()->getResultArray(), 'enabled', 'name');
        $act = [];
        foreach ($db->table(self::t('activity'))->get()->getResultArray() as $a) $act[$a['name']] = $a;
        $now = time();
        $parts = [];
        // the model worker's phase (hallyuwire phases.py): collect | select | drafts, with what it is on
        $ph = $act['_phase'] ?? null;
        $phase = ['name' => 'collect', 'detail' => '', 'since' => null];
        if ($ph && $ph['updated_at'] && $now - strtotime($ph['updated_at'] . ' UTC') < 90 * 60) {
            [$pn, $pd] = array_pad(explode(' ', (string) $ph['detail'], 2), 2, '');
            $phase = ['name' => $pn ?: 'collect', 'detail' => $pd, 'since' => $ph['started_at'] ? strtotime($ph['started_at'] . ' UTC') : null];
        }
        foreach (self::PARTS as $name => [$group, $label, $about]) {
            $a  = $act[$name] ?? null;
            $up = $a ? strtotime($a['updated_at'] . ' UTC') : null;
            $busy = $a && $a['state'] === 'busy' && $now - $up < self::BUSY_MAX;
            $parts[] = ['name' => $name, 'group' => $group, 'label' => $label, 'about' => $about,
                        'on' => (bool) ($sw[$name] ?? 1), 'busy' => $busy, 'detail' => (string) ($a['detail'] ?? ''),
                        'item' => $a['item_id'] ?? null,
                        'since' => $a && $a['started_at'] ? $now - strtotime($a['started_at'] . ' UTC') : null,
                        'last' => $up ? $now - $up : null];
        }
        $models = [];
        $url = rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/');
        $ps  = json_decode((string) @file_get_contents($url . '/api/ps', false, stream_context_create(['http' => ['timeout' => 2]])), true);
        foreach ($ps['models'] ?? [] as $m) {
            $models[] = ['name' => $m['name'], 'vram' => round(($m['size_vram'] ?? 0) / 1e9, 1), 'size' => round(($m['size'] ?? 0) / 1e9, 1)];
        }
        $jobs = [];
        foreach ($db->table('jobs')->select('id, type, progress, user_id, started_at')->where('status', 'running')->get()->getResultArray() as $j) {
            $jobs[] = ['id' => (int) $j['id'], 'type' => $j['type'], 'progress' => (int) $j['progress'], 'mine' => (int) $j['user_id'] === $userId,
                       'since' => $j['started_at'] ? $now - strtotime($j['started_at']) : null];
        }
        return ['parts' => $parts, 'models' => $models, 'jobs' => $jobs, 'paused' => self::paused(), 'phase' => $phase, 'held' => self::held()];
    }

    /** ['since' => unix] while 일시 정지 is on, null otherwise. */
    public static function paused(): ?array
    {
        try {
            $row = db_connect()->table(self::t('switches'))->where('name', self::PAUSE)->get()->getRowArray();
        } catch (\Throwable $e) {
            return null;
        }
        return $row && (int) $row['enabled'] ? ['since' => strtotime($row['updated_at'] . ' UTC')] : null;
    }

    /**
     * 일시 정지: every part off (each switch remembers its value in `saved`), the media worker stops taking jobs,
     * every model is unloaded from Ollama. The loops stop at their next step (the draft writer within ~15 s) and
     * leave their state in the DB, so 재개 continues where they stopped.
     */
    public static function pause(): void
    {
        $db = db_connect();
        foreach (array_keys(self::PARTS) as $name) {
            $db->query('INSERT INTO ' . self::t('switches') . ' (name, enabled, saved, updated_at) VALUES (?, 0, 1, UTC_TIMESTAMP()) '
                       . 'ON DUPLICATE KEY UPDATE saved = IF(saved IS NULL, enabled, saved), enabled = 0, updated_at = UTC_TIMESTAMP()', [$name]);
        }
        $db->query('INSERT INTO ' . self::t('switches') . ' (name, enabled, updated_at) VALUES (?, 1, UTC_TIMESTAMP()) '
                   . 'ON DUPLICATE KEY UPDATE enabled = 1, updated_at = UTC_TIMESTAMP()', [self::PAUSE]);
        self::unloadAll();
        \App\Libraries\AppLog::info('ops', 'pause', 'all parts paused, models unloaded');
    }

    /** 재개: every switch back to what it was before the pause. */
    public static function resume(): void
    {
        $db = db_connect();
        $db->query('UPDATE ' . self::t('switches') . ' SET enabled = COALESCE(saved, 1), saved = NULL, updated_at = UTC_TIMESTAMP() '
                   . 'WHERE saved IS NOT NULL AND name IN (' . implode(',', array_fill(0, count(self::PARTS), '?')) . ')', array_keys(self::PARTS));
        $db->query('UPDATE ' . self::t('switches') . ' SET enabled = 0, updated_at = UTC_TIMESTAMP() WHERE name = ?', [self::PAUSE]);
        \App\Libraries\AppLog::info('ops', 'resume', 'switches restored');
    }

    /** Unloads every model Ollama has in memory. */
    public static function unloadAll(): void
    {
        $url = rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/');
        $ps  = json_decode((string) @file_get_contents($url . '/api/ps', false, stream_context_create(['http' => ['timeout' => 2]])), true);
        foreach ($ps['models'] ?? [] as $m) self::unload((string) $m['name']);
    }

    public const DRAFT_COUNT = 20;   // drafts per batch when unset (hallyuwire HW_DRAFT_COUNT)
    public const DRAFT_FOCUS = ['hallyu' => '한류 + 연예 비율 높게', 'story' => '썰 비율 높게', 'media' => '이미지/영상 비율 높게'];

    /** 초안 배치 settings read by the collector: ['count' => ['06' => n, ...], 'focus' => [keys]]. */
    public static function draftSettings(): array
    {
        $v = [];
        try {
            $v = array_column(db_connect()->table(self::t('settings'))->get()->getResultArray(), 'value', 'name');
        } catch (\Throwable $e) {
        }
        $count = [];
        foreach (['06', '12', '18'] as $h) $count[$h] = max(1, min(300, (int) ($v['drafts_count_' . $h] ?? self::DRAFT_COUNT)));
        return ['count' => $count, 'focus' => array_values(array_intersect(array_keys(self::DRAFT_FOCUS), explode(',', (string) ($v['drafts_focus'] ?? ''))))];
    }

    public static function saveDraftSettings(array $count, array $focus): void
    {
        $set = ['drafts_focus' => implode(',', array_intersect(array_keys(self::DRAFT_FOCUS), $focus))];
        foreach (['06', '12', '18'] as $h) $set['drafts_count_' . $h] = (string) max(1, min(300, (int) ($count[$h] ?? self::DRAFT_COUNT)));
        foreach ($set as $k => $val) {
            db_connect()->query('INSERT INTO ' . self::t('settings') . ' (name, value, updated_at) VALUES (?, ?, UTC_TIMESTAMP()) '
                                . 'ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)', [$k, $val]);
        }
    }

    public static function setSwitch(string $name, bool $on): void
    {
        if (! isset(self::PARTS[$name])) return;
        db_connect()->query('INSERT INTO ' . self::t('switches') . ' (name, enabled, updated_at) VALUES (?, ?, UTC_TIMESTAMP()) '
                            . 'ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_at = VALUES(updated_at)', [$name, $on ? 1 : 0]);
    }

    /**
     * A chat with a local model (/qwen, /gemma) comes first: while the hold runs, every automatic part waits
     * (hallyuwire ops.on() answers False, the worker's automatic work is skipped), so the models they use do not take
     * the memory or the queue. It is pushed forward while an answer is written and ends HOLD_AFTER seconds after the
     * last one; the parts then carry on by themselves. settings.chat_hold_until = unix time.
     */
    public const HOLD = 'chat_hold_until';
    public const HOLD_AFTER = 300;

    public static function hold(int $seconds = self::HOLD_AFTER): int
    {
        $until = time() + $seconds;
        try {
            db_connect()->query('INSERT INTO ' . self::t('settings') . ' (name, value, updated_at) VALUES (?, ?, UTC_TIMESTAMP()) '
                                . 'ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)', [self::HOLD, (string) $until]);
        } catch (\Throwable $e) {
        }
        return $until;
    }

    /** Until when the automatic work waits for the chat (unix time), or null. */
    public static function held(): ?int
    {
        try {
            $row = db_connect()->table(self::t('settings'))->where('name', self::HOLD)->get()->getRowArray();
        } catch (\Throwable $e) {
            return null;
        }
        $until = (int) ($row['value'] ?? 0);
        return $until > time() ? $until : null;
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
