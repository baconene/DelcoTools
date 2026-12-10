<x-layout title="Overview">
    <section class="page-heading"><p class="eyebrow">ENVIRONMENT INTELLIGENCE</p><h1>Your CCS workspace.</h1><p>Health checks, reports, and comparisons. One place to see the bigger picture.</p></section>
    <section class="welcome-panel" aria-labelledby="welcome-title">
        <div><span class="badge light">Getting started</span><h2 id="welcome-title">A clear view starts here.</h2><p>Your workspace is ready. Once reporting sources are configured, this overview will bring your environment health and latest results together.</p><a class="button" href="{{ route('environments') }}">View environments</a></div>
        <div class="environment-placeholder"><span class="placeholder-icon" aria-hidden="true">◎</span><strong>Awaiting your first environment</strong><span>No reporting sources connected</span></div>
    </section>
    <section aria-labelledby="tools-title"><div class="section-heading"><h2 id="tools-title">Explore your tools</h2><span>Built around your environments</span></div>
        <div class="module-grid">
            @foreach(config('delco.modules') as $slug => $module)
                <a class="module-card" href="{{ route($slug) }}"><span class="module-label">{{ $module['title'] }}</span><p>{{ $module['description'] }}</p><span class="card-footer">Open {{ strtolower($module['title']) }} <span class="small-badge">Coming soon</span></span></a>
            @endforeach
        </div>
    </section>
    <section class="activity-panel"><div><h2>Latest activity</h2><p>New reports and completed checks will appear here.</p></div><span class="small-badge">No activity yet</span></section>
</x-layout>
