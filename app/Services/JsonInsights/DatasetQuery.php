<?php

namespace App\Services\JsonInsights;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DatasetQuery
{
    public function options(Request $request, array $dataset): array
    {
        $statuses = array_column(array_filter($dataset['columns'], fn ($c) => $c['role'] === 'status'), 'key');
        $data = $request->validate([
            'primary' => ['nullable', 'string', Rule::in($statuses)],
            'status' => ['nullable', 'string', 'max:20000'],
            'search' => ['nullable', 'string', 'max:200'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            'sort' => ['nullable', 'string', Rule::in(array_column($dataset['columns'], 'key'))],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $data['primary'] = $data['primary'] ?? $dataset['primary_status'];

        return $data;
    }

    public function rows(array $dataset, array $options): array
    {
        $normalizer = app(JsonNormalizer::class);
        $profiler = app(ColumnProfiler::class);
        $rows = array_values(array_filter($dataset['rows'], function ($row) use ($dataset, $options, $normalizer, $profiler) {
            if (isset($options['status']) && $options['primary'] && $profiler->token($row[$options['primary']]) !== $options['status']) {
                return false;
            }
            if (! empty($options['search']) && ! str_contains(mb_strtolower(implode(' ', array_map(fn ($v) => (string) $v, $row))), mb_strtolower($options['search']))) {
                return false;
            }
            if ((! empty($options['from']) || ! empty($options['to'])) && $dataset['date']) {
                $date = $normalizer->date($row[$dataset['date']])?->toDateString();
                if ($date === null || (! empty($options['from']) && $date < $options['from']) || (! empty($options['to']) && $date > $options['to'])) {
                    return false;
                }
            }

            return true;
        }));
        if (! empty($options['sort'])) {
            $column = collect($dataset['columns'])->firstWhere('key', $options['sort']);
            usort($rows, function ($a, $b) use ($column, $options) {
                $a = $a[$column['key']];
                $b = $b[$column['key']];
                $comparison = $column['type'] === 'number' ? $a <=> $b : strnatcasecmp((string) $a, (string) $b);

                return ($options['direction'] ?? 'asc') === 'desc' ? -$comparison : $comparison;
            });
        }

        return $rows;
    }

    public function format(mixed $value, array $column): string
    {
        if ($value === null) {
            return '—';
        }
        if ($column['type'] === 'date') {
            $date = app(JsonNormalizer::class)->date($value);

            return $date ? $date->format('Y-m-d H:i:s').' UTC' : (string) $value;
        }
        if ($column['type'] === 'number') {
            $amount = preg_match('/(amt|amount|bal|balance)/i', $column['key']);

            return number_format($value, $amount || floor($value) != $value ? 2 : 0);
        }
        if ($column['role'] === 'status') {
            return app(StatusCardBuilder::class)->label($value);
        }

        return (string) $value;
    }
}
