<?php

namespace App\Controllers;

use App\Libraries\Ops;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * /fanfic - admin only. 팬픽 썰 (hallyuwire fanfic.py): fan fiction about the made-up group 노바리움 for X, written
 * by the local chat models (Gemma4 / Qwen4) inside the cast, tropes and rules fixed in fanfic.py: no real person,
 * adults only, a 15+ rating. A job is a row in hallyuwire.fanfic_jobs (status queued); the model worker writes it.
 * The keys below are fanfic.py's own (MEMBERS, TROPES, FORMS, MODELS).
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
    private const STATUS = ['queued' => ['대기', 'warn'], 'running' => ['쓰는 중', 'warn'], 'done' => ['완료', 'ok'], 'failed' => ['실패', 'bad']];

    private function t(string $table): string
    {
        return env('hallyuwire.db', 'hallyuwire') . '.' . $table;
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
        return [
            'id' => (int) $j['id'], 'parent' => (int) $j['parent_id'], 'status' => $j['status'], 'label' => $label, 'cls' => $cls,
            'member' => explode(' (', self::MEMBERS[$j['member']] ?? $j['member'])[0], 'trope' => self::TROPES[$j['trope']] ?? $j['trope'],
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
        return view('fanfic/index', ['title' => '팬픽 썰', 'jobs' => array_map(fn ($j) => $this->present($j), $rows), 'on' => Ops::on('fanfic')]);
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
        $member = $pick('member', self::MEMBERS);
        $trope  = $pick('trope', self::TROPES);
        $form   = $pick('form', self::FORMS) ?? 'ssul';
        $model  = $pick('model', self::MODELS) ?? 'gemma';
        $seed   = mb_substr(trim((string) $this->request->getPost('seed')), 0, 300);
        $note   = mb_substr(trim((string) $this->request->getPost('note')), 0, 500);
        $n      = max(1, min(5, (int) $this->request->getPost('n')));
        $db = db_connect();
        $made = [];
        $ms = array_keys(self::MEMBERS);
        $ts = array_keys(self::TROPES);
        shuffle($ms);
        shuffle($ts);
        for ($i = 0; $i < $n; $i++) {
            $db->table($this->t('fanfic_jobs'))->insert([
                'model' => $model, 'form' => $form, 'member' => $member ?? $ms[$i % count($ms)], 'trope' => $trope ?? $ts[$i % count($ts)],
                'seed' => $seed ?: null, 'note' => $note ?: null, 'status' => 'queued', 'created_at' => gmdate('Y-m-d H:i:s'),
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
            'parent_id' => $id, 'model' => $j['model'], 'form' => $j['form'], 'member' => $j['member'], 'trope' => $j['trope'],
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

    private function fail(string $msg)
    {
        return $this->response->setJSON(['ok' => false, 'error' => $msg]);
    }
}
