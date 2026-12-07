<?php

namespace App\Controllers;

use App\Libraries\Ops;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * /fanfic - admin only. 팬픽 썰 (hallyuwire fanfic.py): fan fiction about the made-up group 노바리움 for X, written
 * by the local chat models (Gemma4 / Qwen4) inside the cast, tropes and rules fixed in fanfic.py: no real person,
 * adults only, a 15+ rating. A job is a row in hallyuwire.fanfic_jobs (status queued); the model worker writes it.
 * The direction itself (group, members, tropes and their situations, style, rules) is edited on /fanfic/config and
 * kept in hallyuwire.fanfic_store (fanfic_config, JSON; fanfic.py config()). The lists of what is read now
 * (fanfic_trends) and the model's digest of them (fanfic_suggest) are shown on the page.
 */
class Fanfic extends BaseController
{
    public const MEMBERS = ['raon' => '강라온 (27, 리더, 다정하고 선 긋는)', 'sehyuk' => '윤세혁 (26, 래퍼, 무뚝뚝한 츤데레)', 'woorim' => '백우림 (25, 댄서, 능글맞은 장난꾸러기)',
                            'giyul' => '한기율 (24, 보컬, 존댓말 모범생)', 'haesol' => '문해솔 (23, 막내, 직진 연하)'];
    public const TROPES  = ['real' => '유사연애 (일상)', 'staff' => '연예계물 (스태프)', 'campus' => '캠퍼스 재회', 'friend' => '소꿉친구', 'enemy' => '혐관에서 연인',
                            'contract' => '계약 연애', 'neighbor' => '옆집 이웃', 'secret' => '비밀 연애', 'crush' => '짝사랑, 쌍방 삽질', 'jealous' => '질투',
                            'care' => '간호와 위로', 'reunion' => '재회 (전 연인)', 'fantasy' => '판타지'];
    public const FORMS   = ['ssul' => 'X 썰 (훅 + 본문 + 답글)', 'short' => '단편 (1,200~1,800자)', 'talk' => 'TALK (메신저 대화)'];
    public const MODELS  = ['gemma' => 'Gemma4', 'qwen' => 'Qwen4'];
    public const PAIRS   = ['het' => '여주 (HL)', 'bl' => 'BL (멤버 x 멤버)', 'gl' => 'GL (여성 인물 x 여주)'];
    private const STATUS = ['queued' => ['대기', 'warn'], 'running' => ['쓰는 중', 'warn'], 'done' => ['완료', 'ok'], 'failed' => ['실패', 'bad']];

    private function t(string $table): string
    {
        return env('hallyuwire.db', 'hallyuwire') . '.' . $table;
    }

    private function store_(string $name): array
    {
        $r = db_connect()->table($this->t('fanfic_store'))->where('name', $name)->get()->getRowArray();
        return $r ? (json_decode((string) $r['value'], true) ?: []) : [];
    }

    private function put(string $name, $value): void
    {
        db_connect()->query('INSERT INTO ' . $this->t('fanfic_store') . ' (name, value, updated_at) VALUES (?, ?, UTC_TIMESTAMP()) AS n '
                            . 'ON DUPLICATE KEY UPDATE value = n.value, updated_at = n.updated_at', [$name, is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE)]);
    }

    /** The saved direction, or the one fanfic.py starts with. */
    private function cfg(): array
    {
        return $this->cfg ??= ($this->store_('fanfic_config') ?: $this->store_('fanfic_default'));
    }

    private ?array $cfg = null;

    /** [key => label] of the members and of the tropes, for the form and the cards. */
    private function lists(): array
    {
        $c = $this->cfg();
        if (empty($c['members']) || empty($c['tropes'])) return [self::MEMBERS, self::TROPES];
        $m = [];
        foreach ($c['members'] as $k => $v) $m[$k] = $v['name'] . ' (' . (($v['gender'] ?? 'm') === 'f' ? '여, ' : '') . (int) $v['age'] . ', ' . mb_strimwidth((string) $v['role'], 0, 24, '...') . ')';
        return [$m, array_map(static fn ($t) => (string) $t['label'], $c['tropes'])];
    }

    private function job(int $id): array
    {
        $j = db_connect()->table($this->t('fanfic_jobs'))->where('id', $id)->get()->getRowArray();
        if (! $j) throw PageNotFoundException::forPageNotFound();
        return $j;
    }

    /** A job as the page shows it (also the status poll's answer). */
    private function present(array $j): array
    {
        $meta = json_decode((string) $j['meta'], true) ?: [];
        [$label, $cls] = self::STATUS[$j['status']] ?? [$j['status'], ''];
        [$members, $tropes] = $this->lists();
        return [
            'id' => (int) $j['id'], 'parent' => (int) $j['parent_id'], 'status' => $j['status'], 'label' => $label, 'cls' => $cls,
            'member' => explode(' (', $members[$j['member']] ?? $j['member'])[0], 'trope' => $tropes[$j['trope']] ?? $j['trope'], 'trend' => (bool) ($j['trend'] ?? 0),
            'pairing' => ($j['pairing'] ?? 'het') === 'het' ? '' : strtoupper((string) $j['pairing']), 'partner' => explode(' (', $members[$j['partner'] ?? ''] ?? '')[0],
            'keyword' => (string) ($meta['keyword'] ?? ($j['keyword'] ?? '')), 'auto' => (bool) ($j['auto'] ?? 0),
            'form' => $j['form'], 'formName' => explode(' (', self::FORMS[$j['form']] ?? $j['form'])[0], 'model' => self::MODELS[$j['model']] ?? $j['model'],
            'note' => (string) $j['note'], 'seed' => (string) ($meta['seed'] ?? $j['seed']), 'plan' => (string) ($meta['plan'] ?? ''), 'warn' => (string) ($meta['warn'] ?? ''),
            'title' => (string) $j['title'], 'body' => (string) $j['body'], 'reply' => (string) $j['reply'], 'error' => (string) $j['error'],
            'draft' => $j['draft_id'] ? (int) $j['draft_id'] : ((int) $j['to_draft'] ? -1 : 0),
            'when' => Collect::when($j['done_at'] ?: $j['created_at']),
        ];
    }

    public function index()
    {
        $rows = db_connect()->table($this->t('fanfic_jobs'))->orderBy('id', 'DESC')->get(40)->getResultArray();
        [$members, $tropes] = $this->lists();
        $at = db_connect()->table($this->t('fanfic_store'))->where('name', 'fanfic_learn_at')->get()->getRowArray();
        return view('fanfic/index', ['title' => '팬픽 썰', 'jobs' => array_map(fn ($j) => $this->present($j), $rows), 'on' => Ops::on('fanfic'),
            'members' => $members, 'tropes' => $tropes, 'trends' => $this->store_('fanfic_trends'), 'suggest' => $this->store_('fanfic_suggest'),
            'trendOn' => Ops::on('fanfic_trend'), 'asked' => $at && (string) $at['value'] === '0',
            'auto' => $this->store_('fanfic_auto') + ['n' => 6, 'model' => 'gemma', 'form' => 'any', 'pairing' => 'any']]);
    }

    private function queued(): string
    {
        return Ops::on('fanfic') ? '요청했습니다. 모델 워커가 차례대로 씁니다 (모델을 올리는 것까지 한 편에 2~5분).'
                                 : '요청은 넣었지만 "팬픽 썰 작성" 스위치가 꺼져 있습니다 (설정 > 자동 기능).';
    }

    /** POST /fanfic/jobs  member, trope, form, model, seed, note, n (1~5; member or trope "any" = a different one each) */
    public function create()
    {
        $pick = fn (string $k, array $all) => isset($all[$v = (string) $this->request->getPost($k)]) ? $v : null;
        [$members, $tropes] = $this->lists();
        $member = $pick('member', $members);
        $trope  = $pick('trope', $tropes);
        $form   = $pick('form', self::FORMS) ?? 'ssul';
        $model  = $pick('model', self::MODELS) ?? 'gemma';
        $pair   = $pick('pairing', self::PAIRS);
        $kw     = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $this->request->getPost('keyword'))), 0, 100);
        $seed   = mb_substr(trim((string) $this->request->getPost('seed')), 0, 300);
        $note   = mb_substr(trim((string) $this->request->getPost('note')), 0, 500);
        $n      = max(1, min(5, (int) $this->request->getPost('n')));
        $db = db_connect();
        $made = [];
        $ms = array_keys($members);
        $ts = array_keys($tropes);
        shuffle($ms);
        shuffle($ts);
        $turn = random_int(0, 2);
        for ($i = 0; $i < $n; $i++) {
            $db->table($this->t('fanfic_jobs'))->insert([
                'model' => $model, 'form' => $form, 'member' => $member ?? $ms[$i % count($ms)], 'trope' => $trope ?? $ts[$i % count($ts)],
                'pairing' => $pair ?? array_keys(self::PAIRS)[($i + $turn) % 3], 'keyword' => $kw ?: null,
                'seed' => $seed ?: null, 'note' => $note ?: null, 'trend' => $this->request->getPost('trend') === '1' ? 1 : 0,
                'status' => 'queued', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $made[] = $this->present($this->job((int) $db->insertID()));
        }
        return $this->response->setJSON(['ok' => true, 'msg' => $this->queued(), 'jobs' => $made]);
    }

    /** GET /fanfic/status?ids=1,2 */
    public function status()
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->request->getGet('ids')))));
        $rows = $ids ? db_connect()->table($this->t('fanfic_jobs'))->whereIn('id', array_slice($ids, 0, 40))->get()->getResultArray() : [];
        return $this->response->setJSON(['jobs' => array_map(fn ($j) => $this->present($j), $rows)]);
    }

    /** The card's text stored. Returns an error or null. */
    private function store(int $id): ?string
    {
        $clean = fn (string $k) => str_replace("\r", '', trim((string) $this->request->getPost($k)));
        $title = $clean('title');
        $body  = $clean('body');
        if ($title === '' || $body === '') return '첫 줄(제목)과 본문은 비울 수 없습니다.';
        if (mb_strlen($title) > 500 || mb_strlen($body) + mb_strlen($clean('reply')) > 25000) return '너무 깁니다 (X 긴 글 한도 25,000자).';
        db_connect()->table($this->t('fanfic_jobs'))->where('id', $id)->update(['title' => $title, 'body' => $body, 'reply' => $clean('reply')]);
        return null;
    }

    /** POST /fanfic/{id}/save  title, body, reply */
    public function save(int $id)
    {
        if ($this->job($id)['status'] !== 'done') return $this->fail('아직 완성되지 않은 글입니다.');
        if ($e = $this->store($id)) return $this->fail($e);
        return $this->response->setJSON(['ok' => true, 'msg' => '저장했습니다.']);
    }

    /** POST /fanfic/{id}/draft  with=0 (one post) | 1 (the post and its reply as a thread) */
    public function draft(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('아직 완성되지 않은 글입니다.');
        if ($j['draft_id'] || (int) $j['to_draft']) return $this->fail('이미 초안으로 보냈습니다.');
        if ($this->request->getPost('title') !== null && ($e = $this->store($id))) return $this->fail($e);
        db_connect()->table($this->t('fanfic_jobs'))->where('id', $id)->update(['to_draft' => $this->request->getPost('with') === '1' ? 2 : 1]);
        return $this->response->setJSON(['ok' => true, 'msg' => '초안으로 보냈습니다. 15초쯤 뒤 초안 메뉴의 오늘 배치에 "검토 대기"로 나타납니다. 글 끝에 가상 인물 안내 한 줄이 붙습니다.', 'job' => $this->present($this->job($id))]);
    }

    /** POST /fanfic/{id}/redo - written again with the same request */
    public function redo(int $id)
    {
        $j = $this->job($id);
        if (! in_array($j['status'], ['done', 'failed'], true)) return $this->fail('지금 쓰는 중입니다.');
        if ($j['draft_id'] || (int) $j['to_draft']) return $this->fail('초안으로 보낸 글은 다시 쓰지 않습니다.');
        db_connect()->table($this->t('fanfic_jobs'))->where('id', $id)->update(['status' => 'queued', 'error' => null]);
        return $this->response->setJSON(['ok' => true, 'msg' => '다시 씁니다.', 'job' => $this->present($this->job($id))]);
    }

    /** POST /fanfic/{id}/next  note - the next episode: same member, trope, form and model, continuing this text */
    public function next(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('완성된 글만 이어 쓸 수 있습니다.');
        $db = db_connect();
        $db->table($this->t('fanfic_jobs'))->insert([
            'parent_id' => $id, 'model' => $j['model'], 'form' => $j['form'], 'member' => $j['member'], 'trope' => $j['trope'], 'trend' => (int) ($j['trend'] ?? 0),
            'pairing' => $j['pairing'] ?? 'het', 'partner' => $j['partner'] ?? null,
            'note' => mb_substr(trim((string) $this->request->getPost('note')), 0, 500) ?: null, 'status' => 'queued', 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return $this->response->setJSON(['ok' => true, 'msg' => '다음 화를 요청했습니다.', 'jobs' => [$this->present($this->job((int) $db->insertID()))]]);
    }

    /** POST /fanfic/{id}/delete */
    public function delete(int $id)
    {
        if ($this->job($id)['status'] === 'running') return $this->fail('지금 쓰는 중입니다.');
        db_connect()->table($this->t('fanfic_jobs'))->where('id', $id)->delete();
        return $this->response->setJSON(['ok' => true, 'msg' => '삭제했습니다.']);
    }

    /** GET /fanfic/config - the direction, to edit */
    public function config()
    {
        return view('fanfic/config', ['title' => '팬픽 썰 설정', 'cfg' => $this->cfg(), 'forms' => self::FORMS]);
    }

    /** The direction as posted, checked and trimmed. Returns [config, null] or [null, error]. */
    private function checked(array $in): array
    {
        $str = static fn ($v, int $max) => mb_substr(trim(str_replace("\r", '', (string) ($v ?? ''))), 0, $max);
        $key = static fn ($k) => preg_match('/^[a-z0-9_]{1,16}$/', (string) $k) === 1;
        $g = (array) ($in['group'] ?? []);
        $out = ['group' => ['name' => $str($g['name'] ?? '', 40), 'en' => $str($g['en'] ?? '', 40), 'agency' => $str($g['agency'] ?? '', 60),
                            'fandom' => $str($g['fandom'] ?? '', 40), 'year' => max(1, min(30, (int) ($g['year'] ?? 1)))], 'members' => [], 'tropes' => [], 'forms' => []];
        if ($out['group']['name'] === '' || $out['group']['agency'] === '' || $out['group']['fandom'] === '') return [null, '그룹 이름, 소속사, 팬덤 이름을 채워 주세요.'];
        foreach ((array) ($in['members'] ?? []) as $k => $m) {
            if (! $key($k) || ! is_array($m)) continue;
            $row = ['name' => $str($m['name'] ?? '', 20), 'gender' => ($m['gender'] ?? 'm') === 'f' ? 'f' : 'm', 'age' => (int) ($m['age'] ?? 0), 'role' => $str($m['role'] ?? '', 60),
                    'char' => $str($m['char'] ?? '', 400), 'voice' => $str($m['voice'] ?? '', 400), 'habit' => $str($m['habit'] ?? '', 300)];
            if ($row['name'] === '' || $row['char'] === '' || $row['voice'] === '') return [null, '멤버의 이름, 성격, 말투는 비울 수 없습니다.'];
            if ($row['age'] < 20 || $row['age'] > 60) return [null, $row['name'] . ': 나이는 20~60세만 됩니다 (등장인물은 모두 성인).'];
            $out['members'][$k] = $row;
        }
        foreach ((array) ($in['tropes'] ?? []) as $k => $t) {
            if (! $key($k) || ! is_array($t)) continue;
            $seeds = array_values(array_filter(array_map(static fn ($x) => $str($x, 300), (array) ($t['seeds'] ?? []))));
            $row = ['label' => $str($t['label'] ?? '', 30), 'guide' => $str($t['guide'] ?? '', 500), 'seeds' => array_slice($seeds, 0, 40)];
            if ($row['label'] === '' || $row['guide'] === '') return [null, '장르의 이름과 설명은 비울 수 없습니다.'];
            $out['tropes'][$k] = $row;
        }
        if (! $out['members'] || count($out['members']) > 12) return [null, '멤버는 1~12명이어야 합니다.'];
        if (! $out['tropes'] || count($out['tropes']) > 40) return [null, '장르는 1~40개여야 합니다.'];
        foreach (array_keys(self::FORMS) as $f) {
            $out['forms'][$f] = $str($in['forms'][$f] ?? '', 3000);
            if ($out['forms'][$f] === '') return [null, '형식 지시는 비울 수 없습니다.'];
        }
        $out['style'] = $str($in['style'] ?? '', 4000);
        $out['rules'] = $str($in['rules'] ?? '', 4000);
        if ($out['style'] === '' || $out['rules'] === '') return [null, '쓰는 법과 지켜야 하는 선은 비울 수 없습니다.'];
        return [$out, null];
    }

    /** POST /fanfic/config  config (JSON) | reset=1 */
    public function saveConfig()
    {
        if ($this->request->getPost('reset') === '1') {
            $def = $this->store_('fanfic_default');
            if (! $def) return $this->fail('처음 설정이 아직 저장되지 않았습니다 (10분 안에 생깁니다).');
            $this->put('fanfic_config', $def);
            return $this->response->setJSON(['ok' => true, 'msg' => '처음 설정으로 되돌렸습니다.', 'cfg' => $def]);
        }
        $in = json_decode((string) $this->request->getPost('config'), true);
        if (! is_array($in)) return $this->fail('설정을 읽지 못했습니다.');
        [$cfg, $err] = $this->checked($in);
        if ($err) return $this->fail($err);
        $this->put('fanfic_config', $cfg);
        return $this->response->setJSON(['ok' => true, 'msg' => '저장했습니다. 다음에 쓰는 글부터 적용됩니다.', 'cfg' => $cfg]);
    }

    /** POST /fanfic/seed  trope, text - a situation (one the trend digest offered, usually) added to a trope */
    public function seed()
    {
        $cfg = $this->cfg();
        $k = (string) $this->request->getPost('trope');
        $text = mb_substr(trim((string) $this->request->getPost('text')), 0, 300);
        if (! isset($cfg['tropes'][$k]) || $text === '') return $this->fail('장르를 골라 주세요.');
        if (in_array($text, $cfg['tropes'][$k]['seeds'], true)) return $this->fail('이미 있는 상황입니다.');
        if (count($cfg['tropes'][$k]['seeds']) >= 40) return $this->fail('이 장르의 상황이 40개입니다. 설정에서 정리해 주세요.');
        $cfg['tropes'][$k]['seeds'][] = $text;
        $this->put('fanfic_config', $cfg);
        return $this->response->setJSON(['ok' => true, 'msg' => '"' . $cfg['tropes'][$k]['label'] . '"의 출발 상황에 추가했습니다.']);
    }

    /** POST /fanfic/auto  n (texts a night, 0 = off), model, form, pairing - written by themselves between 00 and 08 */
    public function auto()
    {
        $in = fn (string $k, array $ok, string $d) => in_array($v = (string) $this->request->getPost($k), $ok, true) ? $v : $d;
        $n = max(0, min(30, (int) $this->request->getPost('n')));
        $this->put('fanfic_auto', ['n' => $n, 'model' => $in('model', array_keys(self::MODELS), 'gemma'),
            'form' => $in('form', array_keys(self::FORMS), 'any'), 'pairing' => $in('pairing', array_keys(self::PAIRS), 'any')]);
        return $this->response->setJSON(['ok' => true, 'msg' => $n ? "자동 작성: 매일 0~8시에 {$n}편을 씁니다." : '자동 작성을 껐습니다.']);
    }

    /** POST /fanfic/learn - the lists read again at the timer's next check (within 10 minutes) */
    public function learn()
    {
        $this->put('fanfic_learn_at', '0');
        return $this->response->setJSON(['ok' => true, 'msg' => '10분 안에 목록을 다시 읽고, 이어서 모델이 정리합니다.']);
    }

    private function fail(string $msg)
    {
        return $this->response->setJSON(['ok' => false, 'error' => $msg]);
    }
}
