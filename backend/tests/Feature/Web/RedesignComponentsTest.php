<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class RedesignComponentsTest extends TestCase
{
    public function test_breadcrumb_links_every_level_but_the_current_page(): void
    {
        $html = Blade::render('<x-admin.breadcrumb :items="$items" />', ['items' => [
            ['Places', '/admin/places'], ['Science Block', '/admin/buildings/1/twin'], ['Instrument Room', null],
        ]]);

        $this->assertStringContainsString('href="/admin/places">Places</a>', $html);
        $this->assertStringContainsString('href="/admin/buildings/1/twin">Science Block</a>', $html);
        $this->assertStringContainsString('<span  aria-current="page" >Instrument Room</span>', $html);
    }

    public function test_section_tabs_mark_the_open_tab_and_show_counts(): void
    {
        $html = Blade::render('<x-admin.section-tabs :tabs="$tabs" />', ['tabs' => [
            ['Alerts', '/admin/alerts', true, 2], ['Duty roster', '/admin/duty-roster', false],
        ]]);

        $this->assertStringContainsString('class="is-active"  aria-current="page" >Alerts<b class="apple-section-tabs__count">2</b>', $html);
        $this->assertStringContainsString('class="" >Duty roster</a>', $html);
    }

    public function test_next_step_offers_one_action(): void
    {
        $html = Blade::render('<x-admin.next-step title="Finish setting up" action-url="/setup" action-label="Continue" tone="warning">One room is not on the plan.</x-admin.next-step>');

        $this->assertStringContainsString('apple-next-step is-warning', $html);
        $this->assertStringContainsString('<strong>Finish setting up</strong><p>One room is not on the plan.</p>', $html);
        $this->assertStringContainsString('href="/setup">Continue</a>', $html);
    }
}
