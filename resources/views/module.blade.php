<x-layout :title="$module['title']">
    <section class="page-heading"><p class="eyebrow">DELCO TOOLS</p><h1>{{ $module['title'] }}</h1><p>{{ $module['description'] }}</p></section>
    @if(! empty($module['items']))
        <section class="insight-panel"><div class="section-heading"><h2>Published</h2><span>{{ count($module['items']) }} {{ \Illuminate\Support\Str::plural('item', count($module['items'])) }}</span></div>
            @foreach($module['items'] as $item)
                <a class="upload-entry" href="{{ $item['url'] }}"><strong>{{ $item['title'] }}</strong><span>{{ $item['summary'] }} · {{ $item['date'] }}</span></a>
            @endforeach
        </section>
    @else
        <section class="empty-state"><span class="empty-icon" aria-hidden="true">◎</span><span class="small-badge">Coming soon</span><h2>{{ $module['empty'] }}</h2><p>{{ $module['detail'] }}</p><a class="button secondary" href="{{ route('dashboard') }}">Back to overview</a></section>
    @endif
</x-layout>
