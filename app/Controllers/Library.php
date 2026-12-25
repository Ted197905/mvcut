<?php

namespace App\Controllers;

use App\Libraries\XWatch;
use App\Libraries\Ffmpeg;
use App\Libraries\MediaIntake;
use App\Libraries\MediaSupport;
use App\Models\CategoryModel;
use App\Models\JobModel;
use App\Models\MediaModel;
use App\Models\UserModel;

class Library extends BaseController
{
    public function index()
    {
        $userId = (int) session()->get('user_id');
        $q      = trim((string) $this->request->getGet('q'));
        $sort   = (string) $this->request->getGet('sort');
        $kind   = (string) $this->request->getGet('kind');

        // the category filter is remembered per account; ?cat= changes it
        $cats  = (new CategoryModel())->names();
        $users = new UserModel();
        $cat   = $this->request->getGet('cat');
        if ($cat !== null) {
            $cat = (string) $cat;
            if (! in_array($cat, $cats, true) && $cat !== CategoryModel::NONE) $cat = CategoryModel::ALL;
            $users->savePref($userId, 'library_category', $cat === CategoryModel::ALL ? null : $cat);
        } else {
            $cat = (string) ($users->prefs($userId)['library_category'] ?? CategoryModel::ALL);
            if (! in_array($cat, $cats, true) && $cat !== CategoryModel::NONE) $cat = CategoryModel::ALL;
        }

        // posts saved from X are hidden unless the toggle is on; remembered per account, ?x= changes it
        $x = $this->request->getGet('x');
        if ($x !== null) {
            $showX = $x === '1';
            $users->savePref($userId, 'library_show_x', $showX ? 1 : null);
        } else {
            $showX = ! empty($users->prefs($userId)['library_show_x']);
        }

        $media   = new MediaModel();
        $builder = $media->where('user_id', $userId);
        if (! $showX) $builder->where('source !=', 'x');
        // how the item came in: 수동 (imported by hand) / 자동 (copied by the collector that is gone now); remembered per account like the category
        $origin = $this->request->getGet('origin');
        if ($origin !== null) {
            $origin = in_array($origin, ['manual', 'auto'], true) ? $origin : '';
            $users->savePref($userId, 'library_origin', $origin === '' ? null : $origin);
        } else {
            $origin = (string) ($users->prefs($userId)['library_origin'] ?? '');
        }
        if ($origin !== '') $builder->where('origin', $origin);
        if ($q !== '') {
            $builder->groupStart()->like('title', $q)->orLike('source_url', $q)->groupEnd();
        }
        if ($cat === CategoryModel::NONE) $builder->where('category', '');
        elseif ($cat !== CategoryModel::ALL) $builder->where('category', $cat);
        else $builder->where('category !=', CategoryModel::HIDDEN);
        match ($kind) {
            'original' => $builder->where('kind', 'original'),
            'result'   => $builder->where('kind', 'result'),
            'video'    => $builder->where('media_type', 'video'),
            'image'    => $builder->where('media_type', 'image'),
            // same rule as MediaSupport::xUnsupported()
            'xbad'     => $builder->where('media_type', 'video')->groupStart()
                                  ->whereIn('vcodec', ['av1', 'vp9'])
                                  ->orWhere("LOWER(SUBSTRING_INDEX(filename, '.', -1)) NOT IN ('mp4','mov','m4v','gif')", null, false)
                                  ->groupEnd(),
            default    => null,
        };
        match ($sort) {
            'oldest'  => $builder->orderBy('id', 'ASC'),
            'largest' => $builder->orderBy('size', 'DESC'),
            'longest' => $builder->orderBy('duration', 'DESC'),
            'title'   => $builder->orderBy('title', 'ASC'),
            default   => $builder->orderBy('id', 'DESC'),
        };

        // one card per post: the first item of each imported link stands for the rest
        // (not for the X-unsupported filter: every such file is listed, wherever it sits in its post)
        if ($kind !== 'xbad') $builder->groupStart()
                ->where('post_key', null)
                ->orWhere('media.id = (SELECT m2.id FROM media m2 WHERE m2.post_key = media.post_key'
                          . ' ORDER BY m2.post_order ASC, m2.id ASC LIMIT 1)', null, false)
                ->groupEnd();

        // items per page, remembered per account like the category; ?per= changes it.
        // A phone always gets 4 a page; the saved number is left alone for the desktop
        $mobile = $this->request->getUserAgent()->isMobile();
        $per = $mobile ? null : $this->request->getGet('per');
        if ($per !== null && $per !== '') {
            $perPage = max(1, min(500, (int) $per));
            $users->savePref($userId, 'library_per_page', $perPage === 16 ? null : $perPage);
        } else {
            $perPage = $mobile ? 4 : max(1, min(500, (int) ($users->prefs($userId)['library_per_page'] ?? 16)));
        }
        $matched = $builder->countAllResults(false);   // false: keep the conditions for findAll()
        $pages   = max(1, (int) ceil($matched / $perPage));
        $page    = min(max(1, (int) $this->request->getGet('page')), $pages);

        $items = $builder->findAll($perPage, ($page - 1) * $perPage);
        // remembered so delete / detail "back" return to this list view
        session()->set('library_back', http_build_query(array_filter(
            ['q' => $q, 'kind' => $kind, 'sort' => $sort, 'page' => $page > 1 ? $page : ''], 'strlen')));
        // how many items each post holds, so the card can say "10"
        $keys  = array_filter(array_column($items, 'post_key'));
        $sizes = [];
        if ($keys !== []) {
            foreach (db_connect()->table('media')->select('post_key, COUNT(*) AS n')
                        ->where('user_id', $userId)->whereIn('post_key', $keys)
                        ->groupBy('post_key')->get()->getResultArray() as $r) {
                $sizes[$r['post_key']] = (int) $r['n'];
            }
        }

        return view('library/index', [
            'title'   => '라이브러리',
            'xwatch'  => self::xwatchPanel($userId),
            'items'   => $items,
            'sizes'   => $sizes,
            'ffmpeg'  => Ffmpeg::available(),
            'q'       => $q,
            'sort'    => $sort ?: 'newest',
            'kind'    => $kind ?: 'all',
            'cat'     => $cat,
            'showX'   => $showX,
            'origin'  => $origin,
            'perPage' => $perPage,
            'mobile'  => $mobile,
            'cats'    => $cats,
            'page'    => $page,
            'pages'   => $pages,
            'matched' => $matched,
            'total'   => (new MediaModel())->where('user_id', $userId)->countAllResults(),
        ]);
    }

    public function upload()
    {
        $file = $this->request->getFile('file');
        if (! $file || ! $file->isValid()) {
            return $this->response->setStatusCode(400)->setJSON(['error' => $file ? $file->getErrorString() : '파일이 없습니다.']);
        }
        $ext = MediaIntake::extOf($file->getClientName()) ?: strtolower((string) $file->guessExtension());
        if (! MediaIntake::allowed($ext)) {
            return $this->response->setStatusCode(415)->setJSON(['error' => '지원하지 않는 파일 형식입니다: .' . $ext]);
        }
        try {
            [$id, $dir] = MediaIntake::create((int) session()->get('user_id'), $file->getClientName(), $ext, $file->getSize(), $file->getClientMimeType());
            $file->move($dir, 'original.' . $ext, true);
            return $this->response->setJSON(['ok' => true, 'item' => MediaIntake::finish($id)]);
        } catch (\RuntimeException $e) {
            return $this->response->setStatusCode(500)->setJSON(['error' => $e->getMessage()]);
        }
    }

    public function show(int $id)
    {
        $media = new MediaModel();
        $item  = $media->findOwned($id, (int) session()->get('user_id'));
        if (! $item) {
            // deleted (or someone else's): back to the list with a toast instead of a 404 page
            return redirect()->to($this->backUrl())->with('flash', '존재하지 않는 게시물입니다.');
        }
        $playable = MediaSupport::browserPlayable($item) || (bool) $item['has_proxy'];
        $pending  = (new JobModel())->where('media_id', $id)->whereIn('status', ['queued', 'running'])->orderBy('id', 'DESC')->first();
        try {
            $slot = \App\Libraries\Slots::nextSlot((int) session()->get('user_id'));   // Send to X schedules at the next free slot
        } catch (\Throwable $e) {
            $slot = null;
        }
        return view('library/show', ['title' => '라이브러리 상세', 'item' => $item, 'playable' => $playable, 'nextSlot' => $slot,
                                     'days' => $slot ? \App\Libraries\Slots::days((int) session()->get('user_id')) : [],
                                     'cats' => (new CategoryModel())->names(),
                                     'pending' => $pending, 'siblings' => $media->postItems($item), 'back' => $this->backUrl(),
                                     'xwatch' => self::xwatchPanel((int) session()->get('user_id'))]);
    }

    public function delete(int $id)
    {
        $this->removeOwned([$id]);
        return redirect()->to($this->backUrl())->with('flash', '삭제했습니다.');
    }

    /** POST /library/delete  ids[]=1&ids[]=2 */
    public function bulkDelete()
    {
        $ids = array_map('intval', (array) $this->request->getPost('ids'));
        $n   = $this->removeOwned($ids);
        return redirect()->to($this->backUrl())->with('flash', $n . '개를 삭제했습니다.');
    }

    /**
     * POST /library/{id}/split - turns one imported post into separate library items: every
     * item keeps the post's text, uploader, stats, meta, category and link; only the grouping goes.
     */
    public function split(int $id)
    {
        $media = new MediaModel();
        $item  = $media->findOwned($id, (int) session()->get('user_id'));
        if (! $item) return redirect()->to($this->backUrl())->with('flash', '존재하지 않는 게시물입니다.');
        $items = $media->postItems($item);
        if (count($items) < 2) return redirect()->to('/library/' . $id)->with('flash', '분리할 리소스가 없습니다.');
        $lead = $items[0];
        foreach ($items as $it) {
            $set = ['post_key' => null, 'post_order' => 0];
            foreach (['description', 'uploader', 'stats', 'meta', 'source_url', 'category'] as $f) {
                if (($it[$f] ?? '') === '' || $it[$f] === null) $set[$f] = $lead[$f];
            }
            $media->update($it['id'], $set);
        }
        return redirect()->to($this->backUrl())->with('flash', '게시물을 ' . count($items) . '개 항목으로 분리했습니다.');
    }

    /** POST /library/category  ids[]=1&ids[]=2&category=IDOL ('' clears it) */
    public function bulkCategory()
    {
        $ids = array_map('intval', (array) $this->request->getPost('ids'));
        $cat = (string) $this->request->getPost('category');
        if ($cat !== '' && ! in_array($cat, (new CategoryModel())->names(), true)) {
            return redirect()->to($this->backUrl())->with('flash', '없는 카테고리입니다.');
        }
        (new MediaModel())->setCategory((int) session()->get('user_id'), $ids, $cat);
        return redirect()->to($this->backUrl())->with('flash', count($ids) . '개의 카테고리를 ' . ($cat === '' ? '해제했습니다.' : '"' . $cat . '"(으)로 지정했습니다.'));
    }

    /** Last library list view (filters + page); index() clamps a page that no longer exists. */
    private function backUrl(): string
    {
        $qs = (string) session()->get('library_back');
        return site_url('library') . ($qs !== '' ? '?' . $qs : '');
    }

    private function removeOwned(array $ids): int
    {
        $ids = array_values(array_filter(array_unique($ids), static fn ($i) => $i > 0));
        if ($ids === []) return 0;
        $media  = new MediaModel();
        $userId = (int) session()->get('user_id');
        $rows   = $media->whereIn('id', $ids)->where('user_id', $userId)->findAll();
        foreach ($rows as $row) {
            MediaIntake::removeDir(MediaModel::dir($row));
            $media->delete($row['id']);
        }
        return count($rows);
    }

    /** X watch summary for the library sidebar; null when no X account is set up. */
    public static function xwatchPanel(int $userId): ?array
    {
        $w = XWatch::forUser($userId);
        if ($w['handle'] === '') return null;
        return XWatch::status($w) + ['row' => XWatch::history($userId, 1)[0] ?? null];
    }

    /** GET /xwatch/panel - sidebar fragment, refreshed every second by the library page */
    public function xwatchFragment()
    {
        return view('xwatch/side', ['xw' => self::xwatchPanel((int) session()->get('user_id')),
                                    'compact' => $this->request->getGet('compact') === '1']);
    }
}
