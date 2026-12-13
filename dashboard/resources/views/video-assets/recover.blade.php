@extends("layouts.bootstrap")
@section("title","Recover Video File")
@section("content")
<h2>Recover video file</h2>
<div class="card p-3">
    <p class="mb-1"><strong>{{ $videoAsset->original_filename }}</strong> (#{{ $videoAsset->id }})</p>
    <p class="mb-1">Stored path: <code>{{ $videoAsset->physicalPath() }}</code>
        @if($videoAsset->trashed())<span class="badge bg-warning text-dark">Currently in Trash</span>@endif
    </p>
    <p class="mb-1">Recorded size: {{ number_format((int) $videoAsset->size_bytes) }} bytes ·
       Recorded SHA-256: <code>{{ $videoAsset->checksum_sha256 ?? 'not recorded' }}</code></p>
    <p class="mb-0">Linked jobs (including trashed): {{ $videoAsset->analysisJobs()->withTrashed()->count() }} — these records and their evidence/reviews are preserved.</p>
</div>

@if($videoAsset->isMissingPhysicalFile())
<div class="alert alert-warning mt-3" role="alert">
    <strong>The physical file is missing.</strong>
    Upload the <em>original</em> recording to recover this asset in place.
    @if($videoAsset->checksum_sha256)
        The upload is verified against the recorded SHA-256 checksum; a mismatched file is refused and nothing is changed.
    @else
        No checksum was recorded for this legacy asset, so the upload must match the recorded byte size exactly; the recovery is audit-logged as checksum-unverified.
    @endif
    A soft-deleted asset is restored to Video Assets once recovery succeeds.
</div>
<form method="POST" action="{{ route('video-assets.replace-file', $videoAsset->id) }}" enctype="multipart/form-data" class="mt-3">
    @csrf
    <div class="mb-3">
        <label for="video" class="form-label">Original video file</label>
        <input id="video" type="file" name="video" class="form-control" accept=".mp4,.avi,.mov,.mkv" required>
    </div>
    <button type="submit" class="btn btn-primary">Recover file</button>
    <a href="{{ route('video-assets.index') }}" class="btn btn-link">Cancel</a>
</form>
@else
<div class="alert alert-success mt-3" role="alert">The physical file for this asset is present; no recovery is needed.</div>
@endif
@endsection
