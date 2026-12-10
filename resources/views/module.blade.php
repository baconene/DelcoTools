<x-layout :title="$module['title']">
    <section class="page-heading"><p class="eyebrow">DELCO TOOLS</p><h1>{{ $module['title'] }}</h1><p>{{ $module['description'] }}</p></section>
    <section class="empty-state"><span class="empty-icon" aria-hidden="true">◎</span><span class="small-badge">Coming soon</span><h2>{{ $module['empty'] }}</h2><p>{{ $module['detail'] }}</p><a class="button secondary" href="{{ route('dashboard') }}">Back to overview</a></section>
</x-layout>
