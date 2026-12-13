@extends("layouts.bootstrap")
@section("title","Video Detail")
@section("content")
<h2>{{ $videoAsset->original_filename }}</h2>
<div class="card p-3"><p>Stored: <code>{{ $videoAsset->stored_filename }}</code> <span class="badge bg-secondary">outside public path</span></p><p>Mime: {{ $videoAsset->mime_type }}</p><p>Size: {{ number_format($videoAsset->size_bytes/1024,1) }} KB</p><p>Status: <span class="badge bg-success">{{ $videoAsset->validation_status }}</span></p><p>Checksum (SHA-256): <code>{{ $videoAsset->checksum_sha256 ?? 'not recorded' }}</code></p></div>
@if(session('success'))<div class="alert alert-success mt-3" role="alert">{{ session('success') }}</div>@endif
@if($videoAsset->isMissingPhysicalFile())
<div class="alert alert-danger mt-3" role="alert"><strong>Physical video file missing.</strong> {{ $videoAsset->missingFileReason() }} Existing analysis results, if any, are preserved; this asset cannot be used for new analysis until the original file is recovered.
@can('update', $videoAsset)<div class="mt-2"><a href="{{ route('video-assets.recover', $videoAsset->id) }}" class="btn btn-sm btn-primary">Recover file…</a></div>@endcan
</div>
@endif
@endsection
