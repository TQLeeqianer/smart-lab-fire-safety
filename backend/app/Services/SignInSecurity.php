<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Who has signed in to an account and who tried and failed, from the activity log, so people can spot someone
 * guessing their password and administrators can see an account under attack. Failed attempts are logged only for
 * email addresses that belong to an account.
 */
class SignInSecurity
{
    /** Failed attempts on one account within a day that are worth telling an administrator about. */
    public const FAILURE_LIMIT = 5;

    public const ACTIONS = ['auth.admin_login', 'auth.login_failed', 'auth.login_denied', 'auth.password_reset'];

    /**
     * The latest sign-ins and failed attempts on one account, newest first.
     *
     * @return Collection<int, array{ok: bool, label: string, at: Carbon, ip: ?string, device: string, new: bool}>
     */
    public function recentFor(User $user, int $limit = 10): Collection
    {
        $entries = $this->entries($user)->where('created_at', '>=', now()->subDays(90))->latest('created_at')->latest('id')->get();
        // A sign-in from a browser and address not used in the 90 days before it is marked as a new device.
        $seen = [];
        $isNew = [];
        foreach ($entries->reverse() as $entry) {
            if ($entry->action !== 'auth.admin_login') {
                continue;
            }
            $key = $entry->ip_address.'|'.self::device($entry->user_agent);
            $isNew[$entry->id] = $seen !== [] && ! isset($seen[$key]);
            $seen[$key] = true;
        }

        return $entries->take($limit)->map(fn (ActivityLog $entry) => [
            'ok' => in_array($entry->action, ['auth.admin_login', 'auth.password_reset'], true),
            'label' => match ($entry->action) {
                'auth.admin_login' => 'Signed in',
                'auth.password_reset' => 'Password changed with an emailed link',
                'auth.login_denied' => 'Right password, but no access to the portal',
                default => 'Wrong password',
            },
            'at' => $entry->created_at,
            'ip' => $entry->ip_address,
            'device' => self::device($entry->user_agent),
            'new' => $isNew[$entry->id] ?? false,
        ])->values();
    }

    /**
     * Failed attempts since the account last signed in successfully before the current sign-in.
     *
     * @return ?array{count: int, last: Carbon, ip: ?string}
     */
    public function failuresSinceLastVisit(User $user): ?array
    {
        $signIns = $this->entries($user)->where('action', 'auth.admin_login')->latest('created_at')->latest('id')->limit(2)->pluck('created_at');
        $failures = $this->entries($user)->where('action', 'auth.login_failed')
            ->when($signIns->get(1), fn ($query, $since) => $query->where('created_at', '>', $since))
            ->where('created_at', '>=', now()->subDays(30))
            ->latest('created_at')->get();

        return $failures->isEmpty() ? null : ['count' => $failures->count(), 'last' => $failures->first()->created_at, 'ip' => $failures->first()->ip_address];
    }

    /**
     * Accounts with many failed attempts in the last day, most first.
     *
     * @return Collection<int, array{user: User, count: int, last: Carbon, ips: list<string>}>
     */
    public function underAttack(): Collection
    {
        return ActivityLog::query()->where('action', 'auth.login_failed')->where('subject_type', (new User)->getMorphClass())
            ->where('created_at', '>=', now()->subDay())->latest('created_at')->get()
            ->groupBy('subject_id')
            ->filter(fn (Collection $failures) => $failures->count() >= self::FAILURE_LIMIT)
            ->map(fn (Collection $failures, $userId) => ['user' => User::query()->find($userId), 'count' => $failures->count(), 'last' => $failures->max('created_at'), 'ips' => $failures->pluck('ip_address')->filter()->unique()->values()->all()])
            ->filter(fn (array $item) => $item['user'] !== null)
            ->sortByDesc('count')->values();
    }

    /** "Chrome on Windows" from a browser's user agent. */
    public static function device(?string $agent): string
    {
        if (! $agent) {
            return 'Unknown browser';
        }
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'A browser',
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iPhone or iPad',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? "{$browser} on {$system}" : $browser;
    }

    private function entries(User $user)
    {
        return ActivityLog::query()->whereIn('action', self::ACTIONS)->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id);
    }
}
