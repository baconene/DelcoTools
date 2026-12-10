<?php

namespace App\Services\JsonInsights;

class StatusCardBuilder
{
    public function __construct(private ColumnProfiler $profiler) {}

    public function build(array $dataset, ?string $status): array
    {
        if ($status === null) {
            return [];
        }
        $groups = [];
        foreach ($dataset['rows'] as $row) {
            $value = $row[$status];
            $token = $this->profiler->token($value);
            $groups[$token] ??= ['value' => $value, 'token' => $token, 'label' => $this->label($value), 'count' => 0, 'measure_sum' => 0, 'colour' => $this->colour($value, $status)];
            $groups[$token]['count'] += $this->profiler->weight($row, $dataset['weight']);
            if ($dataset['measure']) {
                $groups[$token]['measure_sum'] += $row[$dataset['measure']] ?? 0;
            }
        }
        foreach ($groups as &$group) {
            $group['percent'] = $dataset['total'] > 0 ? $group['count'] / $dataset['total'] * 100 : 0;
        }
        unset($group);
        usort($groups, fn ($a, $b) => $b['count'] <=> $a['count']);

        return $groups;
    }

    public function colour(mixed $value, string $column): string
    {
        if ($value === null) {
            return 'danger';
        }
        $text = mb_strtolower(trim((string) $value));
        if ($text === 'n' && str_ends_with($column, '_sw')) {
            return 'danger';
        }
        foreach (config('insights.colours') as $colour => $keywords) {
            foreach ($keywords as $keyword) {
                if (preg_match('/(?<![\pL\pN])'.preg_quote($keyword, '/').'(?![\pL\pN])/iu', $text)) {
                    return $colour;
                }
            }
        }

        return 'neutral';
    }

    public function label(mixed $value): string
    {
        return match (mb_strtoupper((string) $value)) {
            'Y' => 'Yes', 'N' => 'No', '' => '(Empty)', default => (string) $value
        };
    }

    public function crossTab(array $dataset, ?string $status): ?array
    {
        $second = collect($dataset['columns'])->first(fn ($c) => $c['role'] === 'status' && $c['key'] !== $status);
        if ($status === null || ! $second) {
            return null;
        }
        $a = $this->build($dataset, $status);
        $b = $this->build($dataset, $second['key']);
        $cells = [];
        foreach ($dataset['rows'] as $row) {
            $ak = $this->profiler->token($row[$status]);
            $bk = $this->profiler->token($row[$second['key']]);
            $cells[$ak][$bk] = ($cells[$ak][$bk] ?? 0) + $this->profiler->weight($row, $dataset['weight']);
        }

        return ['column' => $second, 'a' => $a, 'b' => $b, 'cells' => $cells];
    }
}
