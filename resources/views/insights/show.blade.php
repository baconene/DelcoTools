<x-layout title="JSON insights">
    @push('head')
        <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.15.2/dist/cdn.min.js" integrity="sha384-vAaZH8GvWxVAeUkrId2leZTzMdEd6aSfjar0FL2rZh2Ocf5Z81QTnKJMHMpMSFb1" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    @endpush
    <section class="page-heading"><p class="eyebrow">JSON INSIGHTS</p><h1>{{ $upload->original_name }}</h1><p>Expires {{ $upload->expires_at->format('Y-m-d H:i') }} UTC · <a class="text-link" href="{{ route('insights.index') }}">Upload or switch files</a></p></section>
    @if(session('success')) <div class="notice success" role="status">{{ session('success') }}</div> @endif
    @if($errors->any()) <div class="notice danger" role="alert">{{ $errors->first() }}</div> @endif
    <nav class="dataset-tabs" aria-label="Result sets">
        @foreach($upload->datasets as $tab => $set)<a href="{{ route('insights.show', [$upload, 'dataset' => $tab]) }}" @if($tab === $index) aria-current="page" @endif>{{ $set['name'] }}</a>@endforeach
    </nav>
    @php
        $dateColumn = collect($dataset['columns'])->firstWhere('key', $dataset['date']);
        $measureColumn = collect($dataset['columns'])->firstWhere('key', $dataset['measure']);
        $statuses = array_filter($dataset['columns'], fn($column) => $column['role'] === 'status');
        $base = array_merge(request()->except(['page', 'status']), ['dataset' => $index]);
    @endphp
    <section class="summary-grid" aria-label="Dataset summary">
        <div class="summary-card"><span>Total records</span><strong>{{ number_format($dataset['total']) }}</strong><small>{{ $dataset['weight'] ? 'Sum of '.$dataset['weight'] : 'Ungrouped records' }}</small></div>
        <div class="summary-card"><span>Columns</span><strong>{{ count($dataset['columns']) }}</strong><small>Automatically profiled</small></div>
        <div class="summary-card"><span>Date range (UTC)</span><strong class="compact-value">{{ $dateColumn && $dateColumn['min'] ? substr($dateColumn['min'], 0, 10).' – '.substr($dateColumn['max'], 0, 10) : 'No dated records' }}</strong><small>{{ $dateColumn['label'] ?? 'No date column detected' }}</small></div>
        @if($measureColumn)<div class="summary-card"><span>{{ $measureColumn['label'] }}</span><strong>{{ $query->format(array_sum(array_column($dataset['rows'], $dataset['measure'])), $measureColumn) }}</strong><small>Sum of supplied values</small></div>@endif
    </section>
    @if($dataset['weight'])<p class="muted">Record totals, percentages, categories, and date volumes use {{ $dataset['weight'] }}. Measure sums use the supplied amounts without multiplying them by counts. Blank weights contribute zero.</p>@endif
    @if($statuses)
        <div class="section-heading"><h2>Status breakdown</h2>
            <form method="GET" class="inline-form"><input type="hidden" name="dataset" value="{{ $index }}"><label for="primary">Group by</label><select id="primary" name="primary">@foreach($statuses as $column)<option value="{{ $column['key'] }}" @selected($column['key'] === $primary)>{{ $column['label'] }}</option>@endforeach</select><button class="small-button" type="submit">Apply</button></form>
        </div>
        <div class="status-grid">
            @foreach($cards as $card)
                <a class="status-card {{ $card['colour'] }} {{ ($options['status'] ?? null) === $card['token'] ? 'selected' : '' }}" href="{{ route('insights.show', array_merge([$upload], $base, ['primary' => $primary, 'status' => $card['token']])) }}#data-table">
                    <span>{{ $card['label'] }}</span><strong>{{ number_format($card['count']) }}</strong><small>{{ number_format($card['percent'], 1) }}% of total</small>
                    @if($measureColumn)<small>{{ $measureColumn['label'] }}: {{ $query->format($card['measure_sum'], $measureColumn) }}</small>@endif
                </a>
            @endforeach
        </div>
    @endif
    @if($crossTab)
        <details class="insight-panel"><summary>Cross-tab · {{ collect($dataset['columns'])->firstWhere('key', $primary)['label'] }} by {{ $crossTab['column']['label'] }}</summary>
            <div class="table-scroll"><table><caption class="sr-only">Weighted record counts by two status columns</caption><thead><tr><th scope="col">Status</th>@foreach($crossTab['b'] as $b)<th scope="col">{{ $b['label'] }}</th>@endforeach</tr></thead><tbody>@foreach($crossTab['a'] as $a)<tr><th scope="row">{{ $a['label'] }}</th>@foreach($crossTab['b'] as $b)<td>{{ number_format($crossTab['cells'][$a['token']][$b['token']] ?? 0) }}</td>@endforeach</tr>@endforeach</tbody></table></div>
        </details>
    @endif
    @if($insights)
        <section class="insight-panel"><div class="section-heading"><h2>What stands out</h2><span>Computed from this dataset</span></div><ul class="insights-list">@foreach($insights as $insight)<li class="{{ $insight['severity'] }}"><span class="severity">{{ ucfirst($insight['severity']) }}</span><p>{{ $insight['text'] }}</p></li>@endforeach</ul></section>
    @endif
    @if($chartData)
        <section class="chart-grid" aria-label="Dataset charts">@foreach($chartData as $name => $chart)<div class="insight-panel"><h2>{{ ['status' => 'Status distribution', 'timeline' => 'Records over time', 'categories' => 'Top categories'][$name] }}</h2><div class="chart-container"><canvas id="chart-{{ $name }}" role="img" aria-label="{{ ['status' => 'Status distribution', 'timeline' => 'Record volume by period', 'categories' => 'Top categorical values'][$name] }}"></canvas></div><details><summary>View chart data</summary><div class="table-scroll"><table><thead><tr><th scope="col">Category</th>@foreach($chart['data']['datasets'] as $series)<th scope="col">{{ $series['label'] ?? 'Records' }}</th>@endforeach</tr></thead><tbody>@foreach($chart['data']['labels'] as $position => $label)<tr><th scope="row">{{ $label }}</th>@foreach($chart['data']['datasets'] as $series)<td>{{ number_format($series['data'][$position]) }}</td>@endforeach</tr>@endforeach</tbody></table></div></details></div>@endforeach</section>
        @push('scripts')
            <script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js" integrity="sha384-jb8JQMbMoBUzgWatfe6COACi2ljcDdZQ2OxczGA3bGNeWe+6DChMTBJemed7ZnvJ" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
            <script>
                (() => {
                    if (typeof Chart === 'undefined') return;
                    const charts = {{ Illuminate\Support\Js::from($chartData) }};
                    for (const [name, config] of Object.entries(charts)) {
                        new Chart(document.getElementById(`chart-${name}`), {
                            ...config,
                            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', display: config.type === 'doughnut' || config.data.datasets.length > 1 } }, ...config.options }
                        });
                    }
                })();
            </script>
        @endpush
    @endif
    <section id="data-table" class="insight-panel" x-data="{ filtersOpen: true }">
        <div class="section-heading"><div><h2>Explore the data</h2><p class="muted">{{ number_format($filteredTotal) }} matching records. Cards and insights describe the full dataset.</p></div><a class="small-button" href="{{ route('insights.export', array_merge([$upload], request()->except('page'), ['dataset' => $index])) }}">Export filtered CSV</a></div>
        <button type="button" class="text-link filter-toggle" x-on:click="filtersOpen = !filtersOpen" x-bind:aria-expanded="filtersOpen">Show / hide filters</button>
        <form method="GET" class="filter-form" x-show="filtersOpen" action="{{ route('insights.show', $upload) }}#data-table">
            <input type="hidden" name="dataset" value="{{ $index }}">@if($primary)<input type="hidden" name="primary" value="{{ $primary }}">@endif
            <label>Search all columns<input type="search" name="search" maxlength="200" value="{{ $options['search'] ?? '' }}" placeholder="Find a value…"></label>
            @if($cards)<label>Status<select name="status"><option value="">All statuses</option>@foreach($cards as $card)<option value="{{ $card['token'] }}" @selected(($options['status'] ?? null) === $card['token'])>{{ $card['label'] }}</option>@endforeach</select></label>@endif
            @if($dataset['date'])<label>From (UTC)<input type="date" name="from" value="{{ $options['from'] ?? '' }}"></label><label>To (UTC)<input type="date" name="to" value="{{ $options['to'] ?? '' }}"></label>@endif
            <button type="submit" class="small-button">Filter</button><a class="text-link" href="{{ route('insights.show', [$upload, 'dataset' => $index, 'primary' => $primary]) }}#data-table">Reset</a>
        </form>
        <div class="table-scroll"><table><caption class="sr-only">Uploaded source rows, with {{ config('insights.page_size') }} rows per page</caption><thead><tr>@foreach($dataset['columns'] as $column)<th scope="col" aria-sort="{{ ($options['sort'] ?? null) === $column['key'] ? (($options['direction'] ?? 'asc') === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a href="{{ route('insights.show', array_merge([$upload], request()->except('page'), ['dataset' => $index, 'sort' => $column['key'], 'direction' => ($options['sort'] ?? null) === $column['key'] && ($options['direction'] ?? 'asc') === 'asc' ? 'desc' : 'asc'])) }}#data-table">{{ $column['label'] }} <span aria-hidden="true">↕</span></a></th>@endforeach</tr></thead><tbody>@forelse($rows as $row)<tr>@foreach($dataset['columns'] as $column)<td>{{ $query->format($row[$column['key']], $column) }}</td>@endforeach</tr>@empty<tr><td colspan="{{ max(1, count($dataset['columns'])) }}">No rows match these filters.</td></tr>@endforelse</tbody></table></div>
        <div class="pagination">{{ $rows->onEachSide(1)->links() }}</div>
    </section>
    <details class="insight-panel"><summary>Column profiles and data quality</summary><p class="muted">Distinct values exclude blanks. Empty counts and top-value frequencies use the selected weight column, when present.</p><div class="table-scroll"><table><thead><tr><th>Column</th><th>Role</th><th>Distinct</th><th>Empty records</th><th>Range</th><th>Top values</th></tr></thead><tbody>@foreach($dataset['columns'] as $column)<tr><th scope="row">{{ $column['label'] }}</th><td>{{ $column['role'] }}</td><td>{{ $column['distinct_count'] }}</td><td>{{ number_format($column['null_count']) }} ({{ number_format($column['null_percent'], 1) }}%)</td><td>{{ $column['min'] !== null ? $query->format($column['min'], $column).' – '.$query->format($column['max'], $column) : '—' }}</td><td><details><summary>Top values</summary>@foreach($column['top_values'] as $value)<div>{{ $query->format($value['value'], $column) }}: {{ number_format($value['count']) }}</div>@endforeach</details></td></tr>@endforeach</tbody></table></div></details>
</x-layout>
