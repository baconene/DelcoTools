<?php

namespace Tests\Feature;

use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    public function test_workspace_pages_render_without_an_oracle_connection(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()->assertSee('Your CCS workspace.');
        foreach (config('delco.modules') as $slug => $module) {
            $page = $this->get('/'.$slug)->assertOk()->assertSee('aria-current="page"', false);
            empty($module['items']) ? $page->assertSee($module['empty']) : $page->assertDontSee($module['empty']);
        }
    }

    public function test_reports_list_published_items_that_exist(): void
    {
        $this->withoutVite();
        $items = config('delco.modules.reports.items');
        $this->assertNotEmpty($items);
        $page = $this->get('/reports')->assertOk();
        foreach ($items as $item) {
            $page->assertSee($item['title'])->assertSee($item['url'], false);
            $this->assertFileExists(public_path(ltrim($item['url'], '/')));
        }
    }

    public function test_unknown_modules_return_not_found(): void
    {
        $this->get('/unknown-module')->assertNotFound();
    }

    public function test_application_health_endpoint_is_available(): void
    {
        $this->get('/up')->assertOk();
    }
}
