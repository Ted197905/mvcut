<?php

namespace App\Controllers;

use App\Libraries\Ops;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * /hnews - admin only. 한류 뉴스 (hallyuwire hnews.py): what the collector gathers about K-pop / Hallyu grouped into
 * issues and ranked every 5 minutes (소재). Nothing is written on its own: an issue picked here becomes a job
 * (hnews_jobs, status queued) - a news post or a fact-based 썰 - that the model worker writes from the issue's
 * collected material and checks line by line against it. Results are edited, copied or sent to the drafts.
 */
class Hnews extends BaseController
{
    public const KINDS  = ['news' => '뉴스 글', 'ssul' => '사실 기반 썰'];
    public const STYLES = ['webtoon' => '웹툰', 'photo' => '실사(얼굴 없음)', 'anime' => '애니', '3d' => '3D'];
    public const EVENTS = ['death_accident' => '부고/사고', 'controversy' => '논란', 'dating_marriage' => '열애/결혼', 'military' => '병역', 'contract' => '계약',
                           'release' => '발매/컴백', 'chart_record' => '차트/기록', 'concert_tour' => '공연', 'award' => '수상', 'casting' => '캐스팅',
                           'fashion_ad' => '화보/광고', 'sns_daily' => 'SNS'];
    private const STATUS = ['queued' => ['대기', 'warn'], 'running' => ['쓰는 중', 'warn'], 'done' => ['완료', 'ok'], 'failed' => ['실패', 'bad']];
    private const IMG = ['none' => '', 'queued' => '이미지 대기', 'prompting' => '프롬프트 작성 중', 'draw' => '그리기 대기', 'drawing' => '그리는 중', 'done' => '', 'failed' => '이미지 실패'];
    private const SRC_KIND = ['news' => '기사', 'comm' => '커뮤니티', 'back' => '지난 기사', 'behind' => '비하인드'];
    private const PER = 40;

    private function t(string $table): string
    {
        return env('hallyuwire.db', 'hallyuwire') . '.' . $table;
    }

    private function topic(int $id): array
    {
        $t = db_connect()->table($this->t('hnews_topics'))->where('id', $id)->get()->getRowArray();
        if (! $t) throw PageNotFoundException::forPageNotFound();
        return $t;
    }

    private function job(int $id): array
    {
        $j = db_connect()->table($this->t('hnews_jobs'))->where('id', $id)->get()->getRowArray();
        if (! $j) throw PageNotFoundException::forPageNotFound();
        return $j;
    }

    private function present(array $j): array
    {
        $t = db_connect()->table($this->t('hnews_topics'))->select('id, title')->where('id', $j['topic_id'])->get()->getRowArray();
        $meta = json_decode((string) $j['meta'], true) ?: [];
        [$label, $cls] = self::STATUS[$j['status']] ?? [$j['status'], ''];
        $c = $meta['counts'] ?? null;
        $mat = $c ? '자료: 기사 ' . (int) $c['news'] . ', 반응 ' . (int) $c['react'] . ((int) $c['back'] ? ', 지난 기사 ' . (int) $c['back'] : '')
                    . (! empty($c['wiki']) ? ', 위키' : '') . ((int) $c['behind'] ? ', 비하인드 ' . (int) $c['behind'] : '') : '';
        $sources = array_map(static fn ($s) => $s + ['kindLabel' => self::SRC_KIND[$s['kind'] ?? 'news'] ?? ''], json_decode((string) $j['sources'], true) ?: []);
        return [
            'id' => (int) $j['id'], 'status' => $j['status'], 'label' => $label, 'cls' => $cls, 'kind' => $j['kind'], 'kindLabel' => self::KINDS[$j['kind']] ?? $j['kind'],
            'title' => (string) $j['title'], 'body' => (string) $j['body'], 'reply' => (string) $j['reply'],
            'note' => (string) $j['note'], 'error' => (string) $j['error'], 'notes' => $meta['notes'] ?? [], 'mat' => $mat,
            'checked' => $j['status'] === 'done' ? (bool) ($meta['checked'] ?? false) : null, 'sources' => $sources,
            'img' => $j['image_status'], 'imgLabel' => self::IMG[$j['image_status']] ?? $j['image_status'], 'imgError' => (string) $j['image_error'],
            'imgUrl' => $j['image_media_id'] ? site_url('collect/media/' . $j['image_media_id']) : '', 'imgStyle' => $j['image_style'],
            'imgPrompt' => (string) $j['image_prompt'], 'imgScene' => (string) $j['image_scene'],
            'draft' => $j['draft_id'] ? (int) $j['draft_id'] : ((int) $j['to_draft'] ? -1 : 0),
            'topic' => $t ? ['id' => (int) $t['id'], 'title' => $t['title']] : null,
            'when' => Collect::when($j['done_at'] ?: $j['created_at']),
        ];
    }

    public function index()
    {
        $db   = db_connect();
        $q    = trim((string) $this->request->getGet('q'));
        $hrs  = (int) ($this->request->getGet('h') ?: 24);
        if (! in_array($hrs, [6, 24, 48, 96], true)) $hrs = 24;
        $only = (string) ($this->request->getGet('only') ?? 'multi');   // multi = 2+ sources, idol = keyword-tree idols, hot, all
        $sort = $this->request->getGet('sort') === 'new' ? 'new' : 'score';
        $page = max(1, (int) $this->request->getGet('page'));
        $b = $db->table($this->t('hnews_topics'))->where('hidden_at', null)->where('last_seen >', gmdate('Y-m-d H:i:s', time() - $hrs * 3600));
        if ($only === 'multi') $b->where('n_src >=', 2);
        elseif ($only === 'idol') $b->where('idols <>', '[]')->where('idols IS NOT NULL', null, false);
        elseif ($only === 'hot') $b->where('hot', 1);
        elseif ($only === 'news') $b->where('n_news >=', 1);
        if ($q !== '') $b->groupStart()->like('title', $q)->orLike('idols', $q)->orLike('ents', $q)->groupEnd();
        $total  = $b->countAllResults(false);
        $topics = $b->orderBy($sort === 'new' ? 'last_seen' : 'score', 'DESC')->get(self::PER, ($page - 1) * self::PER)->getResultArray();
        $made = [];
        if ($topics) {
            foreach ($db->table($this->t('hnews_jobs'))->select('id, topic_id, kind')->whereIn('topic_id', array_column($topics, 'id'))->get()->getResultArray() as $r) {
                $made[$r['topic_id']][] = ($r['kind'] === 'ssul' ? '썰 #' : '뉴스 #') . $r['id'];
            }
        }
        $jobs = array_map(fn ($j) => $this->present($j), $db->table($this->t('hnews_jobs'))->orderBy('id', 'DESC')->get(30)->getResultArray());
        $last = $db->table($this->t('hnews_topics'))->selectMax('updated_at', 't')->get()->getRowArray()['t'] ?? null;
        $col  = $db->query('SELECT COUNT(*) n, SUM(relevant) rel FROM ' . $this->t('items') . ' WHERE first_seen > UTC_TIMESTAMP() - INTERVAL 1 HOUR')->getRowArray();
        return view('hnews/index', [
            'title' => '한류 뉴스', 'topics' => $topics, 'total' => $total, 'page' => $page, 'per' => self::PER, 'made' => $made, 'jobs' => $jobs,
            'q' => $q, 'hrs' => $hrs, 'only' => $only, 'sort' => $sort, 'last' => $last, 'col' => $col,
            'on' => ['collect' => Ops::on('collect'), 'hnews' => Ops::on('hnews'), 'hnews_ai' => Ops::on('hnews_ai')],
        ]);
    }

    /** GET /hnews/topic/{id} - the issue's collected posts (articles first), for the card's "자료 보기" */
    public function items(int $id)
    {
        $this->topic($id);
        $db = db_connect();
        $names = array_column($db->table($this->t('sources'))->select('id, name')->get()->getResultArray(), 'name', 'id');
        $rows = $db->table($this->t('hnews_links') . ' l')->join($this->t('items') . ' i', 'i.id = l.item_id')
            ->select('i.id, i.source_id, i.url, i.title, i.title_ko, i.lang, i.country, i.first_seen, i.posted_at, i.views, i.comments, l.role')
            ->where('l.topic_id', $id)->where('i.deleted_at', null)->orderBy('l.role', 'DESC')->orderBy('i.id', 'DESC')->get(60)->getResultArray();
        return $this->response->setJSON(['items' => array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'role' => $r['role'], 'src' => $names[$r['source_id']] ?? $r['source_id'], 'host' => parse_url((string) $r['url'], PHP_URL_HOST) ?: '',
            'title' => $r['title_ko'] ?: $r['title'], 'orig' => $r['title_ko'] ? $r['title'] : '', 'url' => $r['url'], 'cc' => $r['country'],
            'when' => Collect::when($r['posted_at'] && $r['posted_at'] <= $r['first_seen'] ? $r['posted_at'] : $r['first_seen']),
            'views' => (int) $r['views'], 'comments' => (int) $r['comments'], 'show' => site_url('collect/' . $r['id']),
        ], $rows)]);
    }

    /** GET /hnews/pulse?after=<UTC time> - how many issues changed since the page was drawn */
    public function pulse()
    {
        $after = (string) $this->request->getGet('after');
        $n = preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $after)
            ? db_connect()->table($this->t('hnews_topics'))->where('updated_at >', $after)->where('hidden_at', null)->where('n_src >=', 2)->countAllResults() : 0;
        return $this->response->setJSON(['n' => $n]);
    }

    /** POST /hnews/topic/{id}/make  kind=news|ssul, note */
    public function make(int $id)
    {
        $this->topic($id);
        $kind = (string) $this->request->getPost('kind');
        if (! isset(self::KINDS[$kind])) $kind = 'news';
        $db = db_connect();
        $db->table($this->t('hnews_jobs'))->insert([
            'topic_id' => $id, 'kind' => $kind, 'note' => mb_substr(trim((string) $this->request->getPost('note')), 0, 500) ?: null,
            'status' => 'queued', 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $jid = (int) $db->insertID();
        $db->table($this->t('hnews_topics'))->where('id', $id)->set('picked_at', 'COALESCE(picked_at, UTC_TIMESTAMP())', false)->update();
        $msg = Ops::on('hnews_ai') ? '요청했습니다. 작성 후 자료와 한 줄씩 대조합니다 (한 건에 2~4분).' : '요청은 넣었지만 "한류 뉴스 작성" 스위치가 꺼져 있습니다 (설정 > 자동 기능).';
        return $this->ok($msg, ['job' => $this->present($this->job($jid))]);
    }

    /** POST /hnews/topic/{id}/hide */
    public function hide(int $id)
    {
        $this->topic($id);
        db_connect()->table($this->t('hnews_topics'))->where('id', $id)->update(['hidden_at' => gmdate('Y-m-d H:i:s')]);
        return $this->ok('숨겼습니다.');
    }

    /** GET /hnews/status?ids=1,2 */
    public function status()
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->request->getGet('ids')))));
        $rows = $ids ? db_connect()->table($this->t('hnews_jobs'))->whereIn('id', array_slice($ids, 0, 40))->get()->getResultArray() : [];
        return $this->response->setJSON(['jobs' => array_map(fn ($j) => $this->present($j), $rows)]);
    }

    private function store(int $id): ?string
    {
        $clean = fn (string $k) => str_replace("\r", '', trim((string) $this->request->getPost($k)));
        $title = $clean('title');
        $body  = $clean('body');
        if ($title === '' || $body === '') return '첫 줄과 본문은 비울 수 없습니다.';
        if (mb_strlen($title) > 500 || mb_strlen($body) + mb_strlen($clean('reply')) > 25000) return '너무 깁니다.';
        db_connect()->table($this->t('hnews_jobs'))->where('id', $id)->update(['title' => $title, 'body' => $body, 'reply' => $clean('reply')]);
        return null;
    }

    private function drawing(array $j): bool
    {
        return in_array($j['image_status'], ['queued', 'prompting', 'draw', 'drawing'], true);
    }

    /** POST /hnews/job/{id}/save */
    public function save(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('아직 완성되지 않은 글입니다.');
        if ($e = $this->store($id)) return $this->fail($e);
        return $this->ok('저장했습니다.');
    }

    /** POST /hnews/job/{id}/image  style - an illustration for a 썰 (never for a news post: its draft takes the article's photos) */
    public function image(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('글이 완성된 뒤에 그립니다.');
        if ($j['kind'] !== 'ssul') return $this->fail('뉴스 글은 생성 이미지를 쓰지 않습니다 (초안에서 기사 사진을 고릅니다).');
        if ($this->drawing($j)) return $this->fail('이미 그리는 중입니다.');
        if ($j['draft_id']) return $this->fail('초안으로 보낸 뒤에는 바꾸지 않습니다.');
        if ($this->request->getPost('title') !== null && ($e = $this->store($id))) return $this->fail($e);
        $style = (string) $this->request->getPost('style');
        db_connect()->table($this->t('hnews_jobs'))->where('id', $id)->update([
            'image_status' => 'queued', 'image_style' => isset(self::STYLES[$style]) ? $style : 'webtoon', 'image_error' => null, 'image_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return $this->ok('이미지를 요청했습니다 (한 장에 2~3분).', ['job' => $this->present($this->job($id))]);
    }

    /** POST /hnews/job/{id}/draft  with=0 (one post) | 1 (the post and the closing lines / reactions as its reply) */
    public function draft(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] !== 'done') return $this->fail('아직 완성되지 않은 글입니다.');
        if ($j['draft_id'] || (int) $j['to_draft']) return $this->fail('이미 초안으로 보냈습니다.');
        if ($this->drawing($j)) return $this->fail('이미지를 그리는 중입니다. 끝난 뒤에 보내 주세요.');
        if ($this->request->getPost('title') !== null && ($e = $this->store($id))) return $this->fail($e);
        db_connect()->table($this->t('hnews_jobs'))->where('id', $id)->update(['to_draft' => $this->request->getPost('with') === '1' ? 2 : 1]);
        $how = $j['image_media_id'] ? ' (생성 이미지 포함)' : ' (기사 사진은 초안 카드에서 고릅니다)';
        return $this->ok('초안으로 보냈습니다. 15초쯤 뒤 초안 메뉴의 오늘 배치에 "검토 대기"로 나타납니다' . $how . '.', ['job' => $this->present($this->job($id))]);
    }

    /** POST /hnews/job/{id}/redo  kind? note? */
    public function redo(int $id)
    {
        $j = $this->job($id);
        if (! in_array($j['status'], ['done', 'failed'], true)) return $this->fail('지금 쓰는 중입니다.');
        if ($j['draft_id'] || (int) $j['to_draft']) return $this->fail('초안으로 보낸 글은 다시 쓰지 않습니다.');
        db_connect()->table($this->t('hnews_jobs'))->where('id', $id)->update(['status' => 'queued', 'error' => null,
            'note' => mb_substr(trim((string) $this->request->getPost('note')), 0, 500) ?: $j['note']]);
        return $this->ok('다시 씁니다.', ['job' => $this->present($this->job($id))]);
    }

    /** POST /hnews/job/{id}/delete */
    public function delete(int $id)
    {
        $j = $this->job($id);
        if ($j['status'] === 'running' || in_array($j['image_status'], ['prompting', 'drawing'], true)) return $this->fail('지금 작업 중입니다.');
        db_connect()->table($this->t('hnews_jobs'))->where('id', $id)->delete();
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
        return redirect()->to('/hnews')->with('error', $msg);
    }
}
