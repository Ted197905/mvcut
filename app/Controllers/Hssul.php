<?php

namespace App\Controllers;

use App\Libraries\Ops;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * /hssul - admin only. 한류 썰 (hallyuwire hssul.py): behind-the-scenes posts about idols and actors collected from
 * Korean and foreign communities every 30 minutes (원문 라이브러리), the ones picked here retold as a 썰 by the local
 * writer (hssul_jobs, status queued -> the model worker), and a square picture per 썰 on request (writer prompt ->
 * local MiniMax-H3-Image). Results are edited, copied or sent to the drafts with their picture.
 */
class Hssul extends BaseController
{
    public const LANGS  = ['ko' => '국내', 'ja' => '일본', 'zh' => '중화권', 'th' => '태국', 'en' => '영어권'];
    public const STYLES = ['webtoon' => '웹툰', 'photo' => '실사(얼굴 없음)', 'anime' => '애니', '3d' => '3D'];
    private const STATUS = ['queued' => ['대기', 'warn'], 'running' => ['쓰는 중', 'warn'], 'done' => ['완료', 'ok'], 'failed' => ['실패', 'bad']];
    private const IMG = ['none' => '', 'queued' => '이미지 대기', 'prompting' => '프롬프트 작성 중', 'draw' => '그리기 대기', 'drawing' => '그리는 중', 'done' => '', 'failed' => '이미지 실패'];
    private const PER = 30;

    private function t(string $table): string
    {
        return env('hallyuwire.db', 'hallyuwire') . '.' . $table;
    }

    private function post(int $id): array
    {
        $p = db_connect()->table($this->t('hssul_posts'))->where('id', $id)->get()->getRowArray();
        if (! $p) throw PageNotFoundException::forPageNotFound();
        return $p;
    }

    private function job(int $id): array
    {
        $j = db_connect()->table($this->t('hssul_jobs'))->where('id', $id)->get()->getRowArray();
        if (! $j) throw PageNotFoundException::forPageNotFound();
        return $j;
    }

    private function names(): array
    {
        return array_column(db_connect()->table($this->t('sources'))->select('id, name')->get()->getResultArray(), 'name', 'id');
    }

    /** A job as the page shows it (also the poll's answer). */
    private function present(array $j, ?array $p = null): array
    {
        $p ??= db_connect()->table($this->t('hssul_posts'))->select('id, title, title_ko, url, source_id, lang')->where('id', $j['post_id'])->get()->getRowArray();
        $meta = json_decode((string) $j['meta'], true) ?: [];
        [$label, $cls] = self::STATUS[$j['status']] ?? [$j['status'], ''];
        return [
            'id' => (int) $j['id'], 'status' => $j['status'], 'label' => $label, 'cls' => $cls,
            'title' => (string) $j['title'], 'body' => (string) $j['body'], 'reply' => (string) $j['reply'],
            'note' => (string) $j['note'], 'error' => (string) $j['error'], 'notes' => $meta['notes'] ?? [],
            'img' => $j['image_status'], 'imgLabel' => self::IMG[$j['image_status']] ?? $j['image_status'], 'imgError' => (string) $j['image_error'],
            'imgUrl' => $j['image_media_id'] ? site_url('collect/media/' . $j['image_media_id']) : '', 'imgStyle' => $j['image_style'],
            'imgPrompt' => (string) $j['image_prompt'], 'imgScene' => (string) $j['image_scene'],
            'draft' => $j['draft_id'] ? (int) $j['draft_id'] : ((int) $j['to_draft'] ? -1 : 0),
            'src' => $p ? ['id' => (int) $p['id'], 'title' => $p['title_ko'] ?: $p['title'], 'url' => $p['url'], 'lang' => self::LANGS[$p['lang']] ?? $p['lang']] : null,
            'when' => Collect::when($j['done_at'] ?: $j['created_at']),
        ];
    }

    public function index()
    {
        $db   = db_connect();
        $q    = trim((string) $this->request->getGet('q'));
        $lang = (string) $this->request->getGet('lang');
        $show = (string) ($this->request->getGet('show') ?: 'new');
        $page = max(1, (int) $this->request->getGet('page'));
        $b = $db->table($this->t('hssul_posts'))->where('dup_of', null)->whereIn('status', ['ok', 'short'])->where('deleted_at', null);
        if (isset(self::LANGS[$lang])) $b->where('lang', $lang);
        if ($show === 'new') $b->where('used_at', null)->where('picked_at', null);
        elseif ($show === 'picked') $b->where('picked_at IS NOT NULL', null, false);
        elseif ($show === 'used') $b->where('used_at IS NOT NULL', null, false);
        if ($q !== '') $b->groupStart()->like('title', $q)->orLike('title_ko', $q)->orLike('body', $q)->orLike('body_ko', $q)->groupEnd();
        $total = $b->countAllResults(false);
        $posts = $b->orderBy('id', 'DESC')->get(self::PER, ($page - 1) * self::PER)->getResultArray();
        $jobsByPost = [];
        if ($posts) {
            foreach ($db->table($this->t('hssul_jobs'))->select('id, post_id')->whereIn('post_id', array_column($posts, 'id'))->get()->getResultArray() as $r) {
                $jobsByPost[$r['post_id']][] = (int) $r['id'];
            }
        }
        $jobs = array_map(fn ($j) => $this->present($j), $db->table($this->t('hssul_jobs'))->orderBy('id', 'DESC')->get(30)->getResultArray());
        $counts = $db->query('SELECT lang, COUNT(*) n FROM ' . $this->t('hssul_posts') . " WHERE dup_of IS NULL AND status IN ('ok','short') AND deleted_at IS NULL AND used_at IS NULL AND picked_at IS NULL GROUP BY lang")->getResultArray();
        $last = $db->table($this->t('hssul_fetch'))->selectMax('fetched_at', 't')->get()->getRowArray()['t'] ?? null;
        return view('hssul/index', [
            'title' => '한류 썰', 'posts' => $posts, 'total' => $total, 'page' => $page, 'per' => self::PER, 'jobsByPost' => $jobsByPost,
            'jobs' => $jobs, 'q' => $q, 'lang' => $lang, 'show' => $show, 'names' => $this->names(),
            'counts' => array_column($counts, 'n', 'lang'), 'lastFetch' => $last,
            'pending' => (int) $db->table($this->t('hssul_posts'))->where('status', 'pending')->countAllResults(),
            'on' => ['hssul' => Ops::on('hssul'), 'hssul_ai' => Ops::on('hssul_ai')],
        ]);
    }

    /** POST /hssul/post/{id}/make  note - a 썰 job from this post */
    public function make(int $id)
    {
        $p = $this->post($id);
        if (trim((string) $p['body']) === '') return $this->fail('본문이 없는 글입니다.');
        $db = db_connect();
        $db->table($this->t('hssul_jobs'))->insert([
            'post_id' => $id, 'note' => mb_substr(trim((string) $this->request->getPost('note')), 0, 500) ?: null,
            'status' => 'queued', 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $jid = (int) $db->insertID();
        $db->table($this->t('hssul_posts'))->where('id', $id)->set('picked_at', 'COALESCE(picked_at, UTC_TIMESTAMP())', false)->update();
        $msg = Ops::on('hssul_ai') ? '요청했습니다. 모델 워커가 차례대로 씁니다 (한 건에 1~2분).' : '요청은 넣었지만 "한류 썰 생성" 스위치가 꺼져 있습니다 (설정 > 자동 기능).';
        return $this->ok($msg, ['job' => $this->present($this->job($jid))]);
    }

    /** POST /hssul/post/{id}/pick - 선택 표시 on/off */
    public function pick(int $id)
    {
        $p = $this->post($id);
        db_connect()->table($this->t('hssul_posts'))->where('id', $id)->update(['picked_at' => $p['picked_at'] ? null : gmdate('Y-m-d H:i:s')]);
        return $this->ok($p['picked_at'] ? '선택을 풀었습니다.' : '선택했습니다.', ['picked' => ! $p['picked_at']]);
    }

    /** POST /hssul/post/{id}/hide */
    public function hide(int $id)
    {
        $this->post($id);
        db_connect()->table($this->t('hssul_posts'))->where('id', $id)->update(['deleted_at' => gmdate('Y-m-d H:i:s')]);
        return $this->ok('숨겼습니다.');
    }

    /** GET /hssul/status?ids=1,2 */
    public function status()
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->request->getGet('ids')))));
        $rows = $ids ? db_connect()->table($this->t('hssul_jobs'))->whereIn('id', array_slice($ids, 0, 40))->get()->getResultArray() : [];
        return $this->response->setJSON(['jobs' => array_map(fn ($j) => $this->present($j), $rows)]);
    }

    private function store(int $id): ?string
    {
        $clean = fn (string $k) => str_replace("\r", '', trim((string) $this->request->getPost($k)));
        $title = $clean('title');
        $body  = $clean('body');
        if ($title === '' || $body === '') return '첫 줄과 본문은 비울 수 없습니다.';
        if (mb_strlen($title) > 500 || mb_strlen($body) + mb_strlen($clean('reply')) > 25000) return '너무 깁니다.';
        db_connect()->table($this->t('hssul_jobs'))->where('id', $id)->update(['title' => $title, 'body' => $body, 'reply' => $clean('reply')]);
        return null;
    }

    /** POST /hssul/job/{id}/save */
    public function save(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('아직 완성되지 않은 글입니다.');
        if ($e = $this->store($id)) return $this->fail($e);
        return $this->ok('저장했습니다.');
    }

    /** POST /hssul/job/{id}/image  style - a square picture (writer prompt -> MiniMax-H3-Image); again = a new one */
    public function image(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('글이 완성된 뒤에 그립니다.');
        if (in_array($j['image_status'], ['queued', 'prompting', 'draw', 'drawing'], true)) return $this->fail('이미 그리는 중입니다.');
        if ($j['draft_id']) return $this->fail('초안으로 보낸 뒤에는 바꾸지 않습니다.');
        if ($this->request->getPost('title') !== null && ($e = $this->store($id))) return $this->fail($e);
        $style = (string) $this->request->getPost('style');
        db_connect()->table($this->t('hssul_jobs'))->where('id', $id)->update([
            'image_status' => 'queued', 'image_style' => isset(self::STYLES[$style]) ? $style : 'webtoon', 'image_error' => null, 'image_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $msg = Ops::on('hssul_ai') ? '이미지를 요청했습니다. 프롬프트 작성 후 로컬 MiniMax H3로 그립니다 (한 장에 2~3분).' : '요청은 넣었지만 "한류 썰 생성" 스위치가 꺼져 있습니다.';
        return $this->ok($msg, ['job' => $this->present($this->job($id))]);
    }

    /** POST /hssul/job/{id}/draft  with=0 (one post) | 1 (post + the ending as its reply) */
    public function draft(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('아직 완성되지 않은 글입니다.');
        if ($j['draft_id'] || (int) $j['to_draft']) return $this->fail('이미 초안으로 보냈습니다.');
        if (in_array($j['image_status'], ['queued', 'prompting', 'draw', 'drawing'], true)) return $this->fail('이미지를 그리는 중입니다. 끝난 뒤에 보내 주세요.');
        if ($this->request->getPost('title') !== null && ($e = $this->store($id))) return $this->fail($e);
        db_connect()->table($this->t('hssul_jobs'))->where('id', $id)->update(['to_draft' => $this->request->getPost('with') === '1' ? 2 : 1]);
        return $this->ok('초안으로 보냈습니다. 15초쯤 뒤 초안 메뉴의 오늘 배치에 "검토 대기"로 나타납니다' . ($j['image_media_id'] ? ' (이미지 포함).' : '.'), ['job' => $this->present($this->job($id))]);
    }

    /** POST /hssul/job/{id}/redo */
    public function redo(int $id)
    {
        $j = $this->job($id);
        if (! in_array($j['status'], ['done', 'failed'], true)) return $this->fail('지금 쓰는 중입니다.');
        if ($j['draft_id'] || (int) $j['to_draft']) return $this->fail('초안으로 보낸 글은 다시 쓰지 않습니다.');
        db_connect()->table($this->t('hssul_jobs'))->where('id', $id)->update(['status' => 'queued', 'error' => null,
            'note' => mb_substr(trim((string) $this->request->getPost('note')), 0, 500) ?: $j['note']]);
        return $this->ok('다시 씁니다.', ['job' => $this->present($this->job($id))]);
    }

    /** POST /hssul/job/{id}/delete */
    public function delete(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] === 'running' || in_array($j['image_status'], ['prompting', 'drawing'], true)) return $this->fail('지금 작업 중입니다.');
        db_connect()->table($this->t('hssul_jobs'))->where('id', $id)->delete();
        return $this->ok('삭제했습니다.');
    }

    private function ok(string $msg, array $extra = [])
    {
        if ($this->request->isAJAX()) return $this->response->setJSON(['ok' => true, 'msg' => $msg] + $extra);
        return redirect()->back()->with('flash', $msg);
    }

    private function fail(string $msg)
    {
        if ($this->request->isAJAX()) return $this->response->setJSON(['ok' => false, 'error' => $msg]);
        return redirect()->to('/hssul')->with('error', $msg);
    }
}
