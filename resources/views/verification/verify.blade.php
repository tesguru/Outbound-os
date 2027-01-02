@extends('layouts.app')

@section('title', 'Verify Emails')
@section('subtitle', 'Check email lists in the background — no emails are sent')

@section('topbar-actions')
    <a href="{{ route('verification.batches') }}" class="btn btn-ghost">View Batches</a>
@endsection

@section('content')
<div style="max-width:900px;">
    <form method="POST" action="{{ route('verification.store') }}" class="card">
        @csrf

        <div class="form-group">
            <label for="batch-name" class="form-label">Batch name <span style="text-transform:none;letter-spacing:0;color:var(--muted);">(optional)</span></label>
            <input id="batch-name" name="name" type="text" value="{{ old('name') }}" class="form-input" placeholder="e.g. Financial Advisors - Dec">
        </div>

        <div class="form-group">
            <label for="emails" class="form-label">Email addresses</label>
            <textarea id="emails" name="emails" rows="12" class="form-input" style="font-size:0.78rem;line-height:1.7;" placeholder="Paste email addresses here, one per line or separated by commas...">{{ old('emails') }}</textarea>
            @error('emails')
                <div style="color:var(--red);font-size:0.68rem;margin-top:0.4rem;">{{ $message }}</div>
            @enderror
        </div>

        <div style="display:flex;flex-wrap:wrap;gap:1.25rem;font-size:0.68rem;color:var(--muted);margin-bottom:1rem;" id="stats">
            <span>Detected: <strong id="stat-detected" style="color:var(--text);">0</strong></span>
            <span>Duplicates removed: <strong id="stat-duplicates" style="color:var(--text);">0</strong></span>
            <span>Invalid formats: <strong id="stat-invalid" style="color:var(--text);">0</strong></span>
            <span>Unique valid: <strong id="stat-unique" style="color:var(--accent);">0</strong></span>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;padding-top:1rem;border-top:1px solid var(--border);">
            <span style="font-size:0.65rem;color:var(--muted);">Runs in the background via queue jobs. Max 5,000 emails per batch.</span>
            <button type="submit" class="btn btn-primary">Verify Emails</button>
        </div>
    </form>

    @if($recentBatches->isNotEmpty())
        <div class="card" style="margin-top:1.5rem;">
            <div class="card-header">
                <div>
                    <div class="card-title">Recent Batches</div>
                    <div class="card-sub">Your latest verification runs</div>
                </div>
                <a href="{{ route('verification.batches') }}" class="btn btn-ghost">View All</a>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Batch</th><th>Emails</th><th>Processed</th><th>Status</th><th>Created</th></tr></thead>
                    <tbody>
                        @foreach($recentBatches as $b)
                            <tr>
                                <td><a href="{{ route('verification.batches.show', $b->id) }}" style="color:var(--accent);">{{ $b->name }}</a></td>
                                <td>{{ $b->total_emails }}</td>
                                <td>{{ $b->processed_emails }}</td>
                                <td><span class="badge badge-green">{{ $b->status }}</span></td>
                                <td style="color:var(--muted);">{{ $b->created_at->format('M j, Y g:i A') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

@push('scripts')
<script>
(function () {
    const box = document.getElementById('emails');
    function isValid(v) {
        const d = v.split('@')[1] || '';
        return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) && /^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i.test(d);
    }
    function update() {
        const collapsed = (box.value || '').trim().replace(/[^\s,;]+?\s*<([^<>\s]+@[^<>\s]+)>/g, '$1');
        const tokens = collapsed.split(/[\s,;]+/).filter(Boolean);
        const valid = [];
        let invalid = 0;
        for (const t of tokens) {
            let c = t.replace(/^[<(\["']+|[>.,;:!?|/\]\\)"']+$/g, '');
            const m = t.match(/<([^<>]+@[^<>]+)>/);
            if (m) c = m[1];
            if (isValid(c)) valid.push(c.toLowerCase()); else invalid++;
        }
        const unique = new Set(valid);
        document.getElementById('stat-detected').textContent = tokens.length;
        document.getElementById('stat-duplicates').textContent = valid.length - unique.size;
        document.getElementById('stat-invalid').textContent = invalid;
        document.getElementById('stat-unique').textContent = unique.size;
    }
    box.addEventListener('input', update);
    update();
})();
</script>
@endpush
@endsection
