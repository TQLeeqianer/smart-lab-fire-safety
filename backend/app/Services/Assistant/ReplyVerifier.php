<?php

namespace App\Services\Assistant;

/**
 * The number check that runs in code after the AI writes a reply (the same idea as the BossBuddy bot): every number,
 * time and date in the reply must appear in this turn's evidence, which is the tool results and the person's own
 * message. A reply that fails is sent back for one rewrite and is then replaced by a safe answer, so the bot cannot
 * make up a temperature, a count or a time.
 */
final class ReplyVerifier
{
    private const MONTHS = 'jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec';

    /** "6 Dec", "6 December" or "6 Sept", but not "6 marks": the word must be a month. */
    private const DAY_MONTH = '/\b(\d{1,2})\s+(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)(?:uary|ruary|ch|il|e|y|ust|t|tember|ober|ember)?\b/i';

    /** A number followed by one of these is a measured value and is always checked, however small. */
    private const UNIT_AFTER = '/^\s*(°\s*c|c\b|%|ppm|s\b|sec|second|min|minute|hour|hr|h\b|alert|sensor|node|people|person|time|day|week|秒|分钟|分|小时|次|个|台|度|人|天|saat|minit|jam|kali|orang|hari)/iu';

    /**
     * @param  list<string>  $evidence
     * @return array{ok: bool, ungrounded: list<string>, checked: int}
     */
    public function verify(string $reply, array $evidence): array
    {
        $ev = $this->collect(implode("\n", $evidence));
        $ungrounded = [];
        $checked = 0;
        $rest = $reply;

        preg_match_all('/(?<![\d.])(\d{1,2}):(\d{2})(?![\d])/', $reply, $times, PREG_SET_ORDER);
        foreach ($times as $m) {
            $checked++;
            if (! isset($ev['times'][sprintf('%02d:%s', (int) $m[1], $m[2])])) {
                $ungrounded[] = $m[0];
            }
        }
        $rest = preg_replace('/(?<![\d.])\d{1,2}:\d{2}(?![\d])/', ' ', $rest);

        // ISO dates first, so the "06" of 2026-12-06 is never read as a day before the next word.
        preg_match_all('/\b(\d{4})-(\d{2})-(\d{2})\b/', $rest, $isoDates, PREG_SET_ORDER);
        foreach ($isoDates as $m) {
            $checked++;
            $month = explode('|', self::MONTHS)[(int) $m[2] - 1] ?? null;
            if (! $month || ! isset($ev['dates'][((int) $m[3]).' '.$month])) {
                $ungrounded[] = $m[0];
            }
        }
        $rest = preg_replace('/\b\d{4}-\d{2}-\d{2}\b/', ' ', $rest);
        preg_match_all(self::DAY_MONTH, $rest, $dates, PREG_SET_ORDER);
        foreach ($dates as $m) {
            $checked++;
            if (! isset($ev['dates'][((int) $m[1]).' '.strtolower($m[2])])) {
                $ungrounded[] = $m[0];
            }
        }
        $rest = preg_replace(self::DAY_MONTH, ' ', $rest);
        // Names such as NODE-001, SCI-101 or alert #12 are labels, not amounts; they are checked as words below.
        preg_match_all('/#(\d+)|\b[A-Z][A-Z0-9]*-\d+[A-Z0-9-]*\b/u', $rest, $labels, PREG_SET_ORDER);
        foreach ($labels as $m) {
            $checked++;
            if (! str_contains($ev['text'], strtolower($m[0])) && ! (isset($m[1]) && $m[1] !== '' && in_array((float) $m[1], $ev['nums'], true))) {
                $ungrounded[] = $m[0];
            }
        }
        $rest = preg_replace('/#\d+|\b[A-Z][A-Z0-9]*-\d+[A-Z0-9-]*\b/u', ' ', $rest);

        preg_match_all('/\d[\d,]*(?:\.\d+)?/u', $rest, $numbers, PREG_OFFSET_CAPTURE);
        foreach ($numbers[0] as [$raw, $offset]) {
            $n = (float) str_replace(',', '', $raw);
            $after = substr($rest, $offset + strlen($raw));
            $hasUnit = (bool) preg_match(self::UNIT_AFTER, $after);
            // Small counting words (list markers, "step 2") are fine without a unit.
            if (! $hasUnit && floor($n) === $n && $n <= 10) {
                continue;
            }
            $checked++;
            if (! $this->grounded($n, $ev['nums'])) {
                $ungrounded[] = trim($raw);
            }
        }

        $ungrounded = array_values(array_unique($ungrounded));

        return ['ok' => $ungrounded === [], 'ungrounded' => $ungrounded, 'checked' => $checked];
    }

    /** @return array{nums: list<float>, times: array<string, true>, dates: array<string, true>, text: string} */
    private function collect(string $text): array
    {
        $times = [];
        preg_match_all('/(?<![\d.])(\d{1,2}):(\d{2})(?![\d])/', $text, $m, PREG_SET_ORDER);
        foreach ($m as $t) {
            $times[sprintf('%02d:%s', (int) $t[1], $t[2])] = true;
        }
        $dates = [];
        preg_match_all('/\b(\d{1,2})\s+('.self::MONTHS.')/i', $text, $m, PREG_SET_ORDER);
        foreach ($m as $d) {
            $dates[((int) $d[1]).' '.strtolower($d[2])] = true;
        }
        preg_match_all('/\b(\d{4})-(\d{2})-(\d{2})/', $text, $m, PREG_SET_ORDER);
        foreach ($m as $d) {
            $month = explode('|', self::MONTHS)[(int) $d[2] - 1] ?? null;
            if ($month) {
                $dates[((int) $d[3]).' '.$month] = true;
            }
        }
        preg_match_all('/-?\d[\d,]*(?:\.\d+)?/', $text, $m);
        $nums = array_values(array_unique(array_map(fn ($x) => abs((float) str_replace(',', '', $x)), $m[0]), SORT_REGULAR));

        return ['nums' => $nums, 'times' => $times, 'dates' => $dates, 'text' => strtolower($text)];
    }

    /** @param list<float> $evidence */
    private function grounded(float $n, array $evidence): bool
    {
        foreach ($evidence as $e) {
            if (abs($n - $e) < 1e-9) {
                return true;
            }
            // The reply may round a value from the evidence: 41.37 -> 41.4 or 41.
            foreach ([0, 1, 2] as $dp) {
                $f = 10 ** $dp;
                if (abs(round($e * $f) / $f - $n) < 1e-9 || abs(floor($e * $f) / $f - $n) < 1e-9) {
                    return true;
                }
            }
        }

        return false;
    }
}
