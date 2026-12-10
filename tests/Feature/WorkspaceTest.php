<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_workspace_pages_render_without_an_oracle_connection(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/')->assertOk()->assertSee('Your CCS workspace.');
        foreach (config('delco.modules') as $slug => $module) {
            $page = $this->get('/'.$slug)->assertOk()->assertSee('aria-current="page"', false);
            empty($module['items']) ? $page->assertSee($module['empty']) : $page->assertDontSee($module['empty']);
        }
    }

    public function test_guests_are_sent_to_login_from_every_page(): void
    {
        Storage::fake('insights');
        $paths = ['/', '/insights', '/insights/1', '/insights/1/export'];
        foreach (array_keys(config('delco.modules')) as $slug) {
            $paths[] = '/'.$slug;
        }
        foreach ($paths as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
        $this->post('/insights')->assertRedirect(route('login'));
        $this->get('/login')->assertOk();
    }

    public function test_reports_list_published_items_that_exist(): void
    {
        $this->actingAs(User::factory()->create());
        $items = config('delco.modules.reports.items');
        $this->assertNotEmpty($items);
        $page = $this->get('/reports')->assertOk();
        foreach ($items as $item) {
            $page->assertSee($item['title'])->assertSee($item['url'], false);
            $this->assertFileExists(public_path(ltrim($item['url'], '/')));
            $this->assertStringStartsWith('/presentations/', $item['url'], 'Public presentations live in public/presentations (served without sign-in).');
        }
    }

    public function test_sign_in_lands_on_the_overview(): void
    {
        $user = User::factory()->create(['password' => 'a-long-test-password']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'a-long-test-password'])->assertRedirect(route('dashboard'));
    }

    public function test_create_user_command_reads_password_from_environment(): void
    {
        putenv('DELCO_USER_PASSWORD=a-long-test-password');
        try {
            $this->artisan('delco:create-user', ['email' => 'Demo.User@Test.com', '--name' => 'Demo User', '--no-interaction' => true])->assertSuccessful();
        } finally {
            putenv('DELCO_USER_PASSWORD');
        }
        $this->assertDatabaseHas('users', ['email' => 'demo.user@test.com', 'name' => 'Demo User']);
        $this->post(route('login.store'), ['email' => 'demo.user@test.com', 'password' => 'a-long-test-password'])->assertRedirect(route('dashboard'));
    }

    public function test_create_user_command_refuses_without_a_password_source(): void
    {
        putenv('DELCO_USER_PASSWORD');
        $this->artisan('delco:create-user', ['email' => 'nobody@test.com', '--name' => 'Nobody', '--no-interaction' => true])->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'nobody@test.com']);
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
