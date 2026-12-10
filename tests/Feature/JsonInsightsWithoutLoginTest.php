<?php

namespace Tests\Feature;

use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JsonInsightsWithoutLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('insights');
        config(['insights.require_login' => false]);
    }

    private function file(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name.'.json', file_get_contents(base_path('tests/Fixtures/insights/'.$name.'.json')));
    }

    public function test_guest_can_upload_view_and_export_without_signing_in(): void
    {
        $this->get(route('insights.index'))->assertOk()->assertSee('Only this browser session can open these uploads.')->assertDontSee('Sign in');
        $this->post(route('insights.upload'), ['files' => [$this->file('results')]])->assertSessionHasNoErrors()->assertRedirect();

        $upload = Upload::firstOrFail();
        $this->assertNull($upload->user_id);
        $this->assertSame(64, strlen($upload->owner_token));

        $this->get(route('insights.show', $upload))->assertOk();
        $this->get(route('insights.export', $upload))->assertOk();
        $this->get(route('insights.index'))->assertSee($upload->original_name);
    }

    public function test_another_browser_session_cannot_see_the_upload(): void
    {
        $this->post(route('insights.upload'), ['files' => [$this->file('plain')]])->assertSessionHasNoErrors();
        $upload = Upload::firstOrFail();

        $this->flushSession();

        $this->get(route('insights.show', $upload))->assertNotFound();
        $this->get(route('insights.export', $upload))->assertNotFound();
        $this->get(route('insights.index'))->assertDontSee($upload->original_name);
    }

    public function test_sign_in_pages_are_disabled(): void
    {
        $this->get('/login')->assertNotFound();
        $this->post('/login', ['email' => 'user@example.com', 'password' => 'secret'])->assertNotFound();
    }

    public function test_sign_in_is_enforced_again_when_switched_on(): void
    {
        config(['insights.require_login' => true]);

        $this->get(route('insights.index'))->assertRedirect(route('login'));
        $this->get('/login')->assertOk();
    }
}
