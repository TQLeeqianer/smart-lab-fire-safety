<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\NotificationLogs;
use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\SensorNode;
use App\Models\User;
use App\Support\ActivityText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class ActivityLogTextTest extends TestCase
{
    use RefreshDatabase;

    /** A new kind of record must come with its plain words, or the page goes back to showing codes. */
    public function test_every_action_the_code_records_has_a_plain_title(): void
    {
        $missing = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if (! str_contains($file->getContents(), 'ActivityLogger')) {
                continue;
            }
            preg_match_all('/->record\(\s*(?:[^\',()]*\?\s*)?\'([a-z_]+\.[a-z_]+)\'(?:\s*:\s*\'([a-z_]+\.[a-z_]+)\')?/', $file->getContents(), $found);
            $missing = [...$missing, ...array_diff(array_filter([...$found[1], ...$found[2]]), array_keys(ActivityText::TITLES))];
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function test_rows_read_as_plain_sentences(): void
    {
        $alert = $this->alert();
        $lee = User::factory()->create(['full_name' => 'Lee Tester']);
        $this->log('alert.escalated', $alert, ['reason' => 'No acknowledgement after 2 minutes']);
        $this->log('alert.resolved', $alert, ['remarks' => 'Fire is out'], $lee);
        $this->log('telegram.assistant_reply', $alert, ['chat_hash' => 'abc123', 'question' => 'what is happening now?', 'reply' => "**0** open alerts.\nAll calm.", 'model' => 'claude:x'], $lee);

        $rows = ActivityText::rows(ActivityLog::query()->with('user')->latest('id')->get());

        $this->assertSame(['Asked the Telegram assistant', 'Alert resolved', 'Alert sent again'], $rows->pluck('title')->all());
        $this->assertSame('“what is happening now?” Answer: 0 open alerts. All calm.', $rows[0]['text']);
        $this->assertSame("Flame in LAB01 Chemistry (alert #{$alert->id}). Note: “Fire is out”", $rows[1]['text']);
        $this->assertStringContainsString('SafeLab told the team again', $rows[2]['text']);
        $this->assertSame(['Lee Tester', 'Lee Tester', 'SafeLab (automatic)'], $rows->pluck('who')->all());
    }

    public function test_the_same_thing_repeated_is_one_line_with_a_count(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 4) as $time) {
            $this->log('auth.admin_login', $user, [], $user);
        }

        $rows = ActivityText::rows(ActivityLog::query()->with('user')->latest('id')->get());

        $this->assertCount(1, $rows);
        $this->assertSame(4, $rows[0]['times']);
    }

    public function test_old_rows_with_odd_contents_never_break_the_page(): void
    {
        foreach (array_keys(ActivityText::TITLES) as $action) {
            $odd = ['remarks' => ['x'], 'after' => 'x', 'date' => 'not a date', 'from' => [], 'room' => ['y'], 'reason' => ['z'], 'person' => [], 'question' => ['q'], 'fields' => [['f']], 'room_ids' => []];
            ActivityLog::query()->create(['action' => $action, 'subject_type' => 'App\\Models\\Gone', 'subject_id' => 1, 'metadata' => $odd, 'created_at' => now()]);
            ActivityLog::query()->create(['action' => $action, 'subject_type' => (new AlertEvent)->getMorphClass(), 'subject_id' => 999, 'created_at' => now()]);
        }
        ActivityLog::query()->create(['action' => 'something.brand_new', 'subject_type' => 'Asset', 'subject_id' => 1, 'created_at' => now()]);

        $rows = ActivityText::rows(ActivityLog::query()->with('user')->latest('id')->get());

        $this->assertSame('Something brand new', $rows[0]['title']);
    }

    public function test_each_kind_shows_only_its_own_rows(): void
    {
        $alert = $this->alert();
        $actions = ['alert.resolved' => 'alarms', 'telegram.button_responding' => 'alarms', 'telegram.assistant_reply' => 'telegram', 'roll_call.ended' => 'roll-call', 'auth.admin_login' => 'accounts', 'room.created' => 'setup'];
        ActivityLog::query()->delete();
        foreach (array_keys($actions) as $action) {
            $this->log($action, $alert);
        }

        foreach (array_keys(ActivityText::KINDS) as $kind) {
            $shown = ActivityText::onlyKind(ActivityLog::query(), $kind)->pluck('action')->sort()->values()->all();
            $this->assertSame(collect($actions)->filter(fn ($of) => $of === $kind)->keys()->sort()->values()->all(), $shown, $kind);
        }

        Livewire::test(NotificationLogs::class, ['page' => 'audit'])
            ->assertSee('Alert resolved')->assertSee('Today, ')
            ->set('auditKind', 'accounts')
            ->assertSee('Signed in')->assertDontSee('Alert resolved')
            ->call('resetAuditFilters')->assertSet('auditKind', 'All');
    }

    private function log(string $action, $subject, array $metadata = [], ?User $user = null): void
    {
        ActivityLog::query()->create(['user_id' => $user?->id, 'action' => $action, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'metadata' => $metadata ?: null, 'created_at' => now()]);
    }

    private function alert(): AlertEvent
    {
        $building = Building::query()->create(['code' => 'B1', 'name' => 'Block', 'status' => 'Active']);
        $area = Area::query()->create(['building_id' => $building->id, 'code' => 'B1-LAB01', 'name' => 'Chemistry', 'room_code' => 'LAB01', 'area_type' => 'Lab', 'floor' => '1', 'status' => 'Active']);
        $node = SensorNode::query()->create(['area_id' => $area->id, 'node_code' => 'NODE-1', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
    }
}
