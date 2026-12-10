<?php

namespace App\Services\JsonInsights;

class InsightEngine
{
    public function __construct(private ColumnProfiler $profiler, private StatusCardBuilder $cards, private ChartDataBuilder $charts, private JsonNormalizer $normalizer) {}

    public function generate(array $dataset, ?string $status): array
    {
        $insights = [];
        $add = function (string $severity, string $text, string $rule) use (&$insights): void {
            $insights[] = compact('severity', 'text', 'rule');
        };
        $cards = $this->cards->build($dataset, $status);
        if ($cards && $dataset['total'] > 0) {
            $add('info', $this->fmt($cards[0]['percent']).'% of records are '.$cards[0]['label'].'.', 'dominant');
            foreach ($cards as $card) {
                if ($card['colour'] !== 'danger' || $card['count'] <= 0) {
                    continue;
                }
                $add('critical', $this->fmt($card['count']).' records ('.$this->fmt($card['percent']).'%) are '.$card['label'].': review these first.', 'problem');
                $best = null;
                foreach ($dataset['columns'] as $column) {
                    if ($column['key'] === $status || ! in_array($column['role'], ['status', 'text']) || $column['distinct_count'] < 2) {
                        continue;
                    }
                    $groups = [];
                    foreach ($dataset['rows'] as $row) {
                        if ($this->profiler->token($row[$status]) !== $card['token']) {
                            continue;
                        }
                        $token = $this->profiler->token($row[$column['key']]);
                        $groups[$token] ??= ['value' => $row[$column['key']], 'count' => 0];
                        $groups[$token]['count'] += $this->profiler->weight($row, $dataset['weight']);
                    }
                    foreach ($groups as $group) {
                        if ($best === null || $group['count'] > $best['count']) {
                            $best = $group + ['column' => $column['label']];
                        }
                    }
                }
                if ($best && config('insights.concentration_ratio') < $best['count'] / $card['count']) {
                    $add('warning', $this->fmt(100 * $best['count'] / $card['count']).'% of '.$card['label'].' records are in '.$best['column'].' '.$this->cards->label($best['value']).'.', 'concentration');
                }
            }
        }
        $timeline = $this->charts->timeline($dataset, $status);
        if ($timeline && count($timeline['buckets']) >= 3) {
            $median = $this->quantile(array_column($timeline['buckets'], 'total'), .5);
            if ($median >= 0) {
                foreach ($timeline['buckets'] as $period => $bucket) {
                    if ($bucket['total'] < $median * config('insights.trend_low_ratio') || $bucket['total'] > $median * config('insights.trend_high_ratio')) {
                        $add('warning', ($timeline['weekly'] ? 'Week starting ' : '').$period.' had '.$this->fmt($bucket['total']).' records against a median of '.$this->fmt($median).'.', 'date_trend');
                    }
                }
            }
        }
        foreach ($dataset['columns'] as $column) {
            if ($column['role'] === 'measure') {
                $values = array_values(array_filter(array_column($dataset['rows'], $column['key']), fn ($v) => $v !== null));
                if (count($values) >= config('insights.outlier_min_rows')) {
                    $mean = array_sum($values) / count($values);
                    $deviation = sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $values)) / count($values));
                    $q1 = $this->quantile($values, .25);
                    $q3 = $this->quantile($values, .75);
                    $median = $this->quantile($values, .5);
                    $lower = count($values) < config('insights.outlier_sigma_min_rows') ? $q1 - config('insights.outlier_iqr_multiplier') * ($q3 - $q1) : $mean - config('insights.outlier_sigma') * $deviation;
                    $upper = count($values) < config('insights.outlier_sigma_min_rows') ? $q3 + config('insights.outlier_iqr_multiplier') * ($q3 - $q1) : $mean + config('insights.outlier_sigma') * $deviation;
                    foreach (array_unique($values) as $value) {
                        if ($value < $lower || $value > $upper) {
                            $add('warning', $column['label'].' = '.$this->fmt($value).' is unusually '.($value < $lower ? 'low' : 'high').' (median '.$this->fmt($median).').', 'outlier');
                        }
                    }
                }
            }
            if ($column['null_percent'] > config('insights.empty_ratio') * 100) {
                $add('warning', $column['label'].' is empty for '.$this->fmt($column['null_percent']).'% of records.', 'empty');
            }
            if ($column['distinct_count'] === 1 && $column['null_count'] === 0 && count($dataset['rows']) > 1) {
                $add('info', $column['label'].' has a single constant value: '.$this->cards->label($column['top_values'][0]['value']).'.', 'constant');
            }
            if ($column['invalid_dates'] > 0) {
                $add('warning', $column['label'].' contains unparseable dates; these values are retained in the table and excluded from date charts.', 'invalid_dates');
            }
        }
        $seen = [];
        $duplicates = 0;
        foreach ($dataset['rows'] as $row) {
            ksort($row);
            $key = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
            if (isset($seen[$key])) {
                $duplicates += $this->profiler->weight($row, $dataset['weight']);
            }
            $seen[$key] = true;
        }
        if ($duplicates > 0) {
            $add('warning', 'Repeated identical rows represent '.$this->fmt($duplicates).' extra records; totals include them.', 'duplicates');
        }
        if ($dataset['date']) {
            $weekdays = [];
            foreach ($dataset['rows'] as $row) {
                $date = $this->normalizer->date($row[$dataset['date']]);
                if ($date) {
                    $weekdays[$date->format('l')] = ($weekdays[$date->format('l')] ?? 0) + $this->profiler->weight($row, $dataset['weight']);
                }
            }
            arsort($weekdays);
            if ($dataset['total'] > 0 && $weekdays) {
                $top = array_slice($weekdays, 0, 1, true);
                if (array_sum($top) / $dataset['total'] <= config('insights.weekday_ratio')) {
                    $top = array_slice($weekdays, 0, 2, true);
                }
                if (array_sum($top) / $dataset['total'] > config('insights.weekday_ratio')) {
                    $add('info', $this->fmt(100 * array_sum($top) / $dataset['total']).'% of activity falls on '.implode(' and ', array_keys($top)).'.', 'weekday');
                }
            }
        }
        usort($insights, fn ($a, $b) => array_search($a['severity'], ['critical', 'warning', 'info']) <=> array_search($b['severity'], ['critical', 'warning', 'info']));

        return array_slice($insights, 0, config('insights.max_insights'));
    }

    private function quantile(array $values, float $quantile): float
    {
        sort($values, SORT_NUMERIC);
        $position = (count($values) - 1) * $quantile;
        $lower = (int) floor($position);

        return $values[$lower] + ($values[(int) ceil($position)] - $values[$lower]) * ($position - $lower);
    }

    private function fmt(float|int $value): string
    {
        return rtrim(rtrim(number_format($value, 1), '0'), '.');
    }
}
