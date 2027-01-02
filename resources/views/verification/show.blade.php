@extends('layouts.app')

@section('title', $record->name)
@section('subtitle', 'Batch #' . $record->id . ' · Created ' . $record->created_at->format('M j, Y g:i A'))

@section('topbar-actions')
    <a href="{{ route('verification.batches') }}" class="btn btn-ghost">← All Batches</a>
    @if($record->status !== 'COMPLETED')
        @if($record->status === 'PAUSED')
            <form method="POST" action="{{ route('verification.batches.resume', $record->id) }}">@csrf <button class="btn btn-primary">Resume</button></form>
        @else
            <form method="POST" action="{{ route('verification.batches.pause', $record->id) }}">@csrf <button class="btn btn-ghost">Pause</button></form>
        @endif
    @endif
    @if(($record->unknown_count + $record->error_count) > 0 && $record->status !== 'PAUSED')
        <form method="POST" action="{{ route('verification.batches.retry-unknown', $record->id) }}" onsubmit="return confirm('Retry {{ $record->unknown_count + $record->error_count }} unknown / timed-out email(s)? Confirmed VALID and INVALID results will not change.')">
            @csrf
            <button class="btn btn-ghost">↻ Retry unknown</button>
        </form>
    @endif
    <a href="{{ route('verification.batches.export', $record->id) }}" class="btn btn-ghost">Export CSV</a>
@endsection

@section('content')
@php
    $pct = $record->total_emails > 0 ? min(100, (int) round($record->processed_emails / $record->total_emails * 100)) : 100;
@endphp

<div class="grid-4 mb-4" id="summary" style="grid-template-columns:repeat(auto-fit,minmax(130px,1fr));">
    <div class="stat-card"><div class="stat-label">Total Emails</div><div class="stat-value"><span id="s-total">{{ $record->total_emails }}</span></div></div>
    <div class="stat-card"><div class="stat-label">Processed</div><div class="stat-value"><span id="s-processed">{{ $record->processed_emails }}</span></div></div>
    <div class="stat-card"><div class="stat-label">Valid</div><div class="stat-value"><span style="color:var(--accent);" id="s-valid">{{ $record->valid_count }}</span></div></div>
    <div class="stat-card"><div class="stat-label">Invalid</div><div class="stat-value"><span style="color:var(--red);" id="s-invalid">{{ $record->invalid_count }}</span></div></div>
    <div class="stat-card"><div class="stat-label">Unknown</div><div class="stat-value"><span style="color:var(--yellow);" id="s-unknown">{{ $record->unknown_count }}</span></div></div>
    <div class="stat-card"><div class="stat-label">Catch-all</div><div class="stat-value"><span style="color:var(--blue);" id="s-catch-all">{{ $record->catch_all_count }}</span></div></div>
</div>

<div class="card" style="margin-bottom:1rem;">
    <div style="display:flex;align-items:center;justify-content:space-between;font-size:0.7rem;color:var(--muted);margin-bottom:0.6rem;">
        <span><strong id="status-label" style="color:var(--text);">{{ $record->status }}</strong> <span id="status-note">· {{ $pct }}% complete</span></span>
        <span id="error-count">Errors: {{ $record->error_count }}</span>
    </div>
    <div style="height:8px;background:var(--muted2);border-radius:999px;overflow:hidden;">
        <div id="progress-bar" style="height:100%;width:{{ $pct }}%;background:var(--accent);border-radius:999px;transition:width .3s;"></div>
    </div>
</div>

<div style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-bottom:1rem;">
    <button type="button" class="btn btn-ghost" style="font-size:0.68rem;padding:0.45rem 0.8rem;" onclick="copyGroup('VALID')">Copy valid</button>
    <button type="button" class="btn btn-ghost" style="font-size:0.68rem;padding:0.45rem 0.8rem;" onclick="copyGroup('INVALID')">Copy invalid</button>
    <button type="button" class="btn btn-ghost" style="font-size:0.68rem;padding:0.45rem 0.8rem;" onclick="copyGroup('UNKNOWN')">Copy unknown</button>
    <button type="button" class="btn btn-ghost" style="font-size:0.68rem;padding:0.45rem 0.8rem;" onclick="copySelected()">Copy selected</button>
</div>

<div class="card" style="margin-bottom:1rem;display:flex;flex-wrap:wrap;align-items:flex-end;gap:0.75rem;">
    <div style="flex:1;min-width:180px;">
        <label class="form-label">Status</label>
        <select id="filter-status" class="form-input" style="padding:0.45rem 0.65rem;font-size:0.72rem;">
            <option value="">All statuses</option>
            @foreach($statuses as $s)
                <option value="{{ $s }}">{{ $s }}</option>
            @endforeach
        </select>
    </div>
    <div style="flex:1;min-width:200px;">
        <label class="form-label">Search email or domain</label>
        <input id="filter-search" type="text" class="form-input" style="padding:0.45rem 0.65rem;font-size:0.72rem;" placeholder="name@company.com">
    </div>
    <button type="button" class="btn btn-ghost" style="font-size:0.68rem;padding:0.45rem 0.8rem;" onclick="loadResults(1)">Apply</button>
</div>

<div class="card" style="padding:0;">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th><input type="checkbox" id="select-all" onchange="toggleAll(this.checked)"></th>
                    <th>Email address</th><th>Status</th><th>Domain</th><th>MX status</th>
                    <th>Disposable</th><th>Role-based</th><th>Catch-all</th>
                    <th>Duration</th><th>Verified date</th>
                </tr>
            </thead>
            <tbody id="results-body">
                <tr><td colspan="10" style="color:var(--muted);padding:2rem;text-align:center;">Loading results…</td></tr>
            </tbody>
        </table>
    </div>
</div>
<div style="display:flex;align-items:center;justify-content:space-between;margin-top:1rem;font-size:0.68rem;color:var(--muted);">
    <span id="pagination-info"></span>
    <div style="display:flex;gap:0.5rem;">
        <button type="button" class="btn btn-ghost" style="font-size:0.68rem;padding:0.4rem 0.8rem;" id="prev-page" onclick="loadResults(currentPage - 1)">Previous</button>
        <button type="button" class="btn btn-ghost" style="font-size:0.68rem;padding:0.4rem 0.8rem;" id="next-page" onclick="loadResults(currentPage + 1)">Next</button>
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
    const cls = ['VALID','DISPOSABLE','ROLE_BASED'].includes(status) ? 'badge-green'
        : status === 'INVALID' ? 'badge-red'
        : ['UNKNOWN','BLOCKED','TIMEOUT','ERROR'].includes(status) ? 'badge-yellow' : 'badge-blue';
    return `<span class="badge ${cls}">${esc(status)}</span>`;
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
        body.innerHTML = '<tr><td colspan="10" style="color:var(--muted);padding:2rem;text-align:center;">No results match this filter.</td></tr>';
    } else {
        body.innerHTML = data.results.map(r => {
            const mx = r.mx_records && r.mx_records.length ? 'HAS_MX' : (r.verified_at ? 'NO_MX' : 'PENDING');
            return `<tr>
                <td><input type="checkbox" class="row-check" value="${esc(r.email)}"></td>
                <td>${esc(r.email)}</td>
                <td>${r.verified_at ? badge(r.status) : '<span class="badge badge-gray">PENDING</span>'}</td>
                <td>${esc(r.domain)}</td>
                <td>${mx}${r.is_catch_all ? ' · catch-all' : ''}</td>
                <td>${r.is_disposable ? 'Yes' : 'No'}</td>
                <td>${r.is_role_based ? 'Yes' : 'No'}</td>
                <td>${r.is_catch_all ? 'Yes' : 'No'}</td>
                <td>${r.verification_duration_ms != null ? esc(r.verification_duration_ms) + ' ms' : '—'}</td>
                <td style="color:var(--muted);">${r.verified_at ? esc(r.verified_at) : '—'}</td>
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
