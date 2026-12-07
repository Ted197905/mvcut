<?php

namespace App\Controllers;

use App\Libraries\Ops as O;

/**
 * /qwen and /gemma - admin only. Chat pages for the local models (MODELS). Qwen4 (Ollama model `qwen4-ko` = AtomicChat Qwen4-35B-A3B Uncensored
 * IQ3_S + the Korean settings of kangyou04/qwen4-local-ko-patch: its system message and sampling values).
 * The page keeps the conversation in the browser; POST /qwen/chat hands it to Ollama and passes the answer through
 * as it is written (NDJSON lines, one per token batch). Nothing but chat reaches the model from here: no tools,
 * no file or shell access.
 */
class Qwen extends BaseController
{
    /** ui-config.json of the patch (2026-12-06) */
    public const SYSTEM = '모든 답변과 추가 질문은 자연스러운 한국어로만 작성하세요. 중국어(한자)나 불필요한 영어를 섞지 마세요. 핵심을 간결하고 실용적으로 답하고, 확인되지 않은 사실은 추측하지 마세요.';
    /** The chat pages, by first URL segment (/qwen, /gemma): each has its own Ollama model, defaults and saved conversation. */
    public const MODELS = [
        'qwen'  => ['model' => 'qwen4-ko', 'title' => 'Qwen4', 'desc' => 'Qwen4-35B-A3B 무검열판',
                    'note' => '한자 혼입을 줄이는 출력층 LoRA(Multilingual Fix)를 합친 모델에 한국어 전용 시스템 프롬프트와 샘플링 값이 기본으로 들어 있습니다.',
                    'defaults' => ['temperature' => 1.0, 'top_p' => 0.95, 'top_k' => 20, 'min_p' => 0.0, 'repeat_penalty' => 1.0, 'num_ctx' => 8192]],
        'gemma' => ['model' => 'gemma4-ko', 'title' => 'Gemma4', 'desc' => 'Gemma 4 26B-A4B 무검열판(huihui abliterated)',
                    'note' => 'Google 권장 샘플링 값(temperature 1.0, top_p 0.95, top_k 64)과 한국어 전용 시스템 프롬프트가 기본으로 들어 있습니다.',
                    // num_gpu: left to Ollama (31/31 layers) the 10 GB card fills up (9.9 GB with Windows' 2 GB) and no answer comes
                    // in a minute; 8 layers keep it at 6.8 GB and 4-8 tok/s (measured 2026-12-07, three runs each)
                    'num_gpu' => 8,
                    'defaults' => ['temperature' => 1.0, 'top_p' => 0.95, 'top_k' => 64, 'min_p' => 0.0, 'repeat_penalty' => 1.0, 'num_ctx' => 8192]],
    ];
    private const CTX = [4096, 8192, 16384, 32768];

    private function key(): string
    {
        $k = (string) $this->request->getUri()->getSegment(1);
        return isset(self::MODELS[$k]) ? $k : 'qwen';
    }

    private function m(): array
    {
        return self::MODELS[$this->key()];
    }

    private function url(): string
    {
        return rtrim(getenv('OLLAMA_URL') ?: 'http://localhost:11434', '/');
    }

    private function api(string $path, ?array $post = null, int $timeout = 5): ?array
    {
        $opt = ['timeout' => $timeout, 'ignore_errors' => true];
        if ($post !== null) $opt += ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode($post)];
        $r = @file_get_contents($this->url() . $path, false, stream_context_create(['http' => $opt]));
        return $r === false ? null : (json_decode($r, true) ?: []);
    }

    /** installed? what it can do (vision, thinking)? in memory now? what else is in memory? */
    private function info(): array
    {
        $model = $this->m()['model'];
        $show = $this->api('/api/show', ['model' => $model]);
        $ps   = $this->api('/api/ps');
        $loaded = array_map(static fn ($m) => (string) $m['name'], $ps['models'] ?? []);
        return [
            'up' => $ps !== null, 'installed' => $show !== null && empty($show['error']),
            'caps' => $show['capabilities'] ?? [], 'quant' => $show['details']['quantization_level'] ?? '', 'params' => $show['details']['parameter_size'] ?? '',
            'loaded' => in_array($model, $loaded, true) || in_array($model . ':latest', $loaded, true),
            'others' => array_values(array_filter($loaded, static fn ($n) => ! str_starts_with($n, $model))),
            'held' => O::held(),
        ];
    }

    public function index()
    {
        $m = $this->m();
        return view('qwen/index', ['title' => $m['title'], 'info' => $this->info(), 'system' => self::SYSTEM, 'defaults' => $m['defaults'], 'ctx' => self::CTX,
                                   'model' => $m['model'], 'key' => $this->key(), 'm' => $m]);
    }

    /** GET /qwen/state */
    public function state()
    {
        return $this->response->setJSON($this->info());
    }

    /** POST /qwen/unload - the model leaves the GPU and RAM */
    public function unload()
    {
        O::unload($this->m()['model']);
        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * POST /qwen/chat  JSON {messages: [{role, content, images?}], system, think, options}
     * Answers with Ollama's own stream: lines of {"message": {"content", "thinking"}, "done"}; {"ping": true} lines
     * while the model loads (so nginx does not give up on a silent connection); {"error": "..."} on failure.
     * The answer does not depend on the page staying connected (a phone that locks drops the connection): every line
     * also goes to writable/chat/<id>.ndjson, closed by {"end": true}, and GET /qwen/tail/<id> reads on from there.
     */
    public function chat()
    {
        $in = $this->request->getJSON(true) ?: [];
        $msgs = [];
        $system = trim((string) ($in['system'] ?? ''));
        if ($system !== '') $msgs[] = ['role' => 'system', 'content' => mb_substr($system, 0, 8000)];
        $list = array_slice(array_values((array) ($in['messages'] ?? [])), -80);
        $lastUser = null;
        foreach ($list as $k => $m) if (($m['role'] ?? '') === 'user') $lastUser = $k;
        foreach ($list as $k => $m) {
            $role = (string) ($m['role'] ?? '');
            $text = (string) ($m['content'] ?? '');
            if (! in_array($role, ['user', 'assistant'], true) || ($text === '' && empty($m['images']))) continue;
            $row = ['role' => $role, 'content' => mb_substr($text, 0, 100000)];
            if ($k === $lastUser && ! empty($m['images'])) {   // pictures go with the question being asked, not with the history
                $imgs = [];
                foreach (array_slice((array) $m['images'], 0, 4) as $b64) {
                    $b64 = preg_replace('#^data:image/[\w.+-]+;base64,#', '', (string) $b64);
                    if (strlen($b64) <= 6_000_000 && preg_match('#^[A-Za-z0-9+/=\r\n]+$#', $b64)) $imgs[] = $b64;
                }
                if ($imgs) $row['images'] = $imgs;
            }
            $msgs[] = $row;
        }
        if (! $msgs || end($msgs)['role'] !== 'user') return $this->response->setStatusCode(400)->setJSON(['error' => '보낼 내용이 없습니다.']);
        $o = (array) ($in['options'] ?? []);
        $def = $this->m()['defaults'];
        $num = static fn (string $k, float $lo, float $hi) => max($lo, min($hi, (float) ($o[$k] ?? $def[$k])));
        $ctx = (int) ($o['num_ctx'] ?? $def['num_ctx']);
        $payload = [
            'model' => $this->m()['model'], 'stream' => true, 'keep_alive' => (O::HOLD_AFTER / 60) . 'm', 'messages' => $msgs,
            'options' => ['temperature' => $num('temperature', 0, 2), 'top_p' => $num('top_p', 0.05, 1), 'top_k' => (int) $num('top_k', 1, 200),
                          'min_p' => $num('min_p', 0, 1), 'repeat_penalty' => $num('repeat_penalty', 0.8, 2),
                          'num_ctx' => in_array($ctx, self::CTX, true) ? $ctx : $def['num_ctx']],
        ];
        if (array_key_exists('think', $in)) $payload['think'] = (bool) $in['think'];
        if (isset($this->m()['num_gpu'])) $payload['options']['num_gpu'] = $this->m()['num_gpu'];

        // the question comes first: the automatic work (collector, judge, translate, drafts ...) waits from now until
        // five minutes after the answer, and the models it had loaded leave the memory for this one
        $file = $this->file((string) ($in['id'] ?? '')) ?? $this->file(bin2hex(random_bytes(8)));
        if (! is_dir(dirname($file))) @mkdir(dirname($file), 0775, true);
        foreach (glob(dirname($file) . '/*') ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old);
        $fh = fopen($file, 'wb');
        O::hold();
        sleep(3);   // the loops notice within two seconds; a request they had already sent finishes on its still loaded model
        O::unloadOthers($payload['model']);
        $hold = time();
        session_write_close();   // the answer takes minutes: other pages of the same login must not wait for it
        set_time_limit(0);
        ignore_user_abort(true);   // the page may leave and come back (tail); only 중지 (the .stop file) ends the answer
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');
        $last = microtime(true);
        $ch = curl_init($this->url() . '/api/chat');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 3600, CURLOPT_NOPROGRESS => false,
            CURLOPT_WRITEFUNCTION => static function ($ch, string $data) use (&$last, &$hold, $fh, $file) {
                fwrite($fh, $data);
                echo $data;
                flush();
                $last = microtime(true);
                if (time() - $hold >= 30) { O::hold(); $hold = time(); }   // still answering: the wait moves with it
                return is_file($file . '.stop') ? 0 : strlen($data);   // 중지: Ollama stops writing
            },
            CURLOPT_PROGRESSFUNCTION => static function () use (&$last, &$hold, $file) {
                if (time() - $hold >= 30) { O::hold(); $hold = time(); }
                if (microtime(true) - $last > 8) {
                    echo "{\"ping\":true}\n";
                    flush();
                    $last = microtime(true);
                }
                return is_file($file . '.stop') ? 1 : 0;
            },
        ]);
        $end = '';
        if (curl_exec($ch) === false && ! is_file($file . '.stop')) $end = json_encode(['error' => 'Ollama: ' . curl_error($ch)], JSON_UNESCAPED_UNICODE) . "\n";
        $end .= "{\"end\":true}\n";
        fwrite($fh, $end);
        fclose($fh);
        echo $end;
        O::hold();   // five minutes from the end of the answer; a new question starts them again
        exit;
    }

    /** Where the lines of answer <id> are kept, or null for a bad id. */
    private function file(string $id): ?string
    {
        return preg_match('/^[a-f0-9]{16}$/', $id) ? WRITEPATH . 'chat/' . $id . '.ndjson' : null;
    }

    /** POST /qwen/stop/<id> - 중지: the answer being written ends (the page leaving does not end it). */
    public function stop(string $id)
    {
        $file = $this->file($id);
        if ($file && is_file($file)) touch($file . '.stop');
        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * GET /qwen/peek/<id> - for the other pages of the site (partials/chatwatch): is answer <id> in?
     * {state: run | done | error | stop | gone, text: its first lines, held: until when the automatic work waits}
     */
    public function peek(string $id)
    {
        $file = $this->file($id);
        if (! $file || ! is_file($file)) return $this->response->setJSON(['state' => 'gone']);
        $fh = fopen($file, 'rb');
        fseek($fh, -13, SEEK_END);
        $ended = trim((string) fread($fh, 13)) === '{"end":true}';
        if (! $ended) return $this->response->setJSON(['state' => 'run']);
        if (is_file($file . '.stop')) return $this->response->setJSON(['state' => 'stop']);
        rewind($fh);
        $text = $error = '';
        while (($line = fgets($fh)) !== false) {
            $j = json_decode($line, true);
            if (isset($j['error'])) $error = (string) $j['error'];
            if (mb_strlen($text) < 600) $text .= (string) ($j['message']['content'] ?? '');
        }
        $text = trim($text);
        return $this->response->setJSON(['state' => $error !== '' ? 'error' : 'done', 'held' => O::held(),
            'text' => $error !== '' ? $error : (mb_strlen($text) > 600 ? mb_substr($text, 0, 600) . ' ...' : $text)]);
    }

    /**
     * GET /qwen/tail/<id>?line=N - the lines of answer <id> after the first N, then the new ones as they are written,
     * until {"end": true}. For a page whose connection dropped in the middle of an answer.
     */
    public function tail(string $id)
    {
        $file = $this->file($id);
        if (! $file || ! is_file($file)) return $this->response->setStatusCode(404)->setJSON(['error' => '이 답은 서버에 남아 있지 않습니다.']);
        $skip = max(0, (int) $this->request->getGet('line'));
        session_write_close();
        set_time_limit(0);
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');
        $fh = fopen($file, 'rb');
        $buf = '';
        $last = $alive = microtime(true);
        for (;;) {
            $chunk = fread($fh, 65536);
            if ($chunk !== false && $chunk !== '') {
                $buf .= $chunk;
                $alive = microtime(true);
                while (($nl = strpos($buf, "\n")) !== false) {
                    $line = substr($buf, 0, $nl + 1);
                    $buf = substr($buf, $nl + 1);
                    if (trim($line) === '') continue;
                    if ($skip > 0) { $skip--; continue; }
                    echo $line;
                    $last = microtime(true);
                    if (trim($line) === '{"end":true}') { flush(); exit; }
                }
                flush();
                continue;
            }
            if (microtime(true) - $alive > 60) {   // nothing new for a while: is its writer gone? (a model being loaded writes nothing for minutes)
                clearstatcache(true, $file);
                if (time() - filemtime($file) > 900) { echo "{\"error\":\"답을 쓰던 작업이 끝나지 않고 멈췄습니다.\"}\n{\"end\":true}\n"; flush(); exit; }
            }
            if (microtime(true) - $last > 8) { echo "{\"ping\":true}\n"; flush(); $last = microtime(true); }
            if (connection_aborted()) exit;
            usleep(300000);
        }
    }
}
