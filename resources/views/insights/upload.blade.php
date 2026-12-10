<x-layout title="JSON insights">
    @push('head')
        <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.15.2/dist/cdn.min.js" integrity="sha384-vAaZH8GvWxVAeUkrId2leZTzMdEd6aSfjar0FL2rZh2Ocf5Z81QTnKJMHMpMSFb1" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    @endpush
    <section class="page-heading"><p class="eyebrow">FROM EXPORT TO UNDERSTANDING</p><h1>Your data. A clearer picture.</h1><p>Upload Oracle JSON exports to explore statuses, trends, and data quality.</p></section>
    @if(session('success')) <div class="notice success" role="status">{{ session('success') }}</div> @endif
    @if($errors->any()) <div class="notice danger" role="alert"><strong>We could not process your upload.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
    <form class="insight-panel upload-form" method="POST" action="{{ route('insights.upload') }}" enctype="multipart/form-data"
        x-data="{ dragging: false, names: [], busy: false }" x-on:submit="busy = true">
        @csrf
        <div class="dropzone" x-bind:class="{ 'dragging': dragging }" x-on:dragover.prevent="dragging = true" x-on:dragleave.prevent="dragging = false"
            x-on:drop.prevent="dragging = false; $refs.files.files = $event.dataTransfer.files; names = Array.from($refs.files.files).map(file => file.name)">
            <span class="empty-icon" aria-hidden="true">◎</span><h2>Drop JSON files here</h2>
            <p>Or choose files from your computer.</p>
            <label for="files" class="sr-only">JSON files</label><input x-ref="files" id="files" type="file" name="files[]" accept=".json,application/json,text/plain" multiple required x-on:change="names = Array.from($event.target.files).map(file => file.name)">
            <p class="muted">Up to {{ config('insights.max_files') }} files · {{ config('insights.max_file_kb') / 1024 }} MB each</p>
            <p class="selected-files" x-text="names.join(', ')" aria-live="polite"></p>
        </div>
        <div class="upload-actions"><p class="muted">{{ config('insights.require_login') ? 'Only you can access these uploads.' : 'Only this browser session can open these uploads.' }} Files and parsed data expire after {{ config('insights.retention_hours') }} hours. Analysis runs on this server.</p><button type="submit" class="button" x-bind:disabled="busy" x-text="busy ? 'Analysing files…' : 'Create insights'">Create insights</button></div>
        <p class="muted">Supported: Oracle result sets, arrays of objects, a single array wrapper, or one row object. Limits: {{ number_format(config('insights.max_rows')) }} source rows per file and {{ number_format(config('insights.max_cells')) }} cells per dataset.</p>
    </form>
    <section class="insight-panel"><div class="section-heading"><h2>Your recent uploads</h2><span>Available for {{ config('insights.retention_hours') }} hours</span></div>
        @forelse($uploads as $upload)
            <a class="upload-entry" href="{{ route('insights.show', $upload) }}"><strong>{{ $upload->original_name }}</strong><span>{{ number_format($upload->size / 1024, 1) }} KB · Expires {{ $upload->expires_at->diffForHumans() }}</span></a>
        @empty <p class="muted">No uploads yet. Add a JSON export to get started.</p> @endforelse
        {{ $uploads->links() }}
    </section>
</x-layout>
