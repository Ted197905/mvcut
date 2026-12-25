<?php

namespace App\Controllers;

use App\Models\MediaModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Serves files from writable/media via nginx X-Accel-Redirect so that nginx
 * handles Range requests (video seeking) and streaming efficiently.
 * Requires in nginx:  location /internal-media/ { internal; alias /var/www/mvcut/writable/media/; }
 */
class Media extends BaseController
{
    private function owned(int $id): array
    {
        $item = (new MediaModel())->findOwned($id, (int) session()->get('user_id'));
        if (! $item) {
            throw PageNotFoundException::forPageNotFound();
        }
        return $item;
    }

    private function accel(array $item, string $file, string $contentType, ?string $downloadName = null)
    {
        $path = MediaModel::dir($item) . '/' . $file;
        if (! is_file($path)) {
            throw PageNotFoundException::forPageNotFound();
        }
        $resp = $this->response
            ->setHeader('X-Accel-Redirect', '/internal-media/' . $item['user_id'] . '/' . $item['id'] . '/' . $file)
            ->setHeader('Content-Type', $contentType)
            ->setHeader('Cache-Control', 'private, max-age=3600');
        if ($downloadName !== null) {
            $resp->setHeader('Content-Disposition', 'attachment; filename="' . rawurlencode($downloadName) . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
        }
        return $resp;
    }

    /**
     * Signature for a short-lived link that lets the browser extension read one file
     * from another origin (x.com), where our session cookie is not sent.
     */
    public static function shareSig(int $id, int $userId, int $exp): string
    {
        return hash_hmac('sha256', $id . '|' . $userId . '|' . $exp, (string) config('Encryption')->key);
    }

    /**
     * POST /api/media/{id}/sharelink {text?} - mints that link for the page, saves the edited post text,
     * and names the next free posting slot (Libraries\Slots) so the composer opens with it set.
     */
    public function shareLink(int $id)
    {
        $item = $this->owned($id);
        $in   = $this->request->getJSON(true) ?: [];
        $text = (string) ($in['text'] ?? '');
        if ($text !== '') $this->saveXText($item, $text);
        $exp  = time() + 1800;
        $slot = null;
        $day  = (string) ($in['day'] ?? '');   // 오늘 / 내일 picked on the page (Y-m-d, KST): that day's first free slot
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                $force = ! empty($in['force']);
                $slot  = \App\Libraries\Slots::daySlot((int) $item['user_id'], $day, $force);
                $md    = (int) substr($day, 5, 2) . '/' . (int) substr($day, 8, 2);
                if ($slot === null) return $this->response->setJSON($force
                    ? ['ok' => false, 'error' => $md . '에는 간격 규칙을 지키면서 넣을 시간이 남아 있지 않습니다.']
                    : ['ok' => false, 'confirm' => true, 'error' => $md . '에는 설정상 빈 슬롯이 없습니다 (하루 한도 또는 시간표가 찼습니다).']);
            } else {
                $slot = \App\Libraries\Slots::nextSlot((int) $item['user_id']);
            }
        } catch (\Throwable $e) {
            \App\Libraries\AppLog::warn('library', 'send-to-x slot', $e->getMessage());
        }
        if ($slot) \App\Libraries\Slots::book((int) $item['user_id'], $slot);   // the next Send to X gets a later one
        $at = $slot ? \App\Libraries\XWatch::kst($slot, 'n/j H:i') : '';
        \App\Libraries\AppLog::info('library', 'send-to-x', 'media ' . $id . ($at ? ' slot ' . $at : ' (no slot)'));
        return $this->response->setJSON([
            'ok'       => true,
            'url'      => site_url('share/' . $id . '/' . $exp . '/' . self::shareSig($id, (int) $item['user_id'], $exp)),
            'filename' => 'download.' . strtolower(pathinfo($item['filename'], PATHINFO_EXTENSION)),
            'mime'     => $item['mime'] ?: 'application/octet-stream',
            'expires'  => $exp,
            'ts'       => $slot ?: 0,
            'at'       => $at,
            'note'     => $at ? '예약 시각 ' . $at . '로 지정하고 예약하세요 (작성창 아래 달력 아이콘).' : '',
        ]);
    }

    /** POST /api/media/{id}/xtext {text} - the X post text edited on the library page (empty = back to title + description). */
    public function xText(int $id)
    {
        $item = $this->owned($id);
        $text = $this->saveXText($item, (string) (($this->request->getJSON(true) ?: [])['text'] ?? ''));
        return $this->response->setJSON(['ok' => true, 'text' => $text !== '' ? $text : \App\Libraries\MediaSupport::shareText(['x_text' => null] + $item)]);
    }

    private function saveXText(array $item, string $text): string
    {
        $text = mb_substr(str_replace("\r", '', trim($text)), 0, 4000);
        if ($text === \App\Libraries\MediaSupport::shareText(['x_text' => null] + $item)) $text = '';   // unchanged default: keep following the metadata
        if ($text !== (string) ($item['x_text'] ?? '')) {
            (new MediaModel())->update($item['id'], ['x_text' => $text !== '' ? $text : null]);
        }
        return $text;
    }

    /** GET /share/{id}/{exp}/{sig} - the file itself, readable from x.com by the extension. */
    public function share(int $id, int $exp, string $sig)
    {
        $item = (new MediaModel())->find($id);
        if (! $item || $exp < time() || ! hash_equals(self::shareSig($id, (int) $item['user_id'], $exp), $sig)) {
            throw PageNotFoundException::forPageNotFound();
        }
        $origin = (string) $this->request->getHeaderLine('Origin');
        $allow  = in_array($origin, ['https://x.com', 'https://twitter.com'], true) ? $origin : 'https://x.com';
        $file = \App\Libraries\CleanCopy::file($item);
        if ($file === null) {
            return $this->response->setStatusCode(500)->setHeader('Access-Control-Allow-Origin', $allow)->setBody('파일을 준비하지 못했습니다.');
        }
        return $this->accel($item, $file, $item['mime'] ?: 'application/octet-stream')
            ->setHeader('Access-Control-Allow-Origin', $allow)
            ->setHeader('Vary', 'Origin');
    }

    /** GET /api/media/{id} */
    public function info(int $id)
    {
        $item = $this->owned($id);
        $item['playable'] = \App\Libraries\MediaSupport::browserPlayable($item) || (bool) $item['has_proxy'];
        return $this->response->setJSON(['media' => $item]);
    }

    /** GET /fonts/{key} - serves a watermark font for the editor preview. */
    public function font(string $key)
    {
        $path = \App\Libraries\Fonts::path($key);
        if (! $path) {
            throw PageNotFoundException::forPageNotFound();
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $type = match ($ext) { 'otf' => 'font/otf', 'woff' => 'font/woff', 'woff2' => 'font/woff2', default => 'font/ttf' };
        return $this->response
            ->setHeader('Content-Type', $type)
            ->setHeader('Cache-Control', 'private, max-age=604800, immutable')
            ->setBody(file_get_contents($path));
    }

    /** POST /api/media/{id}/rename {title} */
    public function rename(int $id)
    {
        $item  = $this->owned($id);
        $title = trim((string) (($this->request->getJSON(true) ?: [])['title'] ?? ''));
        $title = preg_replace('/\s+/u', ' ', $title);
        if ($title === '') {
            return $this->response->setStatusCode(422)->setJSON(['error' => '제목을 입력하세요.']);
        }
        $title = mb_substr($title, 0, 255);
        (new MediaModel())->update($item['id'], ['title' => $title]);
        return $this->response->setJSON(['ok' => true, 'title' => $title]);
    }

    /** POST /api/media/{id}/category {category} ('' clears it) */
    public function category(int $id)
    {
        $item = $this->owned($id);
        $cat  = (string) (($this->request->getJSON(true) ?: [])['category'] ?? '');
        if ($cat !== '' && ! in_array($cat, (new \App\Models\CategoryModel())->names(), true)) {
            return $this->response->setStatusCode(422)->setJSON(['error' => '없는 카테고리입니다.']);
        }
        (new MediaModel())->setCategory((int) $item['user_id'], [$id], $cat);
        return $this->response->setJSON(['ok' => true, 'category' => $cat]);
    }

    public function thumb(int $id)
    {
        $item = $this->owned($id);
        if (! $item['has_thumb']) {
            throw PageNotFoundException::forPageNotFound();
        }
        return $this->accel($item, 'thumb.jpg', 'image/jpeg');
    }

    public function file(int $id)
    {
        $item = $this->owned($id);
        if ($this->request->getGet('dl') === null) {
            return $this->accel($item, $item['filename'], $item['mime'] ?: 'application/octet-stream');
        }
        $file = \App\Libraries\CleanCopy::file($item);
        if ($file === null) {
            return $this->response->setStatusCode(500)->setBody('다운로드 파일을 준비하지 못했습니다.');
        }
        return $this->accel($item, $file, $item['mime'] ?: 'application/octet-stream',
                            'download.' . strtolower(pathinfo($item['filename'], PATHINFO_EXTENSION)));
    }

    public function strip(int $id)
    {
        $item = $this->owned($id);
        $dir  = MediaModel::dir($item);
        if (! is_file($dir . '/strip2.jpg') && $item['media_type'] === 'video' && $item['duration']) {
            \App\Libraries\Ffmpeg::filmstrip($dir . '/' . $item['filename'], $dir . '/strip2.jpg', (float) $item['duration']);
        }
        return $this->accel($item, 'strip2.jpg', 'image/jpeg');
    }

    public function proxy(int $id)
    {
        $item = $this->owned($id);
        if (! $item['has_proxy']) {
            return $this->file($id);
        }
        return $this->accel($item, 'proxy.mp4', 'video/mp4');
    }
}
