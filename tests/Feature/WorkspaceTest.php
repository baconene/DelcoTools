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
            $this->get('/'.$slug)->assertOk()->assertSee($module['empty'])->assertSee('aria-current="page"', false);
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
