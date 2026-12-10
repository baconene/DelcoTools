<x-layout title="Presentations">
    <section class="page-heading"><p class="eyebrow">PUBLIC LINKS</p><h1>Presentations</h1><p>Every page in public/presentations. Anyone with a link can open it without signing in, so share only what the client has approved.</p></section>
    <section class="insight-panel">
        <div class="section-heading"><h2>Library</h2><span>{{ count($presentations) }} {{ \Illuminate\Support\Str::plural('presentation', count($presentations)) }}</span></div>
        @forelse($presentations as $presentation)
            <article class="presentation-entry">
                <div class="presentation-text">
                    <strong>{{ $presentation['title'] }}</strong>
                    @if($presentation['ticket'])<span class="small-badge">{{ $presentation['ticket'] }}</span>@endif
                    @if($presentation['summary'])<p>{{ $presentation['summary'] }}</p>@endif
                    <code class="presentation-url">{{ $presentation['url'] }}</code>
                    <span class="muted">Updated {{ $presentation['updated']->format('Y-m-d H:i') }} · {{ number_format($presentation['size'] / 1024, 1) }} KB · {{ $presentation['file'] }}</span>
                </div>
                <div class="presentation-actions">
                    <a class="button" href="{{ $presentation['path'] }}" target="_blank" rel="noopener">Open</a>
                    <button type="button" class="button secondary" data-copy="{{ $presentation['url'] }}">Copy link</button>
                </div>
            </article>
        @empty
            <p class="muted">No presentations yet. Add a standalone .html file to public/presentations and deploy.</p>
        @endforelse
    </section>
    @push('scripts')
        <script>
            document.querySelectorAll('[data-copy]').forEach(function (button) {
                button.addEventListener('click', function () {
                    navigator.clipboard.writeText(button.dataset.copy).then(function () {
                        button.textContent = 'Copied';
                        setTimeout(function () { button.textContent = 'Copy link'; }, 1500);
                    }, function () { button.textContent = 'Copy failed'; });
                });
            });
        </script>
    @endpush
</x-layout>
