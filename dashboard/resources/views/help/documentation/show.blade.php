@extends('layouts.bootstrap')

@section('title', $document['title'])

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
            <li class="breadcrumb-item"><a href="{{ route('help.documentation.index') }}">Documentation</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $document['title'] }}</li>
        </ol>
    </nav>

    <h1 class="fw-bold mb-1">{{ $document['title'] }}</h1>
    <p class="text-muted mb-4">
        <i class="bi bi-people me-1" aria-hidden="true"></i>
        Audience: {{ $document['audience'] }} &middot; Sign-in required
    </p>

    <div class="card mb-4">
        <div class="card-body p-4 p-md-5">
            @if($slug === 'user-manual')
                @include('help.documentation.user-manual')
            @elseif($slug === 'administrator-guide')
                @include('help.documentation.administrator-guide')
            @elseif($slug === 'troubleshooting-guide')
                @include('help.documentation.troubleshooting-guide')
            @endif
        </div>
    </div>

    <nav class="d-flex flex-wrap gap-2 align-items-center" aria-label="Documentation">
        <a href="{{ route('help.documentation.index') }}" class="btn btn-outline-primary focus-ring">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
            All documentation
        </a>
        @foreach($documents as $doc)
            @if($doc['slug'] !== $slug)
                <a href="{{ route('help.documentation.show', $doc['slug']) }}" class="btn btn-outline-secondary focus-ring">
                    {{ $doc['title'] }}
                </a>
            @endif
        @endforeach
    </nav>
</div>
@endsection
