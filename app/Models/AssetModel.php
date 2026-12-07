<?php

namespace App\Models;

use CodeIgniter\Model;

/** Editor assets (overlay pictures and clips). Files: writable/assets/{user}/{id}.{ext}, a video's poster {id}.jpg. */
class AssetModel extends Model
{
    protected $table         = 'assets';
    protected $allowedFields = ['user_id', 'name', 'ext', 'kind', 'width', 'height', 'duration', 'size'];
    protected $useTimestamps = true;

    public const EXT = ['png' => 'image', 'jpg' => 'image', 'jpeg' => 'image', 'webp' => 'image', 'gif' => 'gif',
                        'mp4' => 'video', 'webm' => 'video', 'mov' => 'video'];
    public const MAX_BYTES = 300 * 1024 * 1024;

    public static function dir(int $userId): string
    {
        return WRITEPATH . 'assets/' . $userId;
    }

    public static function path(array $row): string
    {
        return self::dir((int) $row['user_id']) . '/' . $row['id'] . '.' . $row['ext'];
    }

    public static function poster(array $row): string
    {
        return self::dir((int) $row['user_id']) . '/' . $row['id'] . '.jpg';
    }

    /** The file the encode reads: an animated WebP has an APNG copy (ffmpeg cannot read the WebP's frames). */
    public static function renderPath(array $row): string
    {
        $apng = self::dir((int) $row['user_id']) . '/' . $row['id'] . '.apng';
        return is_file($apng) ? $apng : self::path($row);
    }

    public function findOwned(int $id, int $userId): ?array
    {
        return $this->where('id', $id)->where('user_id', $userId)->first();
    }

    /** The user's assets by id, for the editor and the encode. */
    public function mine(int $userId): array
    {
        $out = [];
        foreach ($this->where('user_id', $userId)->orderBy('id', 'DESC')->findAll(500) as $r) $out[(int) $r['id']] = $r;
        return $out;
    }
}
