@extends('layouts.bootstrap')

@section('title', 'Documentation')

@push('styles')
    @if($helpCssReady ?? false)
        @vite(['resources/css/help.css'])
    @endif
@endpush

@section('content')
<div class="container-fluid py-3">
    <nav aria-label="Breadcrumb" class="mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('help.index') }}">Help Center</a></li>
            <li class="breadcrumb-item active" aria-current="page">Documentation</li>
        </ol>
    </nav>

    <h1 class="fw-bold mb-1">Documentation</h1>
    <p class="text-muted mb-4">
        Signed-in, verified users only. Guides outside your permissions are not listed.
    </p>

    <div class="row g-4">
        @foreach($documents as $document)
            <div class="col-12 col-md-6 col-xl-4">
                <article class="help-card p-4">
                    <div class="help-icon" data-accent="primary" aria-hidden="true">
                        <i class="bi {{ $document['icon'] }}"></i>
                    </div>

                    <h2 class="h5 fw-bold">{{ $document['title'] }}</h2>

                    <p class="text-muted">{{ $document['description'] }}</p>

                    <p class="help-permission">
                        <i class="bi bi-people me-1" aria-hidden="true"></i>
                        <span class="fw-semibold">Audience:</span> {{ $document['audience'] }}
                    </p>

                    <a
                        href="{{ route('help.documentation.show', $document['slug']) }}"
                        class="btn btn-sm btn-outline-primary focus-ring"
                        aria-label="Read documentation: {{ $document['title'] }}"
                    >
                        Read Guide
                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                    </a>
                </article>
            </div>
        @endforeach
    </div>

    <p class="mt-4 mb-0">
        <a href="{{ route('help.index') }}" class="focus-ring">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
            Back to Help Center
        </a>
    </p>
</div>
@endsection
