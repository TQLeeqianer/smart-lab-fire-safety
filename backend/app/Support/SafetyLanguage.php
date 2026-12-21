<?php

namespace App\Support;

use App\Models\User;

/**
 * Which language the fire alarm screens speak to a person. Their own choice comes first; with none, the phone's or
 * browser's language; otherwise English. Not guessed from anything else about them.
 */
final class SafetyLanguage
{
    /** @var array<string, string> Code => the language's own name, as the switch shows it. */
    public const SUPPORTED = ['en' => 'English', 'ms' => 'Bahasa Melayu', 'zh' => '中文'];

    /** @param  string|null  $hint  An Accept-Language header or a locale such as "zh-CN" or "ms_MY". */
    public static function for(?User $user, ?string $hint = null): string
    {
        if ($user?->language && isset(self::SUPPORTED[$user->language])) {
            return $user->language;
        }
        foreach (preg_split('/\s*,\s*/', (string) $hint) as $part) {
            $code = strtolower(substr(trim($part), 0, 2));
            if (isset(self::SUPPORTED[$code])) {
                return $code;
            }
            if ($code === 'id') {
                return 'ms';
            }
        }

        return 'en';
    }

    public static function line(string $key, string $language, array $replace = []): string
    {
        return __('safety.'.$key, $replace, $language);
    }

    /** @return array<string, string> Every label the alarm screens use, for the app to show. */
    public static function labels(string $language): array
    {
        return __('safety.ui', [], $language);
    }
}
