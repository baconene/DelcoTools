<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PresentationLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PresentationLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_library_requires_sign_in(): void
    {
        $this->get(route('presentations.index'))->assertRedirect(route('login'));
    }

    public function test_library_lists_every_public_presentation_with_its_link(): void
    {
        $files = glob(public_path('presentations/*.html'));
        $this->assertNotEmpty($files);

        $page = $this->actingAs(User::factory()->create())->get(route('presentations.index'))->assertOk()->assertSee('aria-current="page"', false);
        foreach (app(PresentationLibrary::class)->all() as $presentation) {
            $page->assertSee($presentation['title'])->assertSee($presentation['url']);
        }
        $this->assertCount(count($files), app(PresentationLibrary::class)->all());
    }

    public function test_configured_notes_and_html_metadata_are_used(): void
    {
        $presentation = collect(app(PresentationLibrary::class)->all())->firstWhere('file', 'adw-293-lpc-holiday-race.html');

        $this->assertNotNull($presentation);
        $this->assertSame('ADW-293: LPC holiday race', $presentation['title']);
        $this->assertSame('ADW-293', $presentation['ticket']);
        $this->assertSame(url('/presentations/adw-293-lpc-holiday-race.html'), $presentation['url']);
    }

    public function test_presentations_are_standalone_and_link_nowhere_inside_the_workspace(): void
    {
        $root = realpath(public_path('presentations'));
        // sub-pages live in a folder named after their page, e.g. adw-302-lpc-waiver-impact/impact-report/index.html
        $files = array_merge(glob(public_path('presentations/*.html')), glob(public_path('presentations/*/*/index.html')));

        foreach ($files as $file) {
            $html = file_get_contents($file);
            $this->assertStringContainsString('noindex', $html, basename($file).' should not be indexed by search engines.');
            preg_match_all('/href="([^"]*)"/i', $html, $links);
            foreach ($links[1] as $link) {
                if (preg_match('#^https://fonts\.(googleapis|gstatic)\.com#', $link)) {
                    continue;
                }

                // otherwise only a relative link to another presentation page in the same folder tree
                $this->assertDoesNotMatchRegularExpression('#^([a-z]+:|/|\\\\)#i', $link, basename($file).' links to '.$link);
                $target = realpath(dirname($file).DIRECTORY_SEPARATOR.(str_ends_with($link, '/') ? $link.'index.html' : $link));
                $this->assertNotFalse($target, basename($file).' links to a missing page '.$link);
                $this->assertStringStartsWith($root, (string) $target, basename($file).' links outside the presentations: '.$link);
                $this->assertStringEndsWith('.html', (string) $target, basename($file).' links to a non-page file '.$link);
            }
        }
    }

    public function test_lpc_date_update_run_book_is_listed_with_its_ticket(): void
    {
        $presentation = collect(app(PresentationLibrary::class)->all())->firstWhere('file', 'adw-293-lpc-date-update.html');

        $this->assertNotNull($presentation);
        $this->assertSame('ADW-293: LPC date bulk update (CMLPCDT)', $presentation['title']);
        $this->assertSame('ADW-293', $presentation['ticket']);

        $html = file_get_contents(public_path('presentations/adw-293-lpc-date-update.html'));
        foreach (['targetLpcDates', 'newLpcDate', 'commitMode', 'WOULD-UPDATE', 'CMLPCDTPRC', 'CMLPCDTSEL', 'id="logFile"', 'Download CSV', 'PluginDrivenGenericProcess', 'F1-PDB', 'F1BR', 'F1BP', 'DIST-THD-POOL', 'id="barMarker"', 'id="barCycle"', 'id="barMove"', 'id="filtClear"', 'id="dlSum"', 'Download summary CSV'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('{{', $html, 'Every template placeholder is filled.');
        $this->assertStringNotContainsString('oracleindustry.com', $html, 'No CCS environment URL on a public page.');
    }

    public function test_presentation_folder_name_does_not_shadow_a_route(): void
    {
        $paths = collect(app('router')->getRoutes())->map(fn ($route) => $route->uri());

        $this->assertFalse($paths->contains(PresentationLibrary::FOLDER), 'A route named like a public folder gets a 403 from nginx.');
        $this->assertFalse($paths->contains('reports') && is_dir(public_path('reports')));
    }
}
