@extends('layouts.bootstrap')

@section('title', 'Help Center')

@push('styles')
    @if($helpCssReady ?? false)
        @vite(['resources/css/help.css'])
    @endif
@endpush

@push('scripts')
    @if($helpJsReady ?? false)
        @vite(['resources/js/help.js'])
    @endif
@endpush

@section('content')
<div class="container-fluid py-3" data-help-search>

    <div class="mb-4">
        <h1 class="fw-bold mb-1">Help Center</h1>
        <p class="text-muted mb-0">
            Guides, frequently asked questions, troubleshooting and technical support.
        </p>
    </div>

    <section class="help-hero mb-4" aria-labelledby="helpHeroTitle">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="badge bg-light text-primary mb-3">
                    <i class="bi bi-stars me-1" aria-hidden="true"></i>
                    AI Surveillance Help Center
                </span>

                <h2 id="helpHeroTitle" class="fw-bold mb-3">
                    How can we help you?
                </h2>

                <p class="mb-4 opacity-75">
                    Learn how to upload examination videos, run AI analysis, review detected
                    events, manage evidence and operate live monitoring.
                </p>

                <form id="helpSearchForm" role="search" aria-label="Search help topics">
                    <label for="helpSearch" class="form-label fw-semibold mb-2">
                        Search help topics
                    </label>

                    <div class="input-group input-group-lg">
                        <span class="input-group-text bg-white border-0" aria-hidden="true">
                            <i class="bi bi-search"></i>
                        </span>

                        <input
                            id="helpSearch"
                            type="search"
                            class="form-control border-0 help-search-input"
                            placeholder="Search help topics..."
                            autocomplete="off"
                            aria-describedby="helpSearchStatus helpSearchHint"
                            data-help-search-input
                        >

                        <button
                            type="button"
                            id="helpSearchClear"
                            class="btn btn-light border-0 d-none"
                            data-help-clear
                            aria-label="Clear help search"
                        >
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                            <span class="d-none d-md-inline">Clear</span>
                        </button>
                    </div>
                </form>

                <p id="helpSearchHint" class="small mt-2 mb-0 opacity-75">
                    Tip: press <kbd>/</kbd> to jump to search, <kbd>Enter</kbd> to open the first match, <kbd>Esc</kbd> to clear.
                </p>

                <div
                    id="helpSearchStatus"
                    class="small mt-2 text-white"
                    role="status"
                    aria-live="polite"
                    aria-atomic="true"
                >{{ $searchableCount }} help topics available.</div>
            </div>

            <div class="col-lg-4 text-center d-none d-lg-block">
                <i class="bi bi-question-circle" style="font-size:110px;opacity:.8" aria-hidden="true"></i>
            </div>
        </div>
    </section>

    <nav class="help-section-nav" aria-label="Help sections">
        <a href="#help-sitemap">Site Map</a>
        <a href="#help-getting-started">Getting Started</a>
        <a href="#help-feature-guides">Feature Guides</a>
        <a href="#help-role-shortcuts">Your Role Shortcuts</a>
        <a href="#help-documentation">Documentation</a>
        <a href="#help-faq">FAQ</a>
        <a href="#help-glossary">Glossary</a>
        <a href="#help-troubleshooting">Troubleshooting</a>
        <a href="#help-support">Support</a>
    </nav>

    <section class="mb-5" data-help-section id="help-sitemap" aria-labelledby="helpSiteMapTitle">
        <h2 id="helpSiteMapTitle" class="help-section-title">
            <i class="bi bi-diagram-3 text-primary me-2" aria-hidden="true"></i>
            System Site Map
        </h2>
        <p class="text-muted">
            Every module you are authorized to open, grouped by purpose. Links you cannot use
            for your role are hidden. Use the help search above to filter this map by keyword.
        </p>
        <div class="accordion help-sitemap-accordion" id="helpSiteMap">
            @foreach($siteMapGroups as $gIndex => $group)
                <div class="accordion-item">
                    <h3 class="accordion-header" id="siteMapHeading{{ $gIndex }}">
                        <button class="accordion-button {{ ($group['has_current'] || $gIndex === 0) ? '' : 'collapsed' }}" type="button"
                            data-bs-toggle="collapse" data-bs-target="#siteMapCollapse{{ $gIndex }}"
                            aria-expanded="{{ ($group['has_current'] || $gIndex === 0) ? 'true' : 'false' }}"
                            aria-controls="siteMapCollapse{{ $gIndex }}">
                            <i class="bi {{ $group['icon'] }} me-2" aria-hidden="true"></i>
                            {{ $group['title'] }}
                            @if($group['has_current'])<span class="badge bg-primary ms-2">You are here</span>@endif
                        </button>
                    </h3>
                    <div id="siteMapCollapse{{ $gIndex }}" class="accordion-collapse collapse {{ ($group['has_current'] || $gIndex === 0) ? 'show' : '' }}"
                        aria-labelledby="siteMapHeading{{ $gIndex }}" data-bs-parent="#helpSiteMap">
                        <div class="accordion-body">
                            <p class="text-muted small mb-3">{{ $group['description'] }}</p>
                            <ul class="list-unstyled mb-0 row g-3">
                                @foreach($group['entries'] as $entry)
                                    <li class="col-12 col-md-6" data-help-item data-help-title="{{ $entry['label'] }}"
                                        data-help-keywords="{{ $group['title'] }} {{ $entry['description'] }} {{ $entry['permission'] }}">
                                        <a href="{{ $entry['url'] }}" class="help-sitemap-link focus-ring {{ $entry['active'] ? 'is-current' : '' }}"
                                           @if($entry['active']) aria-current="page" @endif>
                                            <span class="fw-semibold">{{ $entry['label'] }}</span>
                                            @if($entry['active'])<span class="badge bg-primary">You are here</span>@endif
                                            <span class="d-block text-muted small">{{ $entry['description'] }}</span>
                                            <span class="d-block small text-muted"><i class="bi bi-key me-1" aria-hidden="true"></i>{{ $entry['permission'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <div
        id="helpSearchNoResults"
        class="card help-no-results d-none"
        data-help-no-results
        hidden
    >
        <div class="empty-state p-0">
            <div class="empty-icon" aria-hidden="true">
                <i class="bi bi-search"></i>
            </div>
            <h2 class="h5 fw-bold">No help topics match your search</h2>
            <p class="text-muted mb-3">
                Try different words, for example “job failed”, “Remote Job ID”, “evidence quality” or “trash”.
            </p>
            <button type="button" class="btn btn-outline-primary focus-ring" data-help-clear>
                <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>
                Clear search
            </button>
        </div>
    </div>

    <section class="mb-5" data-help-section id="help-getting-started" aria-labelledby="helpGettingStartedTitle">
        <h2 id="helpGettingStartedTitle" class="help-section-title">
            <i class="bi bi-rocket-takeoff text-primary me-2" aria-hidden="true"></i>
            Getting Started
        </h2>

        <div class="card">
            <div class="card-body p-4">
                <ol class="help-steps list-unstyled">
                    @foreach($steps as $index => $step)
                        <li
                            class="help-step"
                            data-help-item
                            data-help-title="{{ $step['title'] }}"
                            data-help-keywords="{{ $step['keywords'] }}"
                        >
                            <span class="help-step-number" aria-hidden="true">{{ $index + 1 }}</span>
                            <div>
                                <h3 class="h6 fw-bold mb-1">{{ $step['title'] }}</h3>
                                <p class="text-muted mb-1">{{ $step['text'] }}</p>
                                <p class="help-permission mb-1">
                                    <i class="bi bi-key me-1" aria-hidden="true"></i>
                                    <span class="fw-semibold">Required permission:</span> {{ $step['permission'] }}
                                </p>
                                <p class="small text-muted mb-2">
                                    <span class="fw-semibold">Common problem:</span> {{ $step['note'] }}
                                </p>
                                @if($step['url'])
                                    <a
                                        href="{{ $step['url'] }}"
                                        class="btn btn-sm btn-outline-primary focus-ring"
                                        aria-label="Open {{ $step['label'] }}: {{ $step['title'] }}"
                                    >
                                        Open {{ $step['label'] }}
                                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                                    </a>
                                @else
                                    <span class="small text-muted">
                                        <i class="bi bi-lock me-1" aria-hidden="true"></i>
                                        Not available for your current role
                                    </span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>

    <section class="mb-5" data-help-section id="help-feature-guides" aria-labelledby="helpFeatureGuidesTitle">
        <h2 id="helpFeatureGuidesTitle" class="help-section-title">
            <i class="bi bi-grid text-primary me-2" aria-hidden="true"></i>
            Feature Guides
        </h2>

        <div class="row g-4">
            @forelse($guides as $guide)
                <div
                    class="col-12 col-md-6 col-xl-4"
                    data-help-item
                    data-help-title="{{ $guide['title'] }}"
                    data-help-keywords="{{ $guide['keywords'] }}"
                >
                    <article class="help-card p-4">
                        <div class="help-icon" data-accent="{{ $guide['accent'] }}" aria-hidden="true">
                            <i class="bi {{ $guide['icon'] }}"></i>
                        </div>

                        <h3 class="h5 fw-bold">{{ $guide['title'] }}</h3>

                        <p class="text-muted">{{ $guide['text'] }}</p>

                        <p class="help-permission">
                            <i class="bi bi-key me-1" aria-hidden="true"></i>
                            <span class="fw-semibold">Required permission:</span> {{ $guide['permission'] }}
                        </p>

                        <a
                            href="{{ $guide['url'] }}"
                            class="btn btn-sm btn-outline-primary focus-ring"
                            aria-label="Open module: {{ $guide['title'] }}"
                        >
                            Open Module
                            <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                        </a>
                    </article>
                </div>
            @empty
                <div class="col-12">
                    <p class="text-muted mb-0">No feature modules are available for your current role.</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="mb-5" data-help-section id="help-role-shortcuts" aria-labelledby="helpRoleShortcutsTitle">
        <h2 id="helpRoleShortcutsTitle" class="help-section-title">
            <i class="bi bi-person-badge text-primary me-2" aria-hidden="true"></i>
            Your Role Shortcuts
        </h2>
        @forelse($roleShortcuts as $shortcut)
            <div class="card mb-3" data-help-item data-help-title="{{ $shortcut['label'] }} shortcuts" data-help-keywords="role {{ $shortcut['role'] }} permission shortcut task">
                <div class="card-body">
                    <h3 class="h6 fw-bold mb-1">{{ $shortcut['label'] }} <span class="text-muted fw-normal">({{ $shortcut['role'] }})</span></h3>
                    <p class="text-muted mb-0">{{ $shortcut['tasks'] }}</p>
                </div>
            </div>
        @empty
            <div class="card" data-help-item data-help-title="No role assigned" data-help-keywords="no role permission 403 administrator assign">
                <div class="card-body text-muted">No role is assigned to this account yet, so only basic verified pages are listed. Ask a system administrator to assign the role for your duties; restricted modules stay hidden until then.</div>
            </div>
        @endforelse
    </section>

    <section class="mb-5" data-help-section id="help-documentation" aria-labelledby="helpDocumentationTitle">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 id="helpDocumentationTitle" class="help-section-title mb-0">
                <i class="bi bi-journal-text text-primary me-2" aria-hidden="true"></i>
                Documentation
            </h2>
            <a href="{{ route('help.documentation.index') }}" class="btn btn-sm btn-outline-primary focus-ring">
                View all documentation
                <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>

        <p class="text-muted">
            Documentation is available only to signed-in, verified users. Some guides are
            additionally limited to administrators and are not listed for accounts without that permission.
        </p>

        <div class="row g-4">
            @foreach($documents as $document)
                <div
                    class="col-12 col-md-6 col-xl-4"
                    data-help-item
                    data-help-title="{{ $document['title'] }}"
                    data-help-keywords="documentation guide manual {{ $document['title'] }} {{ $document['audience'] }}"
                >
                    <article class="help-card p-4">
                        <div class="help-icon" data-accent="primary" aria-hidden="true">
                            <i class="bi {{ $document['icon'] }}"></i>
                        </div>

                        <h3 class="h5 fw-bold">{{ $document['title'] }}</h3>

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
    </section>

    <section class="mb-5" data-help-section id="help-faq" aria-labelledby="helpFaqTitle">
        <h2 id="helpFaqTitle" class="help-section-title">
            <i class="bi bi-chat-square-question text-primary me-2" aria-hidden="true"></i>
            Frequently Asked Questions
        </h2>

        <div class="accordion help-accordion" id="helpFaq">
            @foreach($faqs as $index => $faq)
                <div
                    class="accordion-item"
                    data-help-item
                    data-help-title="{{ $faq['q'] }}"
                    data-help-keywords="{{ $faq['keywords'] }}"
                >
                    <h3 class="accordion-header" id="faqHeading{{ $index }}">
                        <button
                            class="accordion-button collapsed"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#faqCollapse{{ $index }}"
                            aria-expanded="false"
                            aria-controls="faqCollapse{{ $index }}"
                        >
                            {{ $faq['q'] }}
                        </button>
                    </h3>

                    <div
                        id="faqCollapse{{ $index }}"
                        class="accordion-collapse collapse"
                        aria-labelledby="faqHeading{{ $index }}"
                        data-bs-parent="#helpFaq"
                    >
                        <div class="accordion-body text-muted">
                            {{ $faq['a'] }}
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="mb-5" data-help-section id="help-glossary" aria-labelledby="helpGlossaryTitle">
        <h2 id="helpGlossaryTitle" class="help-section-title">
            <i class="bi bi-bookmark text-primary me-2" aria-hidden="true"></i>
            Glossary
        </h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle help-glossary-table">
                <caption class="visually-hidden">System terminology and definitions</caption>
                <thead class="table-light"><tr><th scope="col">Term</th><th scope="col">Meaning</th></tr></thead>
                <tbody>
                    @foreach($glossary as $term)
                        <tr data-help-item data-help-title="{{ $term['term'] }}" data-help-keywords="{{ $term['keywords'] }}">
                            <th scope="row">{{ $term['term'] }}</th>
                            <td>{{ $term['definition'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="mb-5" data-help-section aria-labelledby="helpResponsibleTitle">
        <div
            class="alert alert-warning border-0 rounded-4 p-4 mb-0"
            data-help-item
            data-help-title="Responsible AI and Human Review"
            data-help-keywords="responsible ai human review proof misconduct alert decision"
        >
            <h2 id="helpResponsibleTitle" class="h5 fw-bold">
                <i class="bi bi-shield-exclamation me-2" aria-hidden="true"></i>
                Responsible AI &amp; Human Review
            </h2>

            <p class="mb-2">
                AI-generated alerts indicate observable events that require human review.
            </p>

            <p class="fw-semibold mb-2">
                An alert is not proof of academic misconduct.
            </p>

            <p class="mb-0">
                Final academic or disciplinary decisions remain with authorized human reviewers
                and the institution.
            </p>
        </div>
    </section>

    <section class="mb-5" data-help-section id="help-troubleshooting" aria-labelledby="helpTroubleshootingTitle">
        <h2 id="helpTroubleshootingTitle" class="help-section-title">
            <i class="bi bi-tools text-primary me-2" aria-hidden="true"></i>
            Troubleshooting
        </h2>

        <div class="table-responsive">
            <table class="table table-hover align-middle help-troubleshooting-table">
                <caption class="visually-hidden">
                    Common problems and recommended actions
                </caption>

                <thead class="table-light">
                    <tr>
                        <th scope="col">Problem</th>
                        <th scope="col">Recommended Action</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($troubleshooting as $row)
                        <tr
                            data-help-item
                            data-help-title="{{ $row['problem'] }}"
                            data-help-keywords="{{ $row['keywords'] }}"
                        >
                            <th scope="row">{{ $row['problem'] }}</th>
                            <td>{{ $row['action'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="mb-4" data-help-section id="help-support" aria-labelledby="helpSupportTitle">
        <div
            class="help-support p-4"
            data-help-item
            data-help-title="Need additional help? Contact Support and Report a Bug"
            data-help-keywords="support contact help bug report email maintainer issue"
        >
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <h2 id="helpSupportTitle" class="h4 fw-bold mb-2">
                        Need additional help?
                    </h2>

                    <p class="text-muted mb-3">
                        Contact the project maintainer for technical assistance or configuration
                        questions. For a bug report, include your job ID, Remote Job ID and
                        correlation ID if relevant &mdash; never include passwords, camera
                        credentials or personal data.
                    </p>

                    <p class="mb-2">
                        <i class="bi bi-envelope text-primary me-2" aria-hidden="true"></i>
                        <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a>
                    </p>

                    <p class="mb-0">
                        <i class="bi bi-book text-primary me-2" aria-hidden="true"></i>
                        Start with the
                        <a href="{{ route('help.documentation.index') }}">Documentation</a>
                        above, including the Troubleshooting Guide.
                    </p>
                </div>

                <div class="col-lg-4">
                    <div class="d-flex flex-column flex-sm-row flex-lg-column gap-2 justify-content-lg-end align-items-stretch align-items-lg-end">
                        <a href="{{ $supportMailto }}" class="btn btn-primary px-4 focus-ring">
                            <i class="bi bi-envelope me-2" aria-hidden="true"></i>
                            Contact Support
                        </a>
                        <a href="{{ $bugMailto }}" class="btn btn-outline-primary px-4 focus-ring">
                            <i class="bi bi-bug me-2" aria-hidden="true"></i>
                            Report a Bug
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

</div>
@endsection
