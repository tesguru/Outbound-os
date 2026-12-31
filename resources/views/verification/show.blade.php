@extends('layouts.verification')

@section('title', 'Batch #' . $record->id)

@section('content')
@php
    $pct = $record->total_emails > 0 ? min(100, (int) round($record->processed_emails / $record->total_emails * 100)) : 100;
@endphp

<div class="flex flex-wrap items-start justify-between gap-4 mb-6">
    <div>
        <a href="{{ route('verification.batches') }}" class="text-xs text-gray-500 hover:text-gray-900">← All batches</a>
        <h1 class="text-2xl font-semibold tracking-tight mt-1">{{ $record->name }}</h1>
        <p class="text-xs text-gray-500 mt-1">Batch #{{ $record->id }} · Created {{ $record->created_at->format('M j, Y g:i A') }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if($record->status !== 'COMPLETED')
            @if($record->status === 'PAUSED')
                <form method="POST" action="{{ route('verification.batches.resume', $record->id) }}">@csrf <button class="rd-btn">Resume</button></form>
            @else
                <form method="POST" action="{{ route('verification.batches.pause', $record->id) }}">@csrf <button class="rd-btn">Pause</button></form>
            @endif
        @endif
        <a href="{{ route('verification.batches.export', $record->id) }}" class="rd-btn">Export CSV</a>
    </div>
</div>

<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5" id="summary">
    <div class="rd-card p-4"><div class="text-xs text-gray-500">Total emails</div><div class="text-xl font-semibold mt-1" id="s-total">{{ $record->total_emails }}</div></div>
    <div class="rd-card p-4"><div class="text-xs text-gray-500">Processed</div><div class="text-xl font-semibold mt-1" id="s-processed">{{ $record->processed_emails }}</div></div>
    <div class="rd-card p-4"><div class="text-xs text-gray-500">Valid</div><div class="text-xl font-semibold mt-1 text-green-700" id="s-valid">{{ $record->valid_count }}</div></div>
    <div class="rd-card p-4"><div class="text-xs text-gray-500">Invalid</div><div class="text-xl font-semibold mt-1 text-red-700" id="s-invalid">{{ $record->invalid_count }}</div></div>
    <div class="rd-card p-4"><div class="text-xs text-gray-500">Unknown</div><div class="text-xl font-semibold mt-1 text-amber-700" id="s-unknown">{{ $record->unknown_count }}</div></div>
    <div class="rd-card p-4"><div class="text-xs text-gray-500">Catch-all</div><div class="text-xl font-semibold mt-1" id="s-catch-all">{{ $record->catch_all_count }}</div></div>
</div>

<div class="rd-card p-4 mb-5">
    <div class="flex items-center justify-between text-xs mb-2">
        <span><strong id="status-label">{{ $record->status }}</strong> <span id="status-note" class="text-gray-500">· {{ $pct }}% complete</span></span>
        <span id="error-count" class="text-gray-500">Errors: {{ $record->error_count }}</span>
    </div>
    <div class="w-full h-2 bg-gray-100 rounded overflow-hidden">
        <div id="progress-bar" class="h-2 bg-gray-900 rounded" style="width:{{ $pct }}%"></div>
    </div>
</div>

<div class="flex flex-wrap items-center gap-2 mb-4">
    <button type="button" class="rd-btn text-xs" onclick="copyGroup('VALID')">Copy valid</button>
    <button type="button" class="rd-btn text-xs" onclick="copyGroup('INVALID')">Copy invalid</button>
    <button type="button" class="rd-btn text-xs" onclick="copyGroup('UNKNOWN')">Copy unknown</button>
    <button type="button" class="rd-btn text-xs" onclick="copySelected()">Copy selected</button>
</div>

<div class="rd-card p-4 mb-4 flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-[180px]">
        <label class="block text-xs text-gray-500 mb-1">Status</label>
        <select id="filter-status" class="rd-input py-1.5 text-xs">
            <option value="">All statuses</option>
            @foreach($statuses as $s)
                <option value="{{ $s }}">{{ $s }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex-1 min-w-[200px]">
        <label class="block text-xs text-gray-500 mb-1">Search email or domain</label>
        <input id="filter-search" type="text" class="rd-input py-1.5 text-xs" placeholder="name@company.com">
    </div>
    <button type="button" class="rd-btn text-xs" onclick="loadResults(1)">Apply</button>
</div>

<div class="rd-card overflow-x-auto">
    <table class="rd-table">
        <thead>
            <tr>
                <th><input type="checkbox" id="select-all" onchange="toggleAll(this.checked)"></th>
                <th>Email address</th><th>Status</th><th>Domain</th><th>MX status</th>
                <th>Disposable</th><th>Role-based</th><th>Catch-all</th>
                <th>Duration</th><th>Verified date</th>
            </tr>
        </thead>
        <tbody id="results-body">
            <tr><td colspan="10" class="text-gray-500 py-6">Loading results…</td></tr>
        </tbody>
    </table>
</div>
<div class="flex items-center justify-between mt-4 text-xs text-gray-500">
    <span id="pagination-info"></span>
    <div class="flex gap-2">
        <button type="button" class="rd-btn text-xs" id="prev-page" onclick="loadResults(currentPage - 1)">Previous</button>
        <button type="button" class="rd-btn text-xs" id="next-page" onclick="loadResults(currentPage + 1)">Next</button>
    </div>
</div>

@push('scripts')
<script>
const BATCH_ID = {{ $record->id }};
let currentPage = 1;
let batchStatus = @json($record->status);
let pollTimer = null;

function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function badge(status) {
    const cls = ['VALID','DISPOSABLE','ROLE_BASED'].includes(status) ? 'rd-badge-valid'
        : status === 'INVALID' ? 'rd-badge-invalid'
        : ['UNKNOWN','BLOCKED','TIMEOUT','ERROR'].includes(status) ? 'rd-badge-unknown' : 'rd-badge-warn';
    return `<span class="rd-badge ${cls}">${esc(status)}</span>`;
}
function setText(id, value) { const el = document.getElementById(id); if (el) el.textContent = value; }

function updateSummary(b) {
    batchStatus = b.status;
    setText('s-total', b.total_emails);
    setText('s-processed', b.processed_emails);
    setText('s-valid', b.valid_count);
    setText('s-invalid', b.invalid_count);
    setText('s-unknown', b.unknown_count);
    setText('s-catch-all', b.catch_all_count);
    setText('status-label', b.status);
    setText('error-count', 'Errors: ' + b.error_count);
    const pct = b.total_emails > 0 ? Math.min(100, Math.round(b.processed_emails / b.total_emails * 100)) : 100;
    setText('status-note', '· ' + pct + '% complete');
    document.getElementById('progress-bar').style.width = pct + '%';
    if (['COMPLETED','PAUSED','FAILED'].includes(b.status) && pollTimer) {
        clearInterval(pollTimer); pollTimer = null;
        if (b.status === 'COMPLETED') loadResults(currentPage);
    }
}

async function loadResults(page = 1) {
    currentPage = page;
    const status = document.getElementById('filter-status').value;
    const search = document.getElementById('filter-search').value.trim();
    const qs = new URLSearchParams({page: String(page), status, search});
    const res = await fetch(`/batches/${BATCH_ID}/results?${qs}`, {headers:{'Accept':'application/json'}});
    if (!res.ok) return;
    const data = await res.json();
    updateSummary(data.batch);
    const body = document.getElementById('results-body');
    if (!data.results.length) {
        body.innerHTML = '<tr><td colspan="10" class="text-gray-500 py-6">No results match this filter.</td></tr>';
    } else {
        body.innerHTML = data.results.map(r => {
            const mx = r.mx_records && r.mx_records.length ? 'HAS_MX' : (r.verified_at ? 'NO_MX' : 'PENDING');
            return `<tr>
                <td><input type="checkbox" class="row-check" value="${esc(r.email)}"></td>
                <td>${esc(r.email)}</td>
                <td>${r.verified_at ? badge(r.status) : '<span class="rd-badge">PENDING</span>'}</td>
                <td>${esc(r.domain)}</td>
                <td>${mx}${r.is_catch_all ? ' · catch-all' : ''}</td>
                <td>${r.is_disposable ? 'Yes' : 'No'}</td>
                <td>${r.is_role_based ? 'Yes' : 'No'}</td>
                <td>${r.is_catch_all ? 'Yes' : 'No'}</td>
                <td>${r.verification_duration_ms != null ? esc(r.verification_duration_ms) + ' ms' : '—'}</td>
                <td class="text-gray-500">${r.verified_at ? esc(r.verified_at) : '—'}</td>
            </tr>`;
        }).join('');
    }
    document.getElementById('pagination-info').textContent =
        `Page ${data.pagination.current_page} of ${data.pagination.last_page} · ${data.pagination.total} result(s)`;
    document.getElementById('prev-page').disabled = data.pagination.current_page <= 1;
    document.getElementById('next-page').disabled = data.pagination.current_page >= data.pagination.last_page;
}

function toggleAll(checked) {
    document.querySelectorAll('.row-check').forEach(cb => cb.checked = checked);
}

async function copyText(text) {
    if (!text) { alert('No emails to copy.'); return; }
    try { await navigator.clipboard.writeText(text); }
    catch (e) {
        const ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta);
        ta.select(); document.execCommand('copy'); ta.remove();
    }
}

async function copyGroup(group) {
    let url = `/batches/${BATCH_ID}/emails`;
    if (group === 'VALID') url += '?status=VALID';
    else if (group === 'INVALID') url += '?status=INVALID';
    else url += '?status=UNKNOWN';
    const res = await fetch(url, {headers:{'Accept':'application/json'}});
    const data = await res.json();
    await copyText((data.emails || []).join('\n'));
}

async function copySelected() {
    const emails = Array.from(document.querySelectorAll('.row-check:checked')).map(c => c.value);
    await copyText(emails.join('\n'));
}

document.getElementById('filter-status').addEventListener('change', () => loadResults(1));
let searchTimer;
document.getElementById('filter-search').addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadResults(1), 300);
});

loadResults(1);
if (!['COMPLETED','PAUSED','FAILED'].includes(batchStatus)) {
    pollTimer = setInterval(() => loadResults(currentPage), 2500);
}
</script>
@endpush
@endsection
