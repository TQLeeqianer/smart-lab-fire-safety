<?php

namespace Tests\Unit;

use App\Models\SafetyDrill;
use App\Services\SafetyDrillTemplateService;
use PHPUnit\Framework\TestCase;

class SafetyDrillTemplateServiceTest extends TestCase
{
    public function test_it_exposes_exactly_four_stable_five_task_scenarios(): void
    {
        $templates = (new SafetyDrillTemplateService)->templates();

        $this->assertSame([
            SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
            SafetyDrill::SCENARIO_HIGH_SMOKE,
            SafetyDrill::SCENARIO_FLAME_DETECTED,
            SafetyDrill::SCENARIO_SENSOR_OFFLINE,
        ], array_keys($templates));

        $expectedCodes = [
            SafetyDrill::SCENARIO_HIGH_TEMPERATURE => ['HT-ACK', 'HT-ASSIGN', 'HT-RESTRICT', 'HT-REVIEW', 'HT-RECORD'],
            SafetyDrill::SCENARIO_HIGH_SMOKE => ['HS-ACK', 'HS-NOTIFY', 'HS-ACCOUNT', 'HS-REVIEW', 'HS-RECORD'],
            SafetyDrill::SCENARIO_FLAME_DETECTED => ['FD-ACK', 'FD-COMMS', 'FD-OUTSIDE', 'FD-REVIEW', 'FD-HANDOVER'],
            SafetyDrill::SCENARIO_SENSOR_OFFLINE => ['SO-ACK', 'SO-MONITOR', 'SO-REVIEW', 'SO-TICKET', 'SO-OUTCOME'],
        ];

        foreach ($templates as $scenario => $template) {
            $this->assertSame($scenario, $template['scenario']);
            $this->assertCount(5, $template['tasks']);
            $this->assertSame([1, 2, 3, 4, 5], array_column($template['tasks'], 'sequence'));
            $this->assertSame($expectedCodes[$scenario], array_column($template['tasks'], 'code'));
            $this->assertNotContains(false, array_column($template['tasks'], 'required'), true);
        }
    }

    public function test_template_wording_is_safe_and_contains_no_hazard_entry_instruction(): void
    {
        $templates = (new SafetyDrillTemplateService)->templates();
        $content = strtolower(json_encode($templates, JSON_THROW_ON_ERROR));

        foreach (['enter the fire', 'fight the fire', 'extinguish', 'approach the flame'] as $prohibited) {
            $this->assertStringNotContainsString($prohibited, $content);
        }

        $this->assertStringContainsString('safe location', $content);
        $this->assertStringContainsString('remotely', $content);
        $this->assertStringContainsString('simulation', $content);
    }
}
