<?php

namespace App\Services\JsonInsights;

class ChartDataBuilder
{
    public function __construct(private ColumnProfiler $profiler, private StatusCardBuilder $cards, private JsonNormalizer $normalizer) {}

    public function timeline(array $dataset, ?string $status): array
    {
        if (! $dataset['date']) {
            return [];
        }
        $dates = [];
        foreach ($dataset['rows'] as $row) {
            $date = $this->normalizer->date($row[$dataset['date']]);
            if ($date) {
                $dates[] = $date;
            }
        }
        if (! $dates) {
            return [];
        }
        sort($dates);
        $start = $dates[0]->startOfDay();
        $end = $dates[count($dates) - 1]->startOfDay();
        $weekly = $start->diffInDays($end) > config('insights.trend_week_days');
        if ($weekly) {
            $start = $start->startOfWeek();
            $end = $end->startOfWeek();
        }
        $periods = (int) ($weekly ? $start->diffInWeeks($end) : $start->diffInDays($end)) + 1;
        if ($periods > config('insights.max_trend_periods')) {
            return [];
        }
        $buckets = [];
        for ($cursor = $start; $cursor <= $end; $cursor = $weekly ? $cursor->addWeek() : $cursor->addDay()) {
            $buckets[$cursor->toDateString()] = ['total' => 0, 'statuses' => []];
        }
        foreach ($dataset['rows'] as $row) {
            $date = $this->normalizer->date($row[$dataset['date']]);
            if (! $date) {
                continue;
            }
            $key = ($weekly ? $date->startOfWeek() : $date)->toDateString();
            $count = $this->profiler->weight($row, $dataset['weight']);
            $buckets[$key]['total'] += $count;
            if ($status !== null) {
                $token = $this->profiler->token($row[$status]);
                $buckets[$key]['statuses'][$token] = ($buckets[$key]['statuses'][$token] ?? 0) + $count;
            }
        }

        return ['weekly' => $weekly, 'buckets' => $buckets];
    }

    public function build(array $dataset, ?string $status): array
    {
        $charts = [];
        $cards = $this->cards->build($dataset, $status);
        if ($cards && $dataset['total'] > 0) {
            $charts['status'] = ['type' => 'doughnut', 'data' => ['labels' => array_column($cards, 'label'), 'datasets' => [['data' => array_column($cards, 'count'), 'backgroundColor' => array_map(fn ($c) => config('insights.palette.'.$c['colour']), $cards)]]]];
        }
        $timeline = $this->timeline($dataset, $status);
        if ($timeline && array_sum(array_column($timeline['buckets'], 'total')) > 0) {
            $stacked = count($cards) > 0 && count($cards) <= 6;
            $series = [];
            if ($stacked) {
                foreach ($cards as $card) {
                    $series[] = ['label' => $card['label'], 'data' => array_map(fn ($b) => $b['statuses'][$card['token']] ?? 0, array_values($timeline['buckets'])), 'backgroundColor' => config('insights.palette.'.$card['colour'])];
                }
            } else {
                $series[] = ['label' => 'Records', 'data' => array_column($timeline['buckets'], 'total'), 'borderColor' => '#278569', 'backgroundColor' => '#278569'];
            }
            $charts['timeline'] = ['type' => $stacked ? 'bar' : 'line', 'data' => ['labels' => array_keys($timeline['buckets']), 'datasets' => $series], 'options' => ['scales' => ['x' => ['stacked' => $stacked], 'y' => ['stacked' => $stacked, 'beginAtZero' => true]]]];
        }
        $category = collect($dataset['columns'])->first(fn ($c) => $c['key'] !== $status && $c['role'] === 'status' && $c['distinct_count'] > 1);
        $category ??= collect($dataset['columns'])->first(fn ($c) => $c['key'] !== $status && $c['role'] === 'text' && $c['distinct_count'] > 1 && $c['distinct_count'] <= 15);
        if ($category && array_sum(array_column($category['top_values'], 'count')) > 0) {
            $charts['categories'] = ['type' => 'bar', 'data' => ['labels' => array_map(fn ($v) => $this->cards->label($v['value']), $category['top_values']), 'datasets' => [['label' => $category['label'], 'data' => array_column($category['top_values'], 'count'), 'backgroundColor' => '#278569']]], 'options' => ['indexAxis' => 'y']];
        }

        return $charts;
    }
}
