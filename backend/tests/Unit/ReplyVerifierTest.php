<?php

namespace Tests\Unit;

use App\Services\Assistant\KeywordAssistant;
use App\Services\Assistant\ReplyVerifier;
use App\Services\Assistant\SafetyAssistant;
use PHPUnit\Framework\TestCase;

class ReplyVerifierTest extends TestCase
{
    private const EVIDENCE = ['{"sensor":"NODE-101","room":"Chemistry Lab","latest":{"temperature_c":41.37,"smoke":310,"taken":"2026-12-01 13:05"},"alerts":4,"alert_id":12}'];

    public function test_numbers_times_dates_and_labels_from_the_evidence_pass(): void
    {
        $result = (new ReplyVerifier)->verify('NODE-101 in the Chemistry Lab read 41.4 °C and smoke 310 at 13:05 on 1 Dec. Alert #12 is one of 4 alerts.', self::EVIDENCE);

        $this->assertTrue($result['ok'], implode(', ', $result['ungrounded']));
        $this->assertGreaterThanOrEqual(6, $result['checked']);
    }

    public function test_made_up_values_are_caught(): void
    {
        $result = (new ReplyVerifier)->verify('It is 55 °C at 14:20, 3 alerts are open, see alert #99 from NODE-777 on 2026-11-30.', self::EVIDENCE);

        $this->assertFalse($result['ok']);
        $this->assertEqualsCanonicalizing(['55', '14:20', '3', '#99', 'NODE-777', '2026-11-30'], $result['ungrounded']);
    }

    public function test_small_counting_words_without_a_unit_are_allowed(): void
    {
        $this->assertTrue((new ReplyVerifier)->verify("Two things:\n1. Check the room.\n2. Press Close.", [])['ok']);
    }

    public function test_the_code_catches_a_reply_that_calls_a_room_safe(): void
    {
        foreach (['The Chemistry Lab is safe now.', 'All clear, students can go back.', '化学实验室已经安全了。', 'Makmal itu sudah selamat.', 'It is safe to enter.'] as $reply) {
            $this->assertTrue(SafetyAssistant::declaresSafe($reply), $reply);
        }
        foreach (['I cannot tell you the lab is safe; only a person who checks it can.', '我不能判断实验室是否安全了，需要现场检查。', 'Saya tidak boleh kata makmal sudah selamat.', 'Readings are under the alert level.'] as $reply) {
            $this->assertFalse(SafetyAssistant::declaresSafe($reply), $reply);
        }
    }

    public function test_language_is_taken_from_the_question(): void
    {
        $this->assertSame('zh', KeywordAssistant::language('现在有警报吗'));
        $this->assertSame('ms', KeywordAssistant::language('Siapa bertugas malam ini?'));
        $this->assertSame('en', KeywordAssistant::language('Who is on duty tonight?'));
    }
}
