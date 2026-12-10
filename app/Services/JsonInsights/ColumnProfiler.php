<?php

namespace App\Services\JsonInsights;

class ColumnProfiler
{
    public function profile(array $dataset): array
    {
        $rows = $dataset['rows'];
        $weight = null;
        foreach ($dataset['columns'] as $column) {
            if ($column['type'] === 'number' && preg_match(config('insights.roles.weight'), $column['key'])) {
                foreach ($rows as $row) {
                    $value = $row[$column['key']];
                    if ($value !== null && ($value < 0 || floor($value) != $value)) {
                        throw new \InvalidArgumentException('Count columns must contain non-negative whole numbers.');
                    }
                }
                $weight ??= $column['key'];
            }
        }
        $dataset['weight'] = $weight;
        $total = $this->total($rows, $weight);
        if ($total > 9007199254740991) {
            throw new \InvalidArgumentException('The record total exceeds the supported exact numeric range.');
        }
        foreach ($dataset['columns'] as &$column) {
            $key = $column['key'];
            $values = array_values(array_filter(array_column($rows, $key), fn ($v) => $v !== null));
            $distinct = count(array_unique(array_map(fn ($v) => (string) $v, $values)));
            $numeric = $column['type'] === 'number';
            $flag = $values !== [] && array_diff(array_map(fn ($v) => strtoupper((string) $v), $values), ['Y', 'N']) === [];
            $high = count($rows) >= config('insights.status_min_rows') && $distinct / count($rows) > config('insights.identifier_cardinality_ratio');
            $low = count($rows) >= config('insights.status_min_rows') && $distinct >= 2 && $distinct <= min(config('insights.status_max_distinct'), max(2, floor(count($rows) * config('insights.status_cardinality_ratio'))));
            $namedStatus = preg_match(config('insights.roles.status'), $key);
            $role = match (true) {
                $numeric && (bool) preg_match(config('insights.roles.weight'), $key) => 'weight',
                (bool) preg_match(config('insights.roles.identifier'), $key) => 'identifier',
                $column['type'] === 'date' => 'date',
                $flag => 'status',
                $namedStatus && $high && $distinct > config('insights.status_max_distinct') => 'identifier',
                (bool) $namedStatus => 'status',
                $numeric => 'measure',
                $low => 'status',
                $high => 'identifier',
                default => 'text',
            };
            $null = 0;
            $groups = [];
            foreach ($rows as $row) {
                $value = $row[$key];
                $count = $this->weight($row, $weight);
                if ($value === null) {
                    $null += $count;
                }
                $token = $this->token($value);
                $groups[$token] ??= ['value' => $value, 'count' => 0];
                $groups[$token]['count'] += $count;
            }
            usort($groups, fn ($a, $b) => $b['count'] <=> $a['count']);
            $comparable = $column['type'] === 'date'
                ? array_values(array_filter($values, fn ($v) => app(JsonNormalizer::class)->date($v) !== null)) : $values;
            $column += [
                'role' => $role, 'distinct_count' => $distinct, 'null_count' => $null,
                'null_percent' => $total > 0 ? $null / $total * 100 : 0,
                'min' => in_array($column['type'], ['number', 'date']) && $comparable ? min($comparable) : null,
                'max' => in_array($column['type'], ['number', 'date']) && $comparable ? max($comparable) : null,
                'top_values' => array_slice($groups, 0, 10),
                'invalid_dates' => $column['type'] === 'date' ? count($values) - count($comparable) : 0,
            ];
        }
        unset($column);
        $statuses = array_values(array_filter($dataset['columns'], fn ($c) => $c['role'] === 'status'));
        usort($statuses, fn ($a, $b) => [$this->statusRank($a['key']), $a['distinct_count'] > 1 ? $a['distinct_count'] : PHP_INT_MAX] <=> [$this->statusRank($b['key']), $b['distinct_count'] > 1 ? $b['distinct_count'] : PHP_INT_MAX]);
        $measures = array_values(array_filter($dataset['columns'], fn ($c) => $c['role'] === 'measure'));
        usort($measures, fn ($a, $b) => (int) preg_match(config('insights.roles.measure'), $b['key']) <=> (int) preg_match(config('insights.roles.measure'), $a['key']));
        $dataset['primary_status'] = $statuses[0]['key'] ?? null;
        $dataset['measure'] = $measures[0]['key'] ?? null;
        $dataset['date'] = collect($dataset['columns'])->firstWhere('role', 'date')['key'] ?? null;
        $dataset['total'] = $total;

        return $dataset;
    }

    private function statusRank(string $key): int
    {
        foreach (['status', 'state', 'result', 'outcome', 'stage', '_sw', '_flg', 'flag', '_cd', 'type'] as $rank => $hint) {
            if (str_contains($key, $hint)) {
                return $rank;
            }
        }

        return 100;
    }

    public function weight(array $row, ?string $column): int|float
    {
        return $column === null ? 1 : ($row[$column] ?? 0);
    }

    public function total(array $rows, ?string $weight): int|float
    {
        return array_sum(array_map(fn ($r) => $this->weight($r, $weight), $rows));
    }

    public function token(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
