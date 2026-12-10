<?php

namespace App\Http\Controllers;

use App\Http\Requests\JsonUploadRequest;
use App\Models\Upload;
use App\Services\JsonInsights\ChartDataBuilder;
use App\Services\JsonInsights\ColumnProfiler;
use App\Services\JsonInsights\DatasetQuery;
use App\Services\JsonInsights\InsightEngine;
use App\Services\JsonInsights\JsonNormalizer;
use App\Services\JsonInsights\StatusCardBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use JsonMachine\Exception\JsonMachineException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JsonInsightController extends Controller
{
    /**
     * Who owns uploads in this request: the signed-in user, or (without sign-in) this browser session.
     *
     * @return array{user_id: int|null, owner_token: string|null}
     */
    private function owner(Request $request): array
    {
        if (config('insights.require_login')) {
            return ['user_id' => $request->user()->id, 'owner_token' => null];
        }
        $token = $request->session()->get('insights_owner');
        if (! is_string($token) || strlen($token) !== 64) {
            $token = Str::random(64);
            $request->session()->put('insights_owner', $token);
        }

        return ['user_id' => null, 'owner_token' => $token];
    }

    private function owns(Request $request, Upload $upload): bool
    {
        $owner = $this->owner($request);

        return $owner['user_id'] !== null
            ? $upload->user_id === $owner['user_id']
            : $upload->owner_token !== null && hash_equals($upload->owner_token, $owner['owner_token']);
    }

    public function index(Request $request): View
    {
        $owner = $this->owner($request);
        $uploads = Upload::query()
            ->when($owner['user_id'] !== null, fn ($query) => $query->where('user_id', $owner['user_id']), fn ($query) => $query->where('owner_token', $owner['owner_token']))
            ->where('expires_at', '>', now())
            ->select(['id', 'original_name', 'size', 'created_at', 'expires_at'])->latest()->paginate(20);

        return view('insights.upload', compact('uploads'));
    }

    public function upload(JsonUploadRequest $request, JsonNormalizer $normalizer, ColumnProfiler $profiler): RedirectResponse
    {
        $paths = [];
        $owner = $this->owner($request);
        try {
            $first = DB::transaction(function () use ($request, $normalizer, $profiler, $owner, &$paths) {
                $first = null;
                foreach ($request->file('files') as $index => $file) {
                    $path = $file->storeAs('uploads', Str::uuid().'.json', 'insights');
                    $paths[] = $path;
                    try {
                        $datasets = array_map(fn ($set) => $profiler->profile($set), $normalizer->fromFile(Storage::disk('insights')->path($path)));
                    } catch (\JsonException|JsonMachineException $e) {
                        throw ValidationException::withMessages(['files.'.$index => 'This file is not valid JSON. Check its syntax and export it again.']);
                    } catch (\InvalidArgumentException $e) {
                        throw ValidationException::withMessages(['files.'.$index => $e->getMessage()]);
                    }
                    $upload = Upload::create([
                        'user_id' => $owner['user_id'],
                        'owner_token' => $owner['owner_token'],
                        'original_name' => Str::limit(preg_replace('/[\x00-\x1f\x7f]/u', '', basename($file->getClientOriginalName())), 200, ''),
                        'path' => $path, 'size' => $file->getSize(), 'datasets' => $datasets,
                        'expires_at' => now()->addHours(config('insights.retention_hours')),
                    ]);
                    $first ??= $upload;
                }

                return $first;
            });
        } catch (\Throwable $e) {
            foreach ($paths as $path) {
                Storage::disk('insights')->delete($path);
            }
            throw $e;
        }

        return redirect()->route('insights.show', $first)->with('success', 'Your files are ready. Switch files from the upload page.');
    }

    private function dataset(Request $request, Upload $upload): array
    {
        abort_unless($this->owns($request, $upload) && $upload->expires_at->isFuture(), 404);
        $input = $request->validate(['dataset' => ['nullable', 'integer', 'min:0']]);
        $index = (int) ($input['dataset'] ?? 0);
        $datasets = $upload->datasets;
        abort_unless(isset($datasets[$index]), 404);

        return [$datasets[$index], $index];
    }

    public function show(Request $request, Upload $upload, DatasetQuery $query, StatusCardBuilder $builder, InsightEngine $engine, ChartDataBuilder $charts, ColumnProfiler $profiler): View
    {
        [$dataset, $index] = $this->dataset($request, $upload);
        $options = $query->options($request, $dataset);
        $primary = $options['primary'];
        $filtered = $query->rows($dataset, $options);
        $page = (int) ($options['page'] ?? 1);
        $rows = new LengthAwarePaginator(array_slice($filtered, ($page - 1) * config('insights.page_size'), config('insights.page_size')), count($filtered), config('insights.page_size'), $page, ['path' => $request->url(), 'query' => $request->query()]);
        $cards = $builder->build($dataset, $primary);
        $crossTab = $builder->crossTab($dataset, $primary);
        $insights = $engine->generate($dataset, $primary);
        $chartData = $charts->build($dataset, $primary);
        $filteredTotal = $profiler->total($filtered, $dataset['weight']);

        return view('insights.show', compact('upload', 'dataset', 'index', 'options', 'primary', 'rows', 'cards', 'crossTab', 'insights', 'chartData', 'filteredTotal', 'query'));
    }

    public function export(Request $request, Upload $upload, DatasetQuery $query): StreamedResponse
    {
        [$dataset] = $this->dataset($request, $upload);
        $options = $query->options($request, $dataset);
        $rows = $query->rows($dataset, $options);

        return response()->streamDownload(function () use ($dataset, $rows) {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            $safe = static function (mixed $value): string {
                $text = (string) ($value ?? '');

                return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $text) ? "'".$text : $text;
            };
            fputcsv($stream, array_map(fn ($c) => $safe($c['label']), $dataset['columns']), ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($stream, array_map(fn ($c) => $safe($row[$c['key']]), $dataset['columns']), ',', '"', '');
            }
            fclose($stream);
        }, 'delco-upload-'.$upload->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
