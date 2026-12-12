<?php

namespace App\Controllers;

use App\Libraries\MediaSupport;
use App\Libraries\XWatch;
use App\Models\JobModel;
use App\Models\MediaModel;

/**
 * Endpoints for the MV Cut X Chrome extension. Authenticated by the key of the browser it runs in
 * (Authorization: Bearer mvx_..., x_devices), not by the session, and exempt from CSRF. An action that is switched
 * off for that browser (XWatch::FEATURES) is refused with 403 {"off": "<key>"}.
 */
class XApi extends BaseController
{
    private function watch(): ?array
    {
        $h = (string) $this->request->getHeaderLine('Authorization');
        $bearer = preg_match('/^Bearer\s+(\S+)$/i', $h, $m) ? $m[1] : '';
        return XWatch::byToken($bearer, (string) $this->request->getHeaderLine('X-Ext-Version'));
    }

    /** The answer for an action this browser has switched off, or null when it is on. */
    private function off(array $w, string $feature)
    {
        if ($w['device']['features'][$feature] ?? true) return null;
        return $this->response->setStatusCode(403)->setJSON(['error' => '이 브라우저에서는 꺼 둔 동작입니다: ' . XWatch::FEATURES[$feature][0], 'off' => $feature]);
    }

    private function mine(array $d): array
    {
        return ['id' => (int) $d['id'], 'name' => $d['name'], 'main' => (bool) $d['is_main'], 'features' => $d['features'],
                'version' => (string) $d['version'], 'seen' => $d['last_seen_at'] ? strtotime($d['last_seen_at'] . ' UTC') : null];
    }

    /** GET /xapi/devices - every browser of the user with its switches; the main browser's options page lists them */
    public function devices()
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        $all = $w['device']['is_main'] ? XWatch::devices((int) $w['user_id']) : [$w['device']];
        return $this->response->setJSON(['me' => (int) $w['device']['id'], 'main' => (bool) $w['device']['is_main'],
            'features' => array_map(static fn ($f) => ['name' => $f[0], 'about' => $f[1]], XWatch::FEATURES), 'devices' => array_map([$this, 'mine'], $all)]);
    }

    /** POST /xapi/devices/{id}  {"features": {"queue": false}} - the main browser only (another one could switch itself back on) */
    public function device(int $id)
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if (! $w['device']['is_main']) return $this->response->setStatusCode(403)->setJSON(['error' => '메인 브라우저에서만 바꿀 수 있습니다.']);
        $body = $this->request->getJSON(true) ?: [];
        if (! XWatch::setDevice((int) $w['user_id'], $id, ['features' => (array) ($body['features'] ?? [])])) return $this->response->setStatusCode(404)->setJSON(['error' => 'not found']);
        return $this->devices();
    }

    private function deny()
    {
        return $this->response->setStatusCode(401)->setJSON(['error' => 'invalid token']);
    }

    /** POST /xapi/purge/{id} - 게시물 정리 progress from the extension's X tab (survives the page being closed) */
    public function purge(int $id)
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if ($r = $this->off($w, 'purge')) return $r;
        $row = XWatch::purgeUpdate((int) $w['user_id'], $id, $this->request->getJSON(true) ?: []);
        return $row ? $this->response->setJSON(['ok' => true, 'status' => $row['status']]) : $this->response->setStatusCode(404)->setJSON(['ok' => false]);
    }

    /** GET /xapi/status */
    public function status()
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        return $this->response->setJSON(XWatch::status($w) + ['device' => $this->mine($w['device'])]);
    }

    /** POST /xapi/posts  {"posts":[{id,handle,time,kind,text,reply_to}]} */
    public function posts()
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if ($r = $this->off($w, 'posts')) return $r;
        $body = json_decode((string) $this->request->getBody(), true);
        $posts = is_array($body['posts'] ?? null) ? $body['posts'] : [];
        // first contact: adopt the logged-in X account the extension reports
        if ($w['handle'] === '' && ($viewer = XWatch::cleanHandle((string) ($body['viewer'] ?? ''))) !== '') {
            XWatch::update((int) $w['user_id'], ['handle' => $viewer, 'next_check_at' => null]);
            $w = XWatch::forUser((int) $w['user_id']) + ['device' => $w['device']];
        }
        $new = XWatch::savePosts($w, $posts);
        if ($new > 0) \App\Libraries\Drafts::matchPosted($posts);
        return $this->response->setJSON(['saved' => $new] + XWatch::status($w) + ['device' => $this->mine($w['device'])]);
    }

    /** POST /xapi/scheduled  {"viewer": "...", "items":[{id,at,kind,text,media,thumb}]} - the full list, replaces the stored one. */
    public function scheduled()
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if ($r = $this->off($w, 'scheduled')) return $r;
        $body = json_decode((string) $this->request->getBody(), true) ?: [];
        if ($w['handle'] === '' || strcasecmp(XWatch::cleanHandle((string) ($body['viewer'] ?? '')), $w['handle']) !== 0) {
            return $this->response->setStatusCode(409)->setJSON(['error' => '감시 중인 계정의 목록이 아닙니다.']);
        }
        $n = XWatch::saveScheduled($w, is_array($body['items'] ?? null) ? $body['items'] : []);
        \App\Libraries\Drafts::matchScheduled(is_array($body['items'] ?? null) ? $body['items'] : []);
        return $this->response->setJSON(['ok' => true, 'saved' => $n]);
    }

    /**
     * POST /xapi/import  {"url": "...", "title": "..."} - the extension's SAVE button on a post page.
     * Queues the same import job the library's "영상 바로 다운" does; a link already in the
     * library is reported instead of imported twice.
     */
    public function import()
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if ($r = $this->off($w, 'save')) return $r;
        $body = json_decode((string) $this->request->getBody(), true) ?: [];
        $url  = trim((string) ($body['url'] ?? ''));
        $platform = MediaSupport::platformOf($url);
        if (! $platform) return $this->response->setStatusCode(422)->setJSON(['error' => '허용되지 않은 링크입니다.']);
        $userId = (int) $w['user_id'];
        $key = MediaSupport::urlKey($url);
        $rows = (new MediaModel())->select('id, title, source_url')->where('user_id', $userId)->where('kind', 'original')
            ->where('source_url IS NOT NULL', null, false)->where('source_url !=', '')->orderBy('id', 'DESC')->findAll(2000);
        foreach ($rows as $r) {
            if (MediaSupport::urlKey((string) $r['source_url']) === $key) {
                return $this->response->setJSON(['ok' => true, 'duplicate' => true, 'id' => (int) $r['id'], 'title' => $r['title']]);
            }
        }
        $base = ['url' => mb_substr($url, 0, 1000), 'platform' => $platform,
                 'title' => mb_substr(trim((string) ($body['title'] ?? '')), 0, 255),
                 'post_key' => bin2hex(random_bytes(8)), 'x_ready' => true];
        $desc = mb_substr(trim((string) ($body['text'] ?? '')), 0, 5000);
        $jobs = new JobModel(); $ids = []; $order = 0;
        // images the extension read off the page (X posts: pbs.twimg.com/media/...?name=orig)
        $images = array_values(array_filter((array) ($body['images'] ?? []),
            static fn ($u) => is_string($u) && MediaSupport::imageUrlAllowed($u)));
        foreach (array_slice($images, 0, 20) as $img) {
            $p = $base + ['index' => $order + 1, 'post_order' => $order++, 'image_url' => $img];
            if ($desc !== '') $p['description'] = $desc;
            $ids[] = (int) $jobs->insert(['user_id' => $userId, 'type' => 'import',
                                          'params' => json_encode($p, JSON_UNESCAPED_UNICODE), 'status' => 'queued']);
        }
        // the post's video, unless the extension said the post has none (images only)
        if ($images === [] || ! empty($body['video'])) {
            $p = $base + ['index' => 1, 'post_order' => $order++];
            $ids[] = (int) $jobs->insert(['user_id' => $userId, 'type' => 'import',
                                          'params' => json_encode($p, JSON_UNESCAPED_UNICODE), 'status' => 'queued']);
        }
        return $this->response->setJSON(['ok' => true, 'job' => $ids[0], 'jobs' => $ids]);
    }

    /** GET /xapi/queue - approved drafts for the extension to register as X scheduled posts. */
    public function queue()
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if ($r = $this->off($w, 'queue')) return $r;
        if ($w['handle'] === '') return $this->response->setJSON(['items' => []]);
        return $this->response->setJSON(['items' => \App\Libraries\Drafts::queue((int) $w['user_id']), 'handle' => $w['handle']]);
    }

    /** POST /xapi/queue/{id}  {"x_id": "..."} or {"error": "..."} */
    public function queueDone(int $id)
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if ($r = $this->off($w, 'queue')) return $r;
        $body = json_decode((string) $this->request->getBody(), true) ?: [];
        $e = \App\Libraries\Drafts::report($id, $body);
        return $this->response->setStatusCode($e ? 409 : 200)->setJSON($e ? ['error' => $e] : ['ok' => true]);
    }

    /** GET /xapi/jobs/{id} - progress of an import the extension queued. */
    public function job(int $id)
    {
        $w = $this->watch();
        if (! $w) return $this->deny();
        if ($r = $this->off($w, 'save')) return $r;
        $job = (new JobModel())->where('id', $id)->where('user_id', (int) $w['user_id'])->first();
        if (! $job) return $this->response->setStatusCode(404)->setJSON(['error' => 'not found']);
        $out = ['status' => $job['status'], 'progress' => (int) $job['progress'], 'error' => $job['error']];
        if ($job['status'] === 'done' && $job['result_media_id']) {
            $m = (new MediaModel())->find($job['result_media_id']);
            if ($m) $out += ['id' => (int) $m['id'], 'title' => $m['title']];
        }
        return $this->response->setJSON($out);
    }
}
