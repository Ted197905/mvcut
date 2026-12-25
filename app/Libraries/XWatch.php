<?php

namespace App\Libraries;

/**
 * The Chrome extension's connection to this server: one key per browser (x_devices) with the actions switched on
 * for it, and the user's x_watch row (posting-slot settings read by Slots, the slots handed out). The X account
 * watch that lived here (cadence, restriction checks, 게시물 정리) was removed on 2026-12-25. Times are stored in UTC.
 */
class XWatch
{
    private static function db(): \CodeIgniter\Database\BaseConnection
    {
        return \Config\Database::connect();
    }

    public static function forUser(int $userId): array
    {
        $row = self::db()->table('x_watch')->where('user_id', $userId)->get()->getRowArray();
        if ($row) return $row;
        $now = gmdate('Y-m-d H:i:s');
        self::db()->table('x_watch')->insert(['user_id' => $userId, 'created_at' => $now, 'updated_at' => $now]);
        return self::db()->table('x_watch')->where('user_id', $userId)->get()->getRowArray();
    }

    public static function update(int $userId, array $data): void
    {
        $data['updated_at'] = gmdate('Y-m-d H:i:s');
        self::db()->table('x_watch')->where('user_id', $userId)->update($data);
    }

    /**
     * What the extension does with this server, each switched per browser (x_devices.features).
     * key => [name, what it does]. The server refuses the calls of an action that is off (XApi), and the extension
     * does not start it.
     */
    public const FEATURES = [
        'sendx' => ['Send to X', 'MV Cut 화면에서 누르면 X 작성 창을 열어 글과 파일을 채움'],
        'save'  => ['SAVE 버튼', 'TikTok, YouTube, Instagram, X, Facebook 게시물에 SAVE 버튼을 달아 라이브러리에 담음'],
    ];

    /** A new key for one more browser: [token (shown once), device id]. The user's first device is the main one. */
    public static function addDevice(int $userId, string $name): array
    {
        self::forUser($userId);
        $token = 'mvx_' . bin2hex(random_bytes(24));
        $first = ! self::db()->table('x_devices')->where('user_id', $userId)->countAllResults();
        self::db()->table('x_devices')->insert(['user_id' => $userId, 'name' => mb_substr(trim($name), 0, 60) ?: '브라우저',
            'token_hash' => hash('sha256', $token), 'is_main' => $first ? 1 : 0, 'created_at' => gmdate('Y-m-d H:i:s')]);
        return [$token, (int) self::db()->insertID()];
    }

    /** The devices of a user, each with features as [key => bool] (every key of FEATURES). */
    public static function devices(int $userId): array
    {
        $rows = self::db()->table('x_devices')->where('user_id', $userId)->orderBy('is_main', 'DESC')->orderBy('id')->get()->getResultArray();
        return array_map([self::class, 'device'], $rows);
    }

    private static function device(array $d): array
    {
        $f = json_decode((string) $d['features'], true) ?: [];
        $d['features'] = [];
        foreach (array_keys(self::FEATURES) as $k) $d['features'][$k] = ! array_key_exists($k, $f) || (bool) $f[$k];
        return $d;
    }

    /** name, is_main, features ([key => bool], only the given keys change) of one device of the user. */
    public static function setDevice(int $userId, int $id, array $data): bool
    {
        $row = self::db()->table('x_devices')->where('id', $id)->where('user_id', $userId)->get()->getRowArray();
        if (! $row) return false;
        $set = [];
        if (isset($data['name']) && trim((string) $data['name']) !== '') $set['name'] = mb_substr(trim((string) $data['name']), 0, 60);
        if (is_array($data['features'] ?? null)) {
            $f = self::device($row)['features'];
            foreach ($data['features'] as $k => $v) if (isset(self::FEATURES[$k])) $f[$k] = (bool) $v;
            $set['features'] = json_encode(array_map('intval', $f));
        }
        if (! empty($data['main'])) {
            self::db()->table('x_devices')->where('user_id', $userId)->update(['is_main' => 0]);
            $set['is_main'] = 1;
        }
        if ($set) self::db()->table('x_devices')->where('id', $id)->update($set);
        return true;
    }

    public static function dropDevice(int $userId, int $id): bool
    {
        self::db()->table('x_devices')->where('id', $id)->where('user_id', $userId)->delete();
        return self::db()->affectedRows() > 0;
    }

    /** The watch row of the key's owner, with 'device' (the browser this key was made for). */
    public static function byToken(string $token, string $version = ''): ?array
    {
        if (! preg_match('/^mvx_[a-f0-9]{48}$/', $token)) return null;
        $d = self::db()->table('x_devices')->where('token_hash', hash('sha256', $token))->get()->getRowArray();
        if (! $d) return null;
        $w = self::forUser((int) $d['user_id']);
        if (! $d['last_seen_at'] || strtotime($d['last_seen_at'] . ' UTC') < time() - 60 || ($version !== '' && $version !== $d['version'])) {
            $seen = ['last_seen_at' => gmdate('Y-m-d H:i:s')] + ($version !== '' ? ['version' => mb_substr($version, 0, 20)] : []);
            self::db()->table('x_devices')->where('id', $d['id'])->update($seen);
        }
        return $w + ['device' => self::device($d)];
    }

    public static function kst(int $ts, string $fmt = 'm-d H:i'): string
    {
        return (new \DateTimeImmutable('@' . $ts))->setTimezone(new \DateTimeZone('Asia/Seoul'))->format($fmt);
    }
}
