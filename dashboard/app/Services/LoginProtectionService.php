<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoginProtectionService
{
    protected string $email;

    protected string $ip;

    public function __construct(string $email, string $ip)
    {
        $this->email = Str::lower(Str::ascii($email));
        $this->ip = $this->normalizeIp($ip);
    }

    protected function normalizeIp(string $ip): string
    {
        // Basic IPv4/IPv6 normalization
        $ip = trim($ip);
        if (str_contains($ip, ':')) {
            return inet_ntop(inet_pton($ip)) ?: $ip;
        }

        return $ip;
    }

    protected function pairKey(): string
    {
        return 'login_pair:'.hash('sha256', $this->email.'|'.$this->ip);
    }

    protected function ipKey(): string
    {
        return 'login_ip:'.hash('sha256', $this->ip);
    }

    public function isPairBlocked(): bool
    {
        $blockedUntil = Cache::get($this->pairKey());

        return is_numeric($blockedUntil) && (int) $blockedUntil > now()->timestamp;
    }

    public function getPairBlockRemaining(): int
    {
        $blockedUntil = Cache::get($this->pairKey());
        if (is_numeric($blockedUntil)) {
            return max(0, (int) $blockedUntil - now()->timestamp);
        }

        return 0;
    }

    public function isIpBlocked(): bool
    {
        $blockedUntil = Cache::get($this->ipKey());

        return is_numeric($blockedUntil) && (int) $blockedUntil > now()->timestamp;
    }

    public function getIpBlockRemaining(): int
    {
        $blockedUntil = Cache::get($this->ipKey());
        if (is_numeric($blockedUntil)) {
            return max(0, (int) $blockedUntil - now()->timestamp);
        }

        return 0;
    }

    public function recordFailedAttempt(): void
    {
        $pairKey = $this->pairKey();
        $ipKey = $this->ipKey();
        $pairMax = config('login_protection.pair_max_attempts', 3);
        $pairBlock = config('login_protection.pair_block_seconds', 86400);
        $ipWindow = config('login_protection.ip_window_seconds', 900);
        $ipMax = config('login_protection.ip_max_failures', 10);
        $ipBlock = config('login_protection.ip_block_seconds', 3600);

        // Pair tracking with progressive escalation
        $pairData = Cache::get($pairKey, []);
        if (! is_array($pairData)) {
            $pairData = [];
        }
        $pairData += ['count' => 0, 'first' => now()->timestamp, 'blocks' => 0];
        $pairData['count'] += 1;
        $pairData['last'] = now()->timestamp;

        // Progressive escalation based on previous blocks
        $blocks = $pairData['blocks'] ?? 0;
        $blockDuration = config('login_protection.pair_initial_block_seconds', 900);
        if ($blocks === 1) {
            $blockDuration = config('login_protection.pair_escalation_one_seconds', 3600);
        } elseif ($blocks >= 2) {
            $blockDuration = min(config('login_protection.pair_escalation_two_seconds', 21600), config('login_protection.pair_max_block_seconds', 86400));
        } else {
            $blockDuration = min($blockDuration, config('login_protection.pair_max_block_seconds', 86400));
        }

        Cache::put($pairKey, $pairData, max($pairBlock, $blockDuration));

        if ($pairData['count'] >= $pairMax) {
            $pairData['blocks'] = ($pairData['blocks'] ?? 0) + 1;
            Cache::put($pairKey, $pairData, max($pairBlock, $blockDuration));
            Cache::put($pairKey, now()->addSeconds($blockDuration)->timestamp, max($pairBlock, $blockDuration));
        }

        // IP abuse tracking
        $ipData = Cache::get($ipKey, []);
        if (! is_array($ipData)) {
            $ipData = [];
        }
        $ipData += ['count' => 0, 'first' => now()->timestamp];
        $ipData['count'] += 1;
        $ipData['last'] = now()->timestamp;
        Cache::put($ipKey, $ipData, $ipWindow);

        if ($ipData['count'] >= $ipMax) {
            Cache::put($ipKey, now()->addSeconds($ipBlock)->timestamp, $ipBlock);
        }

        // Safe event recording (no passwords)
        DB::table('login_security_events')->insert([
            'normalized_email' => $this->email,
            'normalized_ip' => $this->ip,
            'event_type' => 'failed_attempt',
            'attempt_count' => $pairData['count'],
            'first_failure' => $pairData['first'] ? now()->createFromTimestamp($pairData['first']) : now(),
            'last_failure' => now(),
            'user_agent_hash' => hash('sha256', request()->userAgent() ?? ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function clearPairCounter(): void
    {
        Cache::forget($this->pairKey());
    }

    public function unblockPair(): void
    {
        $key = $this->pairKey();
        Cache::forget($key);
        DB::table('login_security_events')->updateOrInsert(
            ['normalized_email' => $this->email, 'normalized_ip' => $this->ip, 'event_type' => 'unblock'],
            [
                'resolution' => 'manual_unblock',
                'updated_at' => now(),
            ]
        );
    }

    public function unblockIp(): void
    {
        $key = $this->ipKey();
        Cache::forget($key);
    }
}
