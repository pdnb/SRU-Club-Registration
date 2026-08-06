<?php

namespace App\Services\Presence;

use App\Models\Club;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Session;

class PresenceTracker
{
    /** @var array{global: array<string, int>, clubs: array<int, array<string, int>>, visitor_club: array<string, int>, samples: list<array{t: int, total: int}>} */
    private static array $memory = [
        'global' => [],
        'clubs' => [],
        'visitor_club' => [],
        'samples' => [],
    ];

    private static int $lastSampleAt = 0;

    public function heartbeat(?int $clubId = null): void
    {
        $visitorId = $this->visitorId();
        $now = now()->getTimestamp();

        if ($this->driver() === 'array') {
            $this->heartbeatArray($visitorId, $now, $clubId);

            return;
        }

        $this->heartbeatRedis($visitorId, $now, $clubId);
    }

    /**
     * @return array{
     *     total: int,
     *     by_club: list<array{club_id: int, name: string, count: int}>,
     *     trend: list<array{t: int, total: int}>,
     *     sampled_at: string
     * }
     */
    public function snapshot(): array
    {
        $now = now()->getTimestamp();
        $this->prune($now);
        $this->maybeSample($now);

        $total = $this->countGlobal($now);
        $byClub = $this->topClubs($now);
        $trend = $this->trendSamples();

        return [
            'total' => $total,
            'by_club' => $byClub,
            'trend' => $trend,
            'sampled_at' => now()->toIso8601String(),
        ];
    }

    public function visitorId(): string
    {
        $sessionId = Session::getId();

        if ($sessionId === '') {
            $sessionId = 'anon-'.bin2hex(random_bytes(8));
        }

        return hash('xxh3', $sessionId);
    }

    public function resetMemory(): void
    {
        self::$memory = [
            'global' => [],
            'clubs' => [],
            'visitor_club' => [],
            'samples' => [],
        ];
        self::$lastSampleAt = 0;
    }

    private function driver(): string
    {
        return (string) config('presence.driver', 'redis');
    }

    private function window(): int
    {
        return (int) config('presence.active_window_seconds', 60);
    }

    private function heartbeatArray(string $visitorId, int $now, ?int $clubId): void
    {
        self::$memory['global'][$visitorId] = $now;

        $previousClubId = self::$memory['visitor_club'][$visitorId] ?? null;

        if ($previousClubId !== null && $previousClubId !== $clubId) {
            unset(self::$memory['clubs'][$previousClubId][$visitorId]);
            if ((self::$memory['clubs'][$previousClubId] ?? []) === []) {
                unset(self::$memory['clubs'][$previousClubId]);
            }
        }

        if ($clubId !== null) {
            self::$memory['clubs'][$clubId][$visitorId] = $now;
            self::$memory['visitor_club'][$visitorId] = $clubId;
        } else {
            unset(self::$memory['visitor_club'][$visitorId]);
        }

        $this->maybeSample($now);
    }

    private function heartbeatRedis(string $visitorId, int $now, ?int $clubId): void
    {
        $redis = $this->redis();
        $globalKey = (string) config('presence.keys.global');
        $visitorClubKey = (string) config('presence.keys.visitor_club');
        $clubIndexKey = (string) config('presence.keys.club_index');
        $cutoff = $now - $this->window();

        $redis->zadd($globalKey, $now, $visitorId);
        $redis->zremrangebyscore($globalKey, '-inf', (string) $cutoff);

        $previousClubId = $redis->hget($visitorClubKey, $visitorId);
        $previousClubId = $previousClubId !== null && $previousClubId !== false
            ? (int) $previousClubId
            : null;

        if ($previousClubId !== null && $previousClubId !== $clubId) {
            $oldClubKey = sprintf((string) config('presence.keys.club'), $previousClubId);
            $redis->zrem($oldClubKey, $visitorId);
        }

        if ($clubId !== null) {
            $clubKey = sprintf((string) config('presence.keys.club'), $clubId);
            $redis->zadd($clubKey, $now, $visitorId);
            $redis->zremrangebyscore($clubKey, '-inf', (string) $cutoff);
            $redis->hset($visitorClubKey, $visitorId, (string) $clubId);
            $redis->sadd($clubIndexKey, (string) $clubId);
        } else {
            $redis->hdel($visitorClubKey, $visitorId);
        }

        $total = (int) $redis->zcount($globalKey, (string) ($cutoff + 1), '+inf');
        $redis->set((string) config('presence.keys.concurrent'), (string) $total);

        $this->maybeSample($now);
    }

    private function prune(int $now): void
    {
        $cutoff = $now - $this->window();

        if ($this->driver() === 'array') {
            foreach (self::$memory['global'] as $id => $ts) {
                if ($ts < $cutoff) {
                    unset(self::$memory['global'][$id], self::$memory['visitor_club'][$id]);
                }
            }

            foreach (self::$memory['clubs'] as $clubId => $members) {
                foreach ($members as $id => $ts) {
                    if ($ts < $cutoff) {
                        unset(self::$memory['clubs'][$clubId][$id]);
                    }
                }
                if (self::$memory['clubs'][$clubId] === []) {
                    unset(self::$memory['clubs'][$clubId]);
                }
            }

            return;
        }

        $redis = $this->redis();
        $globalKey = (string) config('presence.keys.global');
        $redis->zremrangebyscore($globalKey, '-inf', (string) $cutoff);

        $clubIds = $redis->smembers((string) config('presence.keys.club_index')) ?: [];
        foreach ($clubIds as $clubId) {
            $clubKey = sprintf((string) config('presence.keys.club'), (int) $clubId);
            $redis->zremrangebyscore($clubKey, '-inf', (string) $cutoff);
            if ((int) $redis->zcard($clubKey) === 0) {
                $redis->srem((string) config('presence.keys.club_index'), (string) $clubId);
            }
        }
    }

    private function countGlobal(int $now): int
    {
        $cutoff = $now - $this->window();

        if ($this->driver() === 'array') {
            return count(array_filter(
                self::$memory['global'],
                static fn (int $ts): bool => $ts >= $cutoff
            ));
        }

        $redis = $this->redis();
        $globalKey = (string) config('presence.keys.global');

        return (int) $redis->zcount($globalKey, (string) ($cutoff + 1), '+inf');
    }

    /**
     * @return list<array{club_id: int, name: string, count: int}>
     */
    private function topClubs(int $now): array
    {
        $cutoff = $now - $this->window();
        $topN = (int) config('presence.club_top_n', 20);
        $counts = [];

        if ($this->driver() === 'array') {
            foreach (self::$memory['clubs'] as $clubId => $members) {
                $count = count(array_filter(
                    $members,
                    static fn (int $ts): bool => $ts >= $cutoff
                ));
                if ($count > 0) {
                    $counts[(int) $clubId] = $count;
                }
            }
        } else {
            $redis = $this->redis();
            $clubIds = $redis->smembers((string) config('presence.keys.club_index')) ?: [];
            foreach ($clubIds as $clubId) {
                $id = (int) $clubId;
                $clubKey = sprintf((string) config('presence.keys.club'), $id);
                $count = (int) $redis->zcount($clubKey, (string) ($cutoff + 1), '+inf');
                if ($count > 0) {
                    $counts[$id] = $count;
                }
            }
        }

        arsort($counts);
        $counts = array_slice($counts, 0, $topN, true);

        if ($counts === []) {
            return [];
        }

        $names = Club::query()
            ->whereIn('id', array_keys($counts))
            ->pluck('name', 'id');

        $rows = [];
        foreach ($counts as $clubId => $count) {
            $rows[] = [
                'club_id' => $clubId,
                'name' => (string) ($names[$clubId] ?? "Club #{$clubId}"),
                'count' => $count,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{t: int, total: int}>
     */
    private function trendSamples(): array
    {
        $maxSamples = (int) ceil(
            ((int) config('presence.trend_minutes', 15) * 60)
            / max(1, (int) config('presence.sample_interval_seconds', 10))
        );

        if ($this->driver() === 'array') {
            return array_slice(self::$memory['samples'], -$maxSamples);
        }

        $redis = $this->redis();
        $raw = $redis->lrange((string) config('presence.keys.samples'), 0, $maxSamples - 1) ?: [];
        $samples = [];

        foreach (array_reverse($raw) as $item) {
            $decoded = json_decode((string) $item, true);
            if (is_array($decoded) && isset($decoded['t'], $decoded['total'])) {
                $samples[] = [
                    't' => (int) $decoded['t'],
                    'total' => (int) $decoded['total'],
                ];
            }
        }

        return $samples;
    }

    private function maybeSample(int $now): void
    {
        $interval = (int) config('presence.sample_interval_seconds', 10);
        $maxSamples = (int) ceil(
            ((int) config('presence.trend_minutes', 15) * 60)
            / max(1, $interval)
        );

        if ($this->driver() === 'array') {
            if (self::$lastSampleAt > 0 && ($now - self::$lastSampleAt) < $interval) {
                return;
            }

            self::$lastSampleAt = $now;
            $total = $this->countGlobal($now);
            self::$memory['samples'][] = ['t' => $now, 'total' => $total];
            if (count(self::$memory['samples']) > $maxSamples) {
                self::$memory['samples'] = array_slice(self::$memory['samples'], -$maxSamples);
            }

            return;
        }

        $redis = $this->redis();
        $lockKey = (string) config('presence.keys.sample_lock');

        if (! $redis->set($lockKey, '1', 'EX', $interval, 'NX')) {
            return;
        }

        $total = $this->countGlobal($now);
        $payload = json_encode(['t' => $now, 'total' => $total], JSON_THROW_ON_ERROR);
        $samplesKey = (string) config('presence.keys.samples');
        $redis->lpush($samplesKey, $payload);
        $redis->ltrim($samplesKey, 0, $maxSamples - 1);
        $redis->set((string) config('presence.keys.concurrent'), (string) $total);
    }

    private function redis(): Connection
    {
        return Redis::connection((string) config('presence.redis_connection', 'default'));
    }
}
