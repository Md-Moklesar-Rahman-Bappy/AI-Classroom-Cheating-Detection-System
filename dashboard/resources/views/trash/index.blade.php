@extends("layouts.bootstrap")
@section("title","Trash")
@section("content")
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start gap-3 mb-3">
    <div>
        <h1 class="h4 mb-1" style="font-weight:700;letter-spacing:-.02em">Trash Management</h1>
        <p class="text-muted mb-0" style="font-size:13px">Soft-deleted records across the system. Restore is guarded by linked-record and physical-file checks; permanent deletion is restricted.</p>
    </div>
    <span class="badge bg-warning text-dark">Trash</span>
</div>

<div class="alert alert-warning d-flex gap-2 py-2" role="note" style="font-size:13px">
    <i class="bi bi-shield-exclamation flex-shrink-0" aria-hidden="true"></i>
    <div><strong>Permanent deletion is restricted.</strong> Records linked to analysis jobs, evidence, review decisions or audit history are preserved and cannot be permanently deleted from this screen. Only records with no linked children — checked against both live and trashed rows — are eligible; video assets, analysis jobs and evidence files are always retained.</div>
</div>

@php $canForce = auth()->user()->hasAnyRole(['system_admin']); @endphp

<div class="row g-3 mb-4" aria-label="Trash summary">
    @php
        $cards = [
            ['label'=>'Total Deleted','value'=>$summary['total'],'icon'=>'bi-trash','bg'=>'bg-dark','text'=>'text-dark'],
            ['label'=>'Deleted Videos','value'=>$summary['videos'],'icon'=>'bi-collection-play','bg'=>'bg-primary','text'=>'text-primary'],
            ['label'=>'Deleted Analysis Jobs','value'=>$summary['jobs'],'icon'=>'bi-cpu','bg'=>'bg-info','text'=>'text-info'],
            ['label'=>'Recoverable Items','value'=>$summary['recoverable'],'icon'=>'bi-arrow-counterclockwise','bg'=>'bg-success','text'=>'text-success'],
            ['label'=>'Restricted Items','value'=>$summary['restricted'],'icon'=>'bi-lock','bg'=>'bg-warning','text'=>'text-warning'],
        ];
    @endphp
    @foreach($cards as $card)
    <div class="col-6 col-lg">
        <div class="card h-100"><div class="card-body d-flex align-items-center gap-3">
            <span class="{{ $card['bg'] }} bg-opacity-10 {{ $card['text'] }} icon kpi-card rounded d-flex align-items-center justify-content-center flex-shrink-0" style="width:40px;height:40px"><i class="bi {{ $card['icon'] }}" aria-hidden="true"></i></span>
            <div style="min-width:0"><div style="font-size:20px;font-weight:700;font-variant-numeric:tabular-nums">{{ $card['value'] }}</div><div class="text-muted" style="font-size:11px">{{ $card['label'] }}</div></div>
        </div></div>
    </div>
    @endforeach
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="{{ route('trash.index') }}" class="row g-2 align-items-end" role="search" aria-label="Filter trash">
            <div class="col-12 col-md">
                <label for="trash-search" class="form-label" style="font-size:12px">Search</label>
                <input id="trash-search" type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Name, filename, event type, email…" aria-label="Search trash">
            </div>
            <div class="col-6 col-md-4">
                <label for="trash-type" class="form-label" style="font-size:12px">Record Type</label>
                <select id="trash-type" name="type" class="form-select form-select-sm" aria-label="Filter by record type">
                    <option value="">All record types</option>
                    @foreach($types as $key => $label)<option value="{{ $key }}" @selected($typeFilter === $key)>{{ $label }} ({{ $perTypeCounts[$key] ?? 0 }})</option>@endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm focus-ring"><i class="bi bi-funnel me-1" aria-hidden="true"></i> Filter</button>
                <a href="{{ route('trash.index') }}" class="btn btn-outline-secondary btn-sm focus-ring">Clear</a>
            </div>
        </form>
    </div>
</div>

<form id="trash-bulk-restore" method="POST" action="{{ route('trash.bulk-restore') }}" class="d-none">@csrf<input type="hidden" name="confirmation" value="RESTORE SELECTED"><div data-bulk-hiddens></div></form>
@if($canForce)
<form id="trash-bulk-force" method="POST" action="{{ route('trash.bulk-force') }}" class="d-none">@csrf<input type="hidden" name="confirmation" value="DELETE PERMANENTLY"><div data-bulk-force-hiddens></div></form>
@endif

<div class="card">
    <div class="card-header bg-white d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <h2 class="h6 mb-0" style="font-size:11px;letter-spacing:.06em;text-transform:uppercase"><i class="bi bi-trash me-2 text-warning" aria-hidden="true"></i> Deleted Records</h2>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="text-muted" style="font-size:12px"><strong data-trash-count>0</strong> selected</span>
            <button type="button" class="btn btn-sm btn-success focus-ring" data-trash-btn="restore" onclick="submitBulk('restore')" disabled>Restore selected</button>
            @if($canForce)
            <button type="button" class="btn btn-sm btn-danger focus-ring" data-trash-btn="force" onclick="submitBulk('force')" disabled>Delete permanently</button>
            @endif
            <span class="text-muted" style="font-size:11px">{{ $items->total() }} result(s)</span>
        </div>
    </div>
    @if($items->isEmpty())
        <div class="empty-state" role="status">
            <div class="empty-icon"><i class="bi bi-trash" aria-hidden="true"></i></div>
            <p class="fw-semibold mb-1">Trash is empty</p>
            <p class="text-muted mb-3" style="font-size:13px">@if($search || $typeFilter) No deleted records match the current filters. @else No soft-deleted records are currently in Trash. @endif</p>
            @if($search || $typeFilter)<a href="{{ route('trash.index') }}" class="btn btn-outline-secondary btn-sm focus-ring">Clear filters</a>@endif
        </div>
    @else
    <div class="table-responsive d-none d-md-block">
        <table class="table table-hover align-middle mb-0" style="font-size:13px">
            <caption class="visually-hidden">Soft-deleted records in trash</caption>
            <thead><tr>
                <th scope="col" style="width:40px"><input type="checkbox" data-trash-select-all aria-label="Select all items on this page" onclick="toggleSelectAll(this)"></th>
                <th scope="col">SL</th><th scope="col">Record Type</th><th scope="col">Name</th><th scope="col">Deleted At</th><th scope="col">Deleted By</th><th scope="col">Linked Records</th><th scope="col">Recoverability</th><th scope="col">Actions</th>
            </tr></thead>
            <tbody>
            @foreach($items as $i => $item)
                <tr>
                    <td><input type="checkbox" class="trash-item-check" value="{{ $item['type'] }}:{{ $item['id'] }}" aria-label="Select {{ $item['label'] }} {{ $item['id'] }}" onclick="updateSelection()"></td>
                    <td class="text-muted" style="font-variant-numeric:tabular-nums">{{ $items->firstItem() + $i }}</td>
                    <td><span class="badge bg-light text-dark border status-badge">{{ $item['label'] }}</span><div class="text-muted" style="font-size:11px">#{{ $item['id'] }}</div></td>
                    <td style="max-width:260px"><span class="truncate d-inline-block" style="max-width:260px" title="{{ $item['name'] }}">{{ $item['name'] }}</span></td>
                    <td class="text-muted" style="font-size:12px;white-space:nowrap">{{ $item['deleted_at']?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td class="text-muted">{{ $item['deleted_by'] ?? '—' }}</td>
                    <td class="text-muted" style="font-size:12px">{{ $item['linked'] }}</td>
                    <td>
                        @if($item['recoverable'])
                            <span class="badge bg-success status-badge">Recoverable</span>
                        @else
                            <span class="badge bg-danger status-badge" title="{{ $item['restore_blocker'] }}">Blocked</span>
                            <div><span class="badge bg-light text-dark border status-badge">{{ $item['restore_category_label'] ?? 'Blocked' }}</span></div>
                            <div class="text-danger" style="font-size:11px;max-width:200px" title="{{ $item['restore_blocker'] }}">{{ Str::limit($item['restore_blocker'], 70) }}</div>
                        @endif
                        @if($item['permanent_blocker'])
                            <div><span class="badge bg-warning text-dark status-badge" title="{{ $item['permanent_blocker'] }}">Permanent delete restricted</span><span class="text-muted d-block" style="font-size:11px">{{ str_replace('_', ' ', $item['permanent_category'] ?? '') }}</span></div>
                        @else
                            <div><span class="badge bg-light text-dark border status-badge">Permanent delete: eligible</span></div>
                        @endif
                    </td>
                    <td style="white-space:nowrap">
                        @if($item['recoverable'])
                            <form method="POST" action="{{ route('trash.restore', $item['id']) }}?type={{ $item['type'] }}" class="d-inline" data-confirm-restore="{{ $item['label'] }} {{ $item['id'] }}">@csrf<button type="submit" class="btn btn-sm btn-success focus-ring" aria-label="Restore {{ $item['label'] }} {{ $item['id'] }}">Restore</button></form>
                        @else
                            <button type="button" class="btn btn-sm btn-success" disabled title="{{ $item['restore_blocker'] }}">Restore</button>
                        @endif
                        @if(($item['type'] ?? '') === 'VideoAsset' && ($item['restore_category'] ?? '') === 'missing_file')
                            <a href="{{ route('video-assets.recover', $item['id']) }}" class="btn btn-sm btn-primary focus-ring" aria-label="Recover missing file for {{ $item['label'] }} {{ $item['id'] }}">Recover file</a>
                        @endif
                        @if($canForce)
                            @if($item['permanent_blocker'])
                                <button type="button" class="btn btn-sm btn-outline-danger" disabled title="{{ $item['permanent_blocker'] }}">Delete restricted</button>
                            @else
                                <form method="POST" action="{{ route('trash.force', $item['id']) }}?type={{ $item['type'] }}" class="d-inline" data-confirm-force>@csrf<button type="submit" class="btn btn-sm btn-danger focus-ring" aria-label="Permanently delete {{ $item['label'] }} {{ $item['id'] }}">Delete</button></form>
                            @endif
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="d-md-none p-2">
        @foreach($items as $i => $item)
            <div class="card p-3 mb-2">
                <div class="d-flex justify-content-between gap-2 align-items-start">
                    <label class="d-flex gap-2 align-items-start" style="min-width:0">
                        <input type="checkbox" class="trash-item-check mt-1" value="{{ $item['type'] }}:{{ $item['id'] }}" aria-label="Select {{ $item['label'] }} {{ $item['id'] }}" onclick="updateSelection()">
                        <span style="min-width:0"><span class="fw-semibold">{{ $item['label'] }} #{{ $item['id'] }}</span><span class="d-block text-muted" style="font-size:12px">{{ Str::limit($item['name'], 60) }}</span></span>
                    </label>
                    <span class="badge {{ $item['recoverable'] ? 'bg-success' : 'bg-danger' }} status-badge flex-shrink-0">{{ $item['recoverable'] ? 'Recoverable' : 'Blocked' }}</span>
                </div>
                <div class="text-muted mt-1" style="font-size:12px">Deleted {{ $item['deleted_at']?->format('Y-m-d H:i') ?? '—' }} • Linked: {{ $item['linked'] }}@if($item['permanent_blocker']) • Permanent delete restricted ({{ str_replace('_', ' ', $item['permanent_category'] ?? '') }}) @else • Permanent delete eligible @endif</div>
                @if(! $item['recoverable'])<div class="text-danger" style="font-size:12px"><span class="badge bg-light text-dark border status-badge">{{ $item['restore_category_label'] ?? 'Blocked' }}</span> {{ $item['restore_blocker'] }}</div>@endif
                <div class="d-flex gap-1 mt-2 flex-wrap">
                    @if($item['recoverable'])
                        <form method="POST" action="{{ route('trash.restore', $item['id']) }}?type={{ $item['type'] }}" class="d-inline" data-confirm-restore="{{ $item['label'] }} {{ $item['id'] }}">@csrf<button type="submit" class="btn btn-sm btn-success focus-ring">Restore</button></form>
                    @endif
                    @if(($item['type'] ?? '') === 'VideoAsset' && ($item['restore_category'] ?? '') === 'missing_file')
                        <a href="{{ route('video-assets.recover', $item['id']) }}" class="btn btn-sm btn-primary focus-ring">Recover file</a>
                    @endif
                    @if($canForce && ! $item['permanent_blocker'])
                        <form method="POST" action="{{ route('trash.force', $item['id']) }}?type={{ $item['type'] }}" class="d-inline" data-confirm-force>@csrf<button type="submit" class="btn btn-sm btn-danger focus-ring">Delete permanently</button></form>
                    @elseif($canForce && $item['permanent_blocker'])
                        <button type="button" class="btn btn-sm btn-outline-danger" disabled title="{{ $item['permanent_blocker'] }}">Delete restricted</button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    <div class="card-footer bg-white d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="text-muted" style="font-size:12px">Showing {{ $items->firstItem() }}–{{ $items->lastItem() }} of {{ $items->total() }}. Deleted By is not recorded by the soft-delete layer and shows “—”.</span>
        {{ $items->links() }}
    </div>
    @endif
</div>
@endsection

@push("scripts")
<script>
function selectedTrashItems(){return [...document.querySelectorAll('.trash-item-check:checked')].map(c=>c.value)}
function toggleSelectAll(box){document.querySelectorAll('.trash-item-check').forEach(c=>{c.checked=box.checked});updateSelection()}
function updateSelection(){
    const items=selectedTrashItems();
    document.querySelector('[data-trash-count]').textContent=items.length;
    document.querySelector('[data-trash-btn="restore"]').disabled=items.length===0;
    const forceBtn=document.querySelector('[data-trash-btn="force"]'); if(forceBtn) forceBtn.disabled=items.length===0;
    [['#trash-bulk-restore','[data-bulk-hiddens]'],['#trash-bulk-force','[data-bulk-force-hiddens]']].forEach(([f,h])=>{
        const form=document.querySelector(f), wrap=form?form.querySelector(h):null; if(!wrap) return;
        wrap.innerHTML='';
        items.forEach(v=>{const i=document.createElement('input');i.type='hidden';i.name='items[]';i.value=v;wrap.appendChild(i)});
    });
}
function confirmAction(opts,form){if(window.Swal){Swal.fire(opts).then(r=>{if(r.isConfirmed)form.submit()})}else if(confirm(opts.title+' '+opts.text)){form.submit()}}
function submitBulk(action){
    const items=selectedTrashItems(); if(!items.length) return;
    if(action==='restore'){
        confirmAction({icon:'warning',title:'Restore selected?',text:items.length+' item(s) will be restored. Blocked items will be skipped.',showCancelButton:true,confirmButtonColor:'#198754',confirmButtonText:'Restore'},document.getElementById('trash-bulk-restore'));
    }else{
        const form=document.getElementById('trash-bulk-force'); if(!form) return;
        if(window.Swal){Swal.fire({icon:'warning',title:'Permanently delete?',text:items.length+' item(s). Restricted records will be preserved. This CANNOT be undone.',showCancelButton:true,confirmButtonColor:'#dc2626',confirmButtonText:'Delete eligible',input:'text',inputPlaceholder:'DELETE PERMANENTLY',inputValidator:v=>v!=='DELETE PERMANENTLY'?'Type DELETE PERMANENTLY to confirm.':''}).then(r=>{if(r.isConfirmed)form.submit()})}
        else if(confirm('Permanently delete selected eligible items?')){form.submit()}
    }
}
document.querySelectorAll('[data-confirm-restore]').forEach(f=>f.addEventListener('submit',e=>{e.preventDefault();confirmAction({icon:'warning',title:'Restore this record?',text:f.getAttribute('data-confirm-restore'),showCancelButton:true,confirmButtonColor:'#198754',confirmButtonText:'Restore'},f)}));
document.querySelectorAll('[data-confirm-force]').forEach(f=>f.addEventListener('submit',e=>{e.preventDefault();confirmAction({icon:'warning',title:'Permanently delete?',text:'This CANNOT be undone.',showCancelButton:true,confirmButtonColor:'#dc2626',confirmButtonText:'Delete forever'},f)}));
</script>
@endpush
