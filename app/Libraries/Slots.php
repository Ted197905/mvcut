<?php

namespace App\Libraries;

/**
 * When the next X post can go out: the account's posting grid (x_watch.slot_type) with the minimum gap and the
 * daily limit kept against the slots it handed out before. Send to X (라이브러리) opens the
 * composer with this time set.
 */
class Slots
{
    /** Posting grids (KST): first slot, last possible slot, minutes between slots [min, max] (max > min: random per slot). */
    public const SLOT_TYPES = [
        'q15'  => ['label' => '09:05~22:00 15분', 'from' => '09:05', 'to' => '22:00', 'step' => [15, 15]],
        'q20'  => ['label' => '10:00~22:00 20분', 'from' => '10:00', 'to' => '22:00', 'step' => [20, 20]],
        'rand' => ['label' => '09:05~22:00 15~30분 랜덤', 'from' => '09:05', 'to' => '22:00', 'step' => [15, 30]],
    ];
    public const SLOT_STEP = 15;      // minutes: the least gap kept to anything taken
    public const LEAD_MIN  = 12;      // a slot must be at least this far ahead 

    /** The account's posting grid type (a key of SLOT_TYPES). */
    public static function slotType(int $userId): string
    {
        $t = (string) (XWatch::forUser($userId)['slot_type'] ?? '');
        return isset(self::SLOT_TYPES[$t]) ? $t : 'q15';
    }

    /**
     * Unix timestamps of the posting grid (SLOT_TYPES[$type]) for `days` days from today. A random grid
     * is seeded with the date, so a day's grid stays the same on every call: the first slot 0-10 min after
     * `from`, then steps in [min, max] where two steps in a row differ by 4+ minutes (21, 21 looked fixed).
     */
    public static function grid(int $days = 3, string $type = 'q15'): array
    {
        $g   = self::SLOT_TYPES[$type] ?? self::SLOT_TYPES['q15'];
        [$lo, $hi] = $g['step'];
        $tz  = new \DateTimeZone('Asia/Seoul');
        $out = [];
        $day = new \DateTimeImmutable('today', $tz);
        for ($i = 0; $i < $days; $i++) {
            $t    = $day->modify($g['from']);
            $last = $day->modify($g['to']);
            $rand = $hi > $lo;
            if ($rand) {
                mt_srand(crc32('mvcut-slots-' . $day->format('Y-m-d')));
                $t = $t->modify('+' . mt_rand(0, 10) . ' minutes');
            }
            $prev = 0;
            while ($t <= $last) {
                $out[] = $t->getTimestamp();
                $step = $lo;
                if ($rand) {
                    for ($k = 0; $k < 6; $k++) {
                        $step = mt_rand($lo, $hi);
                        if (abs($step - $prev) >= 4) break;
                    }
                }
                $prev = $step;
                $t = $t->modify('+' . $step . ' minutes');
            }
            if ($rand) mt_srand();   // back to a random seed for everything else
            $day = $day->modify('+1 day');
        }
        return $out;
    }

    /** Times (unix) already spoken for: the slots Send to X was given before (x_watch.scheduled: [{at}], see book()). */
    public static function taken(int $userId): array
    {
        $out = [];
        foreach (json_decode((string) (XWatch::forUser($userId)['scheduled'] ?? ''), true) ?: [] as $i) {
            if (! empty($i['at'])) $out[] = (int) $i['at'];
        }
        sort($out);
        return $out;
    }

    /** Send to X got this slot: the next one asked for is a different one. Slots more than a day old are dropped. */
    public static function book(int $userId, int $slot): void
    {
        $keep = array_filter(self::taken($userId), static fn ($t) => $t > time() - 86400 && $t !== $slot);
        $keep[] = $slot;
        XWatch::update($userId, ['scheduled' => json_encode(array_map(static fn ($t) => ['at' => $t], array_values($keep)))]);
    }

    /** The first free grid slot (unix) at least LEAD_MIN ahead, keeping the account's minimum gap to everything taken. */
    public static function nextSlot(int $userId, ?int $notBefore = null): ?int
    {
        $watch = XWatch::forUser($userId);
        $gap   = max(self::SLOT_STEP, (int) $watch['gap_min']) * 60;
        $dayMax = max(1, (int) $watch['day_max']);
        $taken = self::taken($userId);
        $from  = max(time() + self::LEAD_MIN * 60, $notBefore ?? 0);
        foreach (self::grid(5, self::slotType($userId)) as $t) {
            if ($t < $from) continue;
            $ok = true;
            foreach ($taken as $x) {
                if (abs($t - $x) < $gap) { $ok = false; break; }
            }
            if (! $ok) continue;
            $dayStart = intdiv($t, 86400) * 86400;   // X's daily limit resets at 00:00 UTC (09:00 KST)
            $inDay = count(array_filter($taken, static fn ($x) => $x >= $dayStart && $x < $dayStart + 86400));
            if ($inDay >= $dayMax) continue;
            return $t;
        }
        return null;
    }

    /**
     * The first free slot (unix) on the KST day `$day` (Y-m-d), null when that day has none left.
     * `$force` (the user said "book it anyway"): the daily limit is not counted and the grid goes on past its last
     * slot in the same steps until midnight; the gap to everything taken is still kept.
     */
    public static function daySlot(int $userId, string $day, bool $force = false): ?int
    {
        $start = (new \DateTimeImmutable($day, new \DateTimeZone('Asia/Seoul')))->getTimestamp();
        $slot  = self::nextSlot($userId, $start);
        if ($slot !== null && $slot < $start + 86400) return $slot;
        if (! $force) return null;
        $type = self::slotType($userId);
        $grid = array_values(array_filter(self::grid(5, $type), static fn ($t) => $t >= $start && $t < $start + 86400));
        if ($grid === []) return null;
        $step = self::SLOT_TYPES[$type]['step'][0] * 60;
        for ($t = end($grid) + $step; $t < $start + 86400; $t += $step) $grid[] = $t;
        $gap   = max(self::SLOT_STEP, (int) XWatch::forUser($userId)['gap_min']) * 60;
        $taken = self::taken($userId);
        $from  = time() + self::LEAD_MIN * 60;
        foreach ($grid as $t) {
            if ($t < $from) continue;
            foreach ($taken as $x) if (abs($t - $x) < $gap) continue 2;
            return $t;
        }
        return null;
    }

    /** The day buttons of Send to X: 오늘 / 내일 (KST) as [date Y-m-d, label, selectable, default]; the default is the day of the next free slot. */
    public static function days(int $userId): array
    {
        $tz    = new \DateTimeZone('Asia/Seoul');
        $today = new \DateTimeImmutable('today', $tz);
        $next  = self::nextSlot($userId);
        $def   = $next ? (new \DateTimeImmutable('@' . $next))->setTimezone($tz)->format('Y-m-d') : '';
        $out   = [];
        foreach ([0 => '오늘', 1 => '내일'] as $off => $name) {
            $d = $today->modify('+' . $off . ' day');
            $out[] = ['date' => $d->format('Y-m-d'), 'label' => $name . '(' . $d->format('n/j') . ')', 'ok' => true, 'default' => $d->format('Y-m-d') === $def];
        }
        return $out;
    }
}
