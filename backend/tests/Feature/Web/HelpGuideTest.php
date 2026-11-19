<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Support\HelpGuide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class HelpGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrators_see_every_guide_with_links_to_the_pages(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $this->actingAs($admin)->get(route('admin.help'))
            ->assertOk()
            ->assertSee(route('admin.help'), false)
            ->assertSeeInOrder(['Find your way around', 'Handle an alert', 'Add and look after sensors', 'Plan who is on duty', 'Send alerts to Telegram', 'Reports and records', 'Give people access', 'Try a 5-minute fire demo', 'Set up a new building', 'Record equipment', 'Run and review fire drills'])
            ->assertSee('Click I\'m responding so the team knows someone is on it')
            ->assertSee('href="'.route('admin.alerts', ['show' => 'alert-respond']).'"', false)
            ->assertSee('href="'.route('admin.setup', ['show' => 'setup-buildings']).'"', false)
            ->assertSeeInOrder(['Words and common questions', 'Warning', 'still below the alarm level', 'Can duty staff close an alert?']);
    }

    public function test_the_main_line_guides_come_first_and_the_rest_sit_under_more(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        $guides = HelpGuide::for($admin);

        $this->assertSame(
            ['getting-around', 'alerts', 'sensors', 'duty-roster', 'notifications', 'reports', 'people'],
            array_column(array_filter($guides, fn (array $guide) => ! $guide['more']), 'key'),
        );
        // Once the More guides start, no main-line guide follows.
        $firstMore = array_search(true, array_column($guides, 'more'), true);
        $this->assertNotFalse($firstMore);
        $this->assertNotContains(false, array_slice(array_column($guides, 'more'), $firstMore));

        $this->actingAs($admin)->get(route('admin.help'))
            ->assertOk()
            ->assertSeeInOrder(['Start here', 'Handle an alert', 'Give people access', 'More', 'Try a 5-minute fire demo']);
    }

    public function test_people_only_see_the_guides_and_steps_their_role_allows(): void
    {
        $role = Role::query()->create(['role_name' => 'Alert Watcher']);
        foreach (['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge'] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }
        $watcher = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->actingAs($watcher)->get(route('admin.help'))
            ->assertOk()
            ->assertSee('Handle an alert')
            ->assertSee('Click I\'m responding')
            ->assertDontSee('click Resolve')
            ->assertDontSee('Set up a new building')
            ->assertDontSee('Give people access')
            ->assertDontSee('Reports and records');
    }

    public function test_every_step_link_opens_a_page_the_reader_can_use(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        foreach (HelpGuide::for($admin) as $guide) {
            foreach (array_filter(array_column($guide['steps'], 'url')) as $url) {
                $this->actingAs($admin)->get($url)->assertSuccessful();
            }
        }
    }

    public function test_every_show_me_link_points_at_a_marked_spot(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        $views = collect(File::allFiles(resource_path('views')))->map(fn ($file) => $file->getContents())->implode("\n");
        $spots = collect(HelpGuide::for($admin))->pluck('steps')->flatten(1)->pluck('url')->filter()
            ->map(fn (string $url) => parse_url($url, PHP_URL_QUERY))->filter()
            ->map(fn (string $query) => str($query)->after('show=')->toString());

        $this->assertGreaterThan(20, $spots->count());
        $spots->each(fn (string $spot) => $this->assertStringContainsString('data-help="'.$spot.'"', $views, "No page marks the spot {$spot}."));
    }

    public function test_a_show_me_link_to_alerts_opens_the_most_urgent_alert(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        $node = SensorNode::query()->create(['node_code' => 'NODE-1', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $alert = fn (string $type, string $severity) => AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => $type, 'severity_level' => $severity, 'alert_status' => 'New', 'triggered_at' => now()]);
        $alert('Rapid Temperature Rise', 'Warning');
        $flame = $alert('Flame Detected', 'Critical');

        Livewire::actingAs($admin)->test('admin.alerts')->assertSet('selectedAlertId', null);

        Livewire::withQueryParams(['show' => 'alert-respond'])->actingAs($admin)->test('admin.alerts')
            ->assertSet('selectedAlertId', $flame->id)
            ->assertSee('data-help="alert-respond"', false);
    }

    public function test_the_help_button_opens_the_guide_for_the_current_page(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $this->actingAs($admin)->get(route('admin.alerts'))->assertSee('href="'.route('admin.help').'#alerts"', false);
        $this->actingAs($admin)->get(route('admin.duty-roster'))->assertSee('href="'.route('admin.help').'#duty-roster"', false);
        $this->actingAs($admin)->get(route('admin.users'))->assertSee('href="'.route('admin.help').'#people"', false);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('href="'.route('admin.help').'#getting-around"', false);
        $this->actingAs($admin)->get(route('admin.device-simulator'))->assertSee('href="'.route('admin.help').'#fire-demo"', false);
    }

    public function test_every_sentence_has_chinese_and_malay_wording(): void
    {
        $english = HelpGuide::englishTexts();

        foreach (['zh', 'ms'] as $language) {
            $translations = require resource_path("help/{$language}.php");
            $this->assertEqualsCanonicalizing($english, array_keys($translations), "resources/help/{$language}.php is out of step with the English guide.");
            $this->assertNotContains('', array_map('trim', $translations));
        }
    }

    public function test_readers_can_switch_the_guide_language_and_it_is_remembered(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $this->actingAs($admin)->get(route('admin.help', ['lang' => 'fr']))->assertOk()->assertSee('Handle an alert');

        $this->actingAs($admin)->get(route('admin.help', ['lang' => 'zh']))
            ->assertOk()
            ->assertCookie('help_lang', 'zh')
            ->assertSee('lang="zh-Hans"', false)
            ->assertSeeInOrder(['处理警报', '点 I\'m responding 让团队知道有人在处理', '带我去看', '值班人员可以关闭警报吗？'])
            ->assertDontSee('Handle an alert');

        $this->actingAs($admin)->withCookie('help_lang', 'ms')->get(route('admin.help'))
            ->assertOk()
            ->assertSee('Mengendalikan amaran')
            ->assertSee('Tunjukkan')
            ->assertSee('href="'.route('admin.alerts', ['show' => 'alert-respond']).'"', false);
    }
}
