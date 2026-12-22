<?php

namespace App\Services\VoiceCall;

/**
 * Who may use a call page, the same idea as BossBuddy's signed /call link: the link carries a signed, short-lived
 * token, so the page needs no login (the fire brigade has no SafeLab account) and nobody can guess one.
 *
 * mode "staff": a SafeLab chat or staff member asking about alerts (optionally about one alert).
 * mode "brigade": the fire brigade contact answering SafeLab's call about one alert.
 */
final class CallToken
{
    public const STAFF = 'staff';

    public const BRIGADE = 'brigade';

    public const STAFF_HOURS = 12;

    public const BRIGADE_HOURS = 6;

    public function __construct(
        public readonly string $mode,
        public readonly ?int $alertId,
        public readonly ?int $userId,
        public readonly int $expires,
        /** The private Telegram chat the call was opened from: each answer is also kept there as the call record. */
        public readonly ?string $chatId = null,
    ) {}

    public static function staff(?int $alertId, ?int $userId, ?int $now = null, ?string $chatId = null): self
    {
        return new self(self::STAFF, $alertId, $userId, ($now ?? time()) + self::STAFF_HOURS * 3600, $chatId);
    }

    public static function brigade(int $alertId, ?int $now = null): self
    {
        return new self(self::BRIGADE, $alertId, null, ($now ?? time()) + self::BRIGADE_HOURS * 3600);
    }

    public function sign(): string
    {
        $body = self::b64(json_encode(array_filter(['m' => $this->mode, 'a' => $this->alertId, 'u' => $this->userId, 'e' => $this->expires, 'c' => $this->chatId], fn ($value) => $value !== null)));

        return $body.'.'.self::signature($body);
    }

    /** The token's contents, or null when it is forged, broken or expired. */
    public static function verify(?string $token, ?int $now = null): ?self
    {
        if (! is_string($token) || substr_count($token, '.') !== 1) {
            return null;
        }
        [$body, $signature] = explode('.', $token);
        if (! hash_equals(self::signature($body), $signature)) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($body, '-_', '+/')), true);
        if (! is_array($data) || ! in_array($data['m'] ?? null, [self::STAFF, self::BRIGADE], true) || (int) ($data['e'] ?? 0) < ($now ?? time())) {
            return null;
        }
        $alertId = isset($data['a']) ? (int) $data['a'] : null;
        if ($data['m'] === self::BRIGADE && ! $alertId) {
            return null;
        }

        return new self($data['m'], $alertId, isset($data['u']) ? (int) $data['u'] : null, (int) $data['e'], isset($data['c']) ? (string) $data['c'] : null);
    }

    /** The call page's address for this token, on the public address Telegram and phones can reach. */
    public function url(): string
    {
        return rtrim((string) config('app.url'), '/').'/call?t='.$this->sign();
    }

    private static function signature(string $body): string
    {
        return self::b64(hash_hmac('sha256', 'safelab-call:'.$body, (string) config('app.key'), true));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
