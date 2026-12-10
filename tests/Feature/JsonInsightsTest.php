<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Models\User;
use App\Services\JsonInsights\ChartDataBuilder;
use App\Services\JsonInsights\ColumnProfiler;
use App\Services\JsonInsights\DatasetQuery;
use App\Services\JsonInsights\InsightEngine;
use App\Services\JsonInsights\JsonNormalizer;
use App\Services\JsonInsights\StatusCardBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JsonInsightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('insights');
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path('tests/Fixtures/insights/'.$name.'.json'));
    }

    private function file(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name.'.json', $this->fixture($name));
    }

    private function datasets(string $name): array
    {
        return array_map(fn ($set) => app(ColumnProfiler::class)->profile($set), app(JsonNormalizer::class)->fromFile(base_path('tests/Fixtures/insights/'.$name.'.json')));
    }

    private function upload(string $fixture = 'results'): Upload
    {
        $this->actingAs(User::factory()->create())->post(route('insights.upload'), ['files' => [$this->file($fixture)]])->assertSessionHasNoErrors()->assertRedirect();

        return Upload::firstOrFail();
    }

    public function test_multiple_result_sets_weighted_cards_padding_and_flags(): void
    {
        [$first, $flags] = $this->datasets('results');
        $this->assertSame(1436, $first['total']);
        $this->assertSame('row_cnt', $first['weight']);
        $this->assertSame('status_cd', $first['primary_status']);
        $this->assertSame('Z1', $first['rows'][0]['group_cd']);
        $this->assertSame('Status Cd', $first['columns'][0]['label']);
        $cards = app(StatusCardBuilder::class)->build($first, $first['primary_status']);
        $this->assertSame(1436, array_sum(array_column($cards, 'count')));
        $this->assertEquals(5898.45, $cards[0]['measure_sum']);
        $this->assertEqualsWithDelta(1308 / 1436 * 100, $cards[0]['percent'], .00001);
        $flagCards = app(StatusCardBuilder::class)->build($flags, $flags['primary_status']);
        $this->assertSame(['Yes', 'No'], array_column($flagCards, 'label'));
        $this->assertSame(['success', 'danger'], array_column($flagCards, 'colour'));
        $cross = app(StatusCardBuilder::class)->crossTab($first, 'status_cd');
        $this->assertSame(120, $cross['cells']['"CANCELLED"']['"Z4"']);
    }

    public function test_plain_wrapper_and_flat_shapes_and_nested_fields(): void
    {
        $plain = $this->datasets('plain')[0];
        $this->assertSame(2, $plain['total']);
        $this->assertSame('000123', $plain['rows'][0]['customer_id']);
        $this->assertSame('9007199254740993', $plain['rows'][1]['customer_id']);
        $this->assertSame('Manila', $plain['rows'][0]['address.city']);
        $this->assertSame('one, two', $plain['rows'][0]['tags']);
        $this->assertSame('B', $plain['rows'][0]['items.1.code']);
        $this->assertNull($plain['rows'][0]['note']);
        $this->assertSame('identifier', $plain['columns'][0]['role']);
        $this->assertSame(100, $this->datasets('wrapper')[0]['total']);
        $this->assertSame(1308, $this->datasets('flat')[0]['total']);
    }

    public function test_streaming_parser_matches_small_file_parser_for_all_shapes(): void
    {
        foreach (['results', 'plain', 'wrapper', 'flat', 'gap'] as $name) {
            config(['insights.stream_threshold_bytes' => PHP_INT_MAX]);
            $expected = $this->datasets($name);
            config(['insights.stream_threshold_bytes' => 1]);
            $this->assertSame($expected, $this->datasets($name), $name);
        }
    }

    public function test_large_file_uses_stream_parser_and_preserves_weight(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'delco-test-');
        try {
            file_put_contents($path, '{"data":[{"status":"ACTIVE","row_cnt":42,"note":"'.str_repeat('x', 5 * 1024 * 1024).'"}]}');
            $sets = app(JsonNormalizer::class)->fromFile($path);
            $this->assertSame(42, app(ColumnProfiler::class)->profile($sets[0])['total']);
        } finally {
            unlink($path);
        }
    }

    public function test_date_gap_is_zero_filled_and_generates_insight(): void
    {
        $dataset = $this->datasets('gap')[0];
        $timeline = app(ChartDataBuilder::class)->timeline($dataset, null);
        $this->assertSame(0, $timeline['buckets']['2026-11-27']['total']);
        $insights = app(InsightEngine::class)->generate($dataset, null);
        $this->assertContains('2026-11-27 had 0 records against a median of 1,300.', array_column($insights, 'text'));
    }

    public function test_uploads_are_private_owned_and_dashboard_uses_persisted_data(): void
    {
        $upload = $this->upload();
        Storage::disk('insights')->assertExists($upload->path);
        $this->assertSame(auth()->id(), $upload->user_id);
        Storage::disk('insights')->delete($upload->path);
        $this->get(route('insights.show', $upload))->assertOk()->assertSee('1,436')->assertSee('Result 2')->assertSee('What stands out')->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->get(route('insights.show', [$upload, 'dataset' => 1]))->assertOk()->assertSee('Yes')->assertSee('No');
        $this->actingAs(User::factory()->create())->get(route('insights.show', $upload))->assertNotFound();
        $this->get(route('insights.export', $upload))->assertNotFound();
    }

    public function test_guests_cannot_upload_read_or_export(): void
    {
        $upload = Upload::factory()->create();
        $this->get(route('insights.index'))->assertRedirect(route('login'));
        $this->post(route('insights.upload'), ['files' => [$this->file('plain')]])->assertRedirect(route('login'));
        $this->get(route('insights.show', $upload))->assertRedirect(route('login'));
        $this->get(route('insights.export', $upload))->assertRedirect(route('login'));
    }

    public function test_multiple_uploads_and_atomic_failure_cleanup(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('insights.upload'), ['files' => [$this->file('plain'), $this->file('results')]])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('uploads', 2);
        $this->post(route('insights.upload'), ['files' => [$this->file('plain'), $this->file('invalid')]])->assertSessionHasErrors('files.1');
        $this->assertDatabaseCount('uploads', 2);
        $this->assertCount(2, Storage::disk('insights')->allFiles('uploads'));
    }

    public function test_invalid_json_and_unsupported_shapes_are_friendly_errors(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['{broken', '[1,2,3]', '42', '{"results":[{"items":"not rows"}]}'] as $content) {
            $this->post(route('insights.upload'), ['files' => [UploadedFile::fake()->createWithContent('bad.json', $content)]])->assertSessionHasErrors('files.0');
        }
        $this->assertDatabaseCount('uploads', 0);
        $this->assertSame([], Storage::disk('insights')->allFiles('uploads'));
    }

    public function test_file_limits_and_extensions_are_validated(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('insights.upload'), ['files' => [UploadedFile::fake()->create('huge.json', 20481, 'application/json')]])->assertSessionHasErrors('files.0');
        $this->post(route('insights.upload'), ['files' => [UploadedFile::fake()->createWithContent('bad.html', '[{"a":1}]')]])->assertSessionHasErrors('files.0');
        $this->post(route('insights.upload'), ['files' => array_fill(0, 6, $this->file('plain'))])->assertSessionHasErrors('files');
    }

    public function test_status_search_date_sort_and_csv_share_filters(): void
    {
        $upload = $this->upload();
        $filters = ['dataset' => 0, 'primary' => 'status_cd', 'status' => '"CANCELLED"', 'search' => 'Z4', 'from' => '2026-11-25', 'to' => '2026-11-25', 'sort' => 'row_cnt', 'direction' => 'desc'];
        $this->get(route('insights.show', [$upload, ...$filters]))->assertOk()->assertSee('120 matching records');
        $csv = $this->get(route('insights.export', [$upload, ...$filters]))->assertOk()->streamedContent();
        $this->assertStringContainsString('CANCELLED', $csv);
        $this->assertStringNotContainsString('PROCESSED', $csv);
        $this->assertStringNotContainsString('PENDING', $csv);
        $this->get(route('insights.show', [$upload, 'to' => '2026-11-25']))->assertOk();
        $this->get(route('insights.show', [$upload, 'primary' => 'amount']))->assertSessionHasErrors('primary');
        $this->get(route('insights.show', [$upload, 'dataset' => 99]))->assertNotFound();
    }

    public function test_pagination_and_numeric_sorting(): void
    {
        $rows = array_map(fn ($i) => ['record_id' => (string) $i, 'amount' => $i], range(1, 61));
        $this->actingAs(User::factory()->create())->post(route('insights.upload'), ['files' => [UploadedFile::fake()->createWithContent('many.json', json_encode($rows))]])->assertSessionHasNoErrors();
        $response = $this->get(route('insights.show', [Upload::first(), 'sort' => 'amount', 'direction' => 'desc', 'page' => 2]));
        $response->assertOk();
        $this->assertSame(11, $response->viewData('rows')->count());
        $this->assertSame(11, $response->viewData('rows')->items()[0]['amount']);
    }

    public function test_html_is_escaped_and_csv_formulas_are_neutralized(): void
    {
        $this->actingAs(User::factory()->create())->post(route('insights.upload'), ['files' => [UploadedFile::fake()->createWithContent('safe.json', json_encode([['status' => '</script><script>alert(1)</script>', 'note' => '=HYPERLINK("https://example.com")']]))]])->assertSessionHasNoErrors();
        $upload = Upload::first();
        $this->get(route('insights.show', $upload))->assertOk()->assertDontSee('</script><script>alert(1)</script>', false)->assertSee('&lt;/script&gt;', false);
        $csv = $this->get(route('insights.export', $upload))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_expiry_blocks_access_and_purge_removes_files_and_parsed_data(): void
    {
        $upload = $this->upload();
        $active = Upload::factory()->create(['user_id' => $upload->user_id, 'expires_at' => now()->addDays(2)]);
        Storage::disk('insights')->put($active->path, '{}');
        $this->travel(24)->hours();
        $this->get(route('insights.show', $upload))->assertNotFound();
        $this->get(route('insights.export', $upload))->assertNotFound();
        $this->artisan('uploads:purge')->assertSuccessful();
        $this->assertDatabaseMissing('uploads', ['id' => $upload->id]);
        Storage::disk('insights')->assertMissing($upload->path);
        Storage::disk('insights')->assertExists($active->path);
        $this->assertDatabaseHas('uploads', ['id' => $active->id]);
    }

    public function test_login_logout_and_login_throttling(): void
    {
        $user = User::factory()->create(['password' => 'a-long-test-password']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'a-long-test-password'])->assertRedirect(route('insights.index'));
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        for ($i = 0; $i < 6; $i++) {
            $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'incorrect']);
        }
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_date_parsing_is_strict_and_numeric_strings_do_not_become_dates(): void
    {
        $normalizer = app(JsonNormalizer::class);
        foreach (['2026-11-24', '2026-11-24 00:00:00', '24-NOV-26', '2026-11-24T00:00:00Z'] as $date) {
            $this->assertSame('2026-11-24', $normalizer->date($date)->toDateString());
        }
        foreach (['2026-02-30', '31-FEB-26', '1308', '2026-11-24T25:00:00Z'] as $date) {
            $this->assertNull($normalizer->date($date));
        }
        $set = $normalizer->normalize(json_decode('[{"status":"INACTIVE","amount":"1,30","bad_dt":"2026-02-30"}]'))[0];
        $this->assertSame('1,30', $set['rows'][0]['amount']);
        $this->assertSame('neutral', app(StatusCardBuilder::class)->colour('INACTIVE', 'status'));
        $this->assertSame('2026-02-30', app(DatasetQuery::class)->format('2026-02-30', ['type' => 'date']));
    }

    public function test_concentration_and_severity_order_are_computed_from_weights(): void
    {
        $insights = app(InsightEngine::class)->generate($this->datasets('results')[0], 'status_cd');
        $this->assertSame('critical', $insights[0]['severity']);
        $this->assertContains('100% of CANCELLED records are in Group Cd Z4.', array_column($insights, 'text'));
        $this->assertLessThanOrEqual(8, count($insights));
    }

    public function test_measure_outliers_use_iqr_for_small_samples_and_deviation_for_large_samples(): void
    {
        foreach ([10, 40] as $size) {
            $rows = array_fill(0, $size, (object) ['run_seconds' => 290]);
            $rows[] = (object) ['run_seconds' => 11];
            $dataset = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize($rows)[0]);
            $insights = app(InsightEngine::class)->generate($dataset, null);
            $this->assertContains('Run Seconds = 11 is unusually low (median 290).', array_column($insights, 'text'));
        }
    }

    public function test_weighted_nulls_constants_duplicates_and_weekday_patterns(): void
    {
        $rows = [(object) ['row_cnt' => 90, 'note' => null, 'constant' => 'X', 'run_dt' => '2026-11-27'], (object) ['row_cnt' => 10, 'note' => 'available', 'constant' => 'X', 'run_dt' => '2026-11-27']];
        $rows[] = clone $rows[1];
        $dataset = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize($rows)[0]);
        $note = collect($dataset['columns'])->firstWhere('key', 'note');
        $this->assertSame(90, $note['null_count']);
        $this->assertEqualsWithDelta(90 / 110 * 100, $note['null_percent'], .00001);
        $text = array_column(app(InsightEngine::class)->generate($dataset, null), 'text');
        $this->assertContains('Note is empty for 81.8% of records.', $text);
        $this->assertContains('Repeated identical rows represent 10 extra records; totals include them.', $text);
        $this->assertContains('Constant has a single constant value: X.', $text);
        $this->assertContains('100% of activity falls on Friday.', $text);
    }

    public function test_weekly_timeline_and_no_unsuitable_charts(): void
    {
        $dataset = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize(json_decode('[{"run_dt":"2026-01-01","row_cnt":50},{"run_dt":"2026-04-01","row_cnt":100}]'))[0]);
        $timeline = app(ChartDataBuilder::class)->timeline($dataset, null);
        $this->assertTrue($timeline['weekly']);
        $this->assertSame(150, array_sum(array_column($timeline['buckets'], 'total')));
        $empty = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize([])[0]);
        $this->assertSame([], app(ChartDataBuilder::class)->build($empty, null));
        $ids = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize(json_decode('[{"account_id":"1"},{"account_id":"2"}]'))[0]);
        $this->assertSame([], app(ChartDataBuilder::class)->build($ids, null));
    }

    public function test_negative_weight_rejects_upload_without_leaving_data(): void
    {
        $this->actingAs(User::factory()->create())->post(route('insights.upload'), ['files' => [UploadedFile::fake()->createWithContent('negative.json', '[{"status":"ACTIVE","row_cnt":-1}]')]])->assertSessionHasErrors('files.0');
        $this->assertDatabaseCount('uploads', 0);
        $this->assertSame([], Storage::disk('insights')->allFiles());
    }

    public function test_streaming_rejects_invalid_json_including_trailing_content(): void
    {
        config(['insights.stream_threshold_bytes' => 1]);
        $this->actingAs(User::factory()->create());
        foreach (['[{"a":1}', '[{"a":1}] garbage', '{"data":[{"a":1}]} {"extra":true}'] as $content) {
            $this->post(route('insights.upload'), ['files' => [UploadedFile::fake()->createWithContent('broken.json', $content)]])->assertSessionHasErrors('files.0');
        }
    }

    public function test_empty_objects_and_arrays_have_identical_streaming_semantics(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'delco-empty-');
        try {
            foreach (['{"results":[{"columns":[],"items":[{}]}]}', '{"rows":[]}', '{"address":{},"status":"OK"}', '{"results":[{"columns":[],"items":[]}]}'] as $content) {
                file_put_contents($path, $content);
                config(['insights.stream_threshold_bytes' => PHP_INT_MAX]);
                $expected = app(JsonNormalizer::class)->fromFile($path);
                config(['insights.stream_threshold_bytes' => 1]);
                $this->assertSame($expected, app(JsonNormalizer::class)->fromFile($path));
            }
        } finally {
            unlink($path);
        }
    }

    public function test_high_cardinality_codes_are_not_charted_and_blank_hinted_weights_are_zero(): void
    {
        $rows = array_map(fn ($i) => (object) ['customer_cd' => 'CUSTOMER-'.$i, 'amount' => $i], range(1, 30));
        $dataset = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize($rows)[0]);
        $this->assertSame('identifier', $dataset['columns'][0]['role']);
        $this->assertSame('measure', $dataset['columns'][1]['role']);
        $this->assertNull($dataset['primary_status']);
        $blank = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize(json_decode('{"results":[{"columns":[{"name":"ROW_CNT","type":"NUMBER"}],"items":[{"ROW_CNT":null}]}]}'))[0]);
        $this->assertSame('row_cnt', $blank['weight']);
        $this->assertSame(0, $blank['total']);
    }

    public function test_unnamed_yes_no_columns_are_statuses_even_in_small_exports(): void
    {
        $dataset = app(ColumnProfiler::class)->profile(app(JsonNormalizer::class)->normalize(json_decode('[{"approved":"Y"},{"approved":"N"}]'))[0]);
        $this->assertSame('approved', $dataset['primary_status']);
        $cards = app(StatusCardBuilder::class)->build($dataset, 'approved');
        $this->assertSame(['Yes', 'No'], array_column($cards, 'label'));
        $this->assertSame(2, array_sum(array_column($cards, 'count')));
    }
}
