@extends('layouts.verification')

@section('title', 'Verify Emails')

@section('content')
<div class="max-w-4xl mx-auto">
    <h1 class="text-2xl font-semibold tracking-tight">Verify Emails</h1>
    <p class="text-sm text-gray-500 mt-1 mb-6">Paste business email addresses to check syntax, MX records, disposable/role accounts, catch-all domains and SMTP mailbox reachability. No emails are sent.</p>

    <form method="POST" action="{{ route('verification.store') }}" class="rd-card p-5 sm:p-6">
        @csrf

        <label for="batch-name" class="block text-xs font-semibold text-gray-600 uppercase tracking-wide mb-1.5">Batch name <span class="font-normal normal-case text-gray-400">(optional)</span></label>
        <input id="batch-name" name="name" type="text" value="{{ old('name') }}" class="rd-input mb-5" placeholder="e.g. Financial Advisors - Dec">

        <label for="emails" class="block text-xs font-semibold text-gray-600 uppercase tracking-wide mb-1.5">Email addresses</label>
        <textarea id="emails" name="emails" rows="12" class="rd-input font-mono text-xs leading-6" placeholder="Paste email addresses here, one per line or separated by commas...">{{ old('emails') }}</textarea>

        @error('emails')
            <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
        @enderror

        <div class="flex flex-wrap gap-6 mt-4 text-xs text-gray-600" id="stats">
            <span>Detected: <strong id="stat-detected" class="text-gray-900">0</strong></span>
            <span>Duplicates removed: <strong id="stat-duplicates" class="text-gray-900">0</strong></span>
            <span>Invalid email formats: <strong id="stat-invalid" class="text-gray-900">0</strong></span>
            <span>Unique valid: <strong id="stat-unique" class="text-gray-900">0</strong></span>
        </div>

        <div class="flex items-center justify-between gap-3 mt-6 pt-4 border-t border-gray-100">
            <span class="text-xs text-gray-400">Verification runs in the background via queue jobs.</span>
            <button type="submit" class="rd-btn rd-btn-primary">Verify Emails</button>
        </div>
    </form>

    @if($recentBatches->isNotEmpty())
        <div class="mt-8">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-semibold">Recent batches</h2>
                <a href="{{ route('verification.batches') }}" class="text-xs text-gray-500 hover:text-gray-900">View all →</a>
            </div>
            <div class="rd-card overflow-x-auto">
                <table class="rd-table">
                    <thead><tr><th>Batch</th><th>Emails</th><th>Processed</th><th>Status</th><th>Created</th></tr></thead>
                    <tbody>
                        @foreach($recentBatches as $b)
                            <tr>
                                <td><a href="{{ route('verification.batches.show', $b->id) }}" class="underline">{{ $b->name }}</a></td>
                                <td>{{ $b->total_emails }}</td>
                                <td>{{ $b->processed_emails }}</td>
                                <td><span class="rd-badge">{{ $b->status }}</span></td>
                                <td class="text-gray-500">{{ $b->created_at->format('M j, Y g:i A') }}</td>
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
