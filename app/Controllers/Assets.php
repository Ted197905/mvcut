<?php

namespace App\Controllers;

use App\Libraries\Ffmpeg;
use App\Models\AssetModel;

/** The editor's asset library: upload, list, serve, delete. A user's own files only. */
class Assets extends BaseController
{
    public static function item(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'kind' => (string) $r['kind'],
                'width' => (int) $r['width'], 'height' => (int) $r['height'], 'duration' => (float) ($r['duration'] ?? 0),
                'url' => site_url('assets/' . $r['id'] . '/file'), 'thumb' => site_url('assets/' . $r['id'] . '/thumb')];
    }

    /** GET /api/assets */
    public function index()
    {
        $rows = (new AssetModel())->mine((int) session()->get('user_id'));
        return $this->response->setJSON(['items' => array_map([self::class, 'item'], array_values($rows))]);
    }

    /** POST /api/assets (file) */
    public function upload()
    {
        $userId = (int) session()->get('user_id');
        $f = $this->request->getFile('file');
        if (! $f || ! $f->isValid()) return $this->response->setStatusCode(400)->setJSON(['error' => '파일을 받지 못했습니다.']);
        $ext = strtolower((string) $f->getClientExtension());
        if (! isset(AssetModel::EXT[$ext])) return $this->response->setStatusCode(422)->setJSON(['error' => 'png, jpg, webp, gif, mp4, webm, mov 파일만 올릴 수 있습니다.']);
        if ($f->getSize() > AssetModel::MAX_BYTES) return $this->response->setStatusCode(422)->setJSON(['error' => '300MB까지 올릴 수 있습니다.']);
        // an animated WebP: the browser plays it as it is, the encode gets an APNG copy (made below, once it has an id)
        $anim = null;
        if ($ext === 'webp' && Ffmpeg::webpAnimated($f->getTempName())) {
            $py  = Ffmpeg::python();
            $tmp = $f->getTempName() . '.apng';
            $r   = $py ? Ffmpeg::run([$py, ROOTPATH . 'bin/webp_apng.py', '--in', $f->getTempName(), '--out', $tmp], 300, ['PYTHONPATH' => rtrim(ROOTPATH, '/') . '/pylibs']) : null;
            $anim = $r && $r['code'] === 0 ? json_decode((string) $r['stdout'], true) : null;
            if (! is_array($anim) || ! is_file($tmp)) {
                @unlink($tmp);
                return $this->response->setStatusCode(422)->setJSON(['error' => '움직이는 webp를 읽지 못했습니다.']);
            }
            $probe = ['width' => $anim['width'], 'height' => $anim['height'], 'duration' => $anim['duration'], 'media_type' => 'video'];
        } else {
            // what the file really is, not what its name says
            $probe = Ffmpeg::probe($f->getTempName());
        }
        if (! $probe || empty($probe['width']) || empty($probe['height'])) {
            return $this->response->setStatusCode(422)->setJSON(['error' => '이미지나 영상으로 읽을 수 없는 파일입니다.']);
        }
        $ext  = $ext === 'jpeg' ? 'jpg' : $ext;
        $kind = $anim ? 'gif' : AssetModel::EXT[$ext];   // an animated picture, like a gif
        $model = new AssetModel();
        $name  = mb_substr(preg_replace('/[\x00-\x1f]+/u', ' ', pathinfo((string) $f->getClientName(), PATHINFO_FILENAME)), 0, 120) ?: 'asset';
        $id = (int) $model->insert(['user_id' => $userId, 'name' => $name, 'ext' => $ext, 'kind' => $kind,
            'width' => (int) $probe['width'], 'height' => (int) $probe['height'],
            'duration' => $kind === 'image' ? null : round((float) ($probe['duration'] ?? 0), 3), 'size' => (int) $f->getSize()]);
        $row = $model->find($id);
        $dir = AssetModel::dir($userId);
        if (! is_dir($dir)) @mkdir($dir, 0775, true);
        try {
            $f->move($dir, $id . '.' . $ext, true);
        } catch (\Throwable $e) {
            $model->delete($id);
            if ($anim) @unlink($tmp);
            return $this->response->setStatusCode(500)->setJSON(['error' => '파일을 저장하지 못했습니다.']);
        }
        if ($anim) { @rename($tmp, $dir . '/' . $id . '.apng') || (@copy($tmp, $dir . '/' . $id . '.apng') && @unlink($tmp)); @chmod($dir . '/' . $id . '.apng', 0664); }
        @chmod(AssetModel::path($row), 0664);
        if ($kind === 'video') Ffmpeg::thumbnail(AssetModel::path($row), AssetModel::poster($row), (float) $row['duration']);
        return $this->response->setJSON(['ok' => true, 'item' => self::item($row)]);
    }

    /** POST /api/assets/{id}/delete */
    public function delete(int $id)
    {
        $model = new AssetModel();
        $row = $model->findOwned($id, (int) session()->get('user_id'));
        if (! $row) return $this->response->setStatusCode(404)->setJSON(['error' => 'not found']);
        @unlink(AssetModel::path($row));
        @unlink(AssetModel::poster($row));
        @unlink(AssetModel::dir((int) $row['user_id']) . '/' . $row['id'] . '.apng');
        $model->delete($id);
        return $this->response->setJSON(['ok' => true]);
    }

    /** GET /assets/{id}/file - the file itself, with byte ranges (a video asset is seeked in the preview) */
    public function file(int $id)
    {
        $row = (new AssetModel())->findOwned($id, (int) session()->get('user_id'));
        if (! $row || ! is_file(AssetModel::path($row))) return $this->response->setStatusCode(404);
        $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif',
                 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime'][$row['ext']] ?? 'application/octet-stream';
        return $this->send(AssetModel::path($row), $mime);
    }

    /** GET /assets/{id}/thumb - a video's poster; a picture is its own thumbnail */
    public function thumb(int $id)
    {
        $row = (new AssetModel())->findOwned($id, (int) session()->get('user_id'));
        if (! $row) return $this->response->setStatusCode(404);
        if ($row['kind'] === 'video') {
            if (! is_file(AssetModel::poster($row))) return $this->response->setStatusCode(404);
            return $this->send(AssetModel::poster($row), 'image/jpeg');
        }
        return $this->file($id);
    }

    private function send(string $path, string $mime)
    {
        $size = filesize($path); $start = 0; $end = $size - 1; $code = 200;
        if (preg_match('/bytes=(\d*)-(\d*)/', (string) $this->request->getHeaderLine('Range'), $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') { $start = max(0, $size - (int) $m[2]); }
            else { $start = (int) $m[1]; if ($m[2] !== '') $end = min($end, (int) $m[2]); }
            if ($start > $end || $start >= $size) return $this->response->setStatusCode(416)->setHeader('Content-Range', "bytes */{$size}");
            $code = 206;
        }
        session_write_close();
        while (ob_get_level() > 0) ob_end_clean();
        http_response_code($code);
        header('Content-Type: ' . $mime);
        header('Accept-Ranges: bytes');
        header('Cache-Control: private, max-age=86400');
        header('Content-Length: ' . ($end - $start + 1));
        if ($code === 206) header("Content-Range: bytes {$start}-{$end}/{$size}");
        $fh = fopen($path, 'rb'); fseek($fh, $start);
        $left = $end - $start + 1;
        while ($left > 0 && ! feof($fh) && ! connection_aborted()) {
            $buf = fread($fh, (int) min(1 << 20, $left));
            if ($buf === false) break;
            echo $buf; flush();
            $left -= strlen($buf);
        }
        fclose($fh);
        exit;
    }
}
