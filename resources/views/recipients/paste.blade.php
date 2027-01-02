@extends('layouts.app')

@section('title', 'Add Recipients')
@section('subtitle', 'Paste emails for — ' . $campaign->name)

@section('topbar-actions')
    <a href="{{ route('campaigns.show', $campaign->id) }}" class="btn btn-ghost">← Back</a>
@endsection

@section('content')

<div style="max-width:700px;">

    {{-- Campaign Info Bar --}}
    <div style="display:flex;align-items:center;gap:1rem;padding:0.875rem 1.25rem;background:var(--surface);border:1px solid var(--border);border-radius:10px;margin-bottom:1.5rem;">
        <div style="width:36px;height:36px;border-radius:8px;background:var(--accent-dim);border:1px solid rgba(74,222,128,0.2);display:flex;align-items:center;justify-content:center;font-size:1rem;">
            {{ $campaign->template_type === 'personal' ? '👤' : '🏢' }}
        </div>
        <div style="flex:1;">
            <div style="font-family:'Syne',sans-serif;font-weight:700;font-size:0.85rem;">{{ $campaign->name }}</div>
            <div style="font-size:0.65rem;color:var(--muted);">Campaign · {{ $campaign->gmailAccounts->count() }} Gmail account(s)</div>
        </div>
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            @foreach($campaign->gmailAccounts as $account)
            <div style="padding:0.25rem 0.65rem;background:var(--bg);border:1px solid var(--border);border-radius:20px;font-size:0.62rem;color:var(--muted);">
                {{ $account->email }} <span style="color:var(--accent);">{{ $account->pivot->recipient_limit }} limit</span>
            </div>
            @endforeach
        </div>
    </div>

    <form action="{{ route('campaigns.recipients.analyse', $campaign->id) }}" method="POST">
        @csrf

        <div class="card" style="margin-bottom:1rem;">
            <div class="card-title" style="margin-bottom:0.3rem;">Paste Recipients</div>
            <div class="card-sub" style="margin-bottom:1.5rem;">
                Paste emails separated by newline, comma, or semicolon. Duplicates and invalid emails are removed automatically. To prevent spam, each Gmail account can handle up to <strong style="color:var(--accent);">25 recipients per campaign</strong>. The system will auto-split across your connected accounts.
            </div>

            <div class="form-group">
                <label class="form-label">Email Addresses</label>
                <textarea
                    name="emails"
                    class="form-input"
                    rows="14"
                    placeholder="john@acme.com&#10;sarah@techco.com&#10;mike@startup.io&#10;lisa@agency.com&#10;..."
                    required
                    style="resize:vertical;line-height:1.8;font-size:0.8rem;"
                >{{ old('emails') }}</textarea>
                @error('emails')
                    <div style="color:var(--red);font-size:0.65rem;margin-top:0.3rem;">{{ $message }}</div>
                @enderror
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;margin-top:0.75rem;padding:0.75rem 1rem;background:var(--bg);border:1px solid var(--border);border-radius:8px;">
                <div style="font-size:0.68rem;color:var(--muted);">
                    Emails detected: <span id="emailCount" style="color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">0</span>
                    <span style="margin-left:0.5rem;color:var(--muted);">· Max for this campaign: <span id="maxAllowed" style="color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">{{ $campaign->gmailAccounts->sum(fn($a) => min((int)$a->pivot->recipient_limit, 25)) }}</span></span>
                </div>
            </div>

            <div id="capacityResult" style="display:none;margin-top:0.6rem;padding:0.6rem 0.875rem;border-radius:8px;font-size:0.68rem;"></div>

            <div style="margin-top:1rem;padding:0.875rem 1rem;background:var(--accent-dim);border:1px solid rgba(74,222,128,0.15);border-radius:8px;">
                <div style="font-size:0.72rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:600;margin-bottom:0.5rem;">What happens next:</div>
                <div style="display:flex;flex-direction:column;gap:0.3rem;">
                    <div style="font-size:0.68rem;color:var(--muted);">1. Invalid emails removed automatically</div>
                    <div style="font-size:0.68rem;color:var(--muted);">2. Duplicates removed automatically</div>
                    <div style="font-size:0.68rem;color:var(--muted);">3. Company names extracted from email domains</div>
                    <div style="font-size:0.68rem;color:var(--muted);">4. You review and confirm before saving</div>
                </div>
            </div>
        </div>

        <div style="display:flex;gap:0.75rem;justify-content:flex-end;">
            <a href="{{ route('campaigns.show', $campaign->id) }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Analyse Recipients →</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    const textarea   = document.querySelector('textarea[name="emails"]');
    const counter    = document.getElementById('emailCount');
    const emailRegex = /[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/g;

    const maxAllowed = {{ $campaign->gmailAccounts->sum(fn($a) => min((int)$a->pivot->recipient_limit, 25)) }};
    const capacityResult = document.getElementById('capacityResult');
    const submitBtn = document.querySelector('button[type="submit"].btn-primary');

    function renderCapacity() {
        const detected = countEmails();
        const remaining = Math.max(0, maxAllowed - detected);
        if (detected > maxAllowed) {
            const needed = detected - maxAllowed;
            const accountsNeeded = Math.ceil(needed / 25);
            capacityResult.style.display = 'block';
            capacityResult.style.background = 'rgba(239,68,68,0.08)';
            capacityResult.style.border = '1px solid rgba(239,68,68,0.2)';
            capacityResult.style.color = 'var(--red)';
            capacityResult.textContent = `⚠️ ${detected} leads detected, but campaign capacity is ${maxAllowed}. Connect at least ${accountsNeeded} more Gmail account(s) (max 25 each) or reduce leads before continuing.`;
            if (submitBtn) submitBtn.disabled = true;
        } else {
            capacityResult.style.display = 'block';
            capacityResult.style.background = 'var(--accent-dim)';
            capacityResult.style.border = '1px solid rgba(74,222,128,0.2)';
            capacityResult.style.color = 'var(--accent)';
            capacityResult.textContent = detected > 0
                ? `✅ ${detected} leads fit. Remaining capacity: ${remaining}. They will be auto-split across connected Gmail accounts.`
                : `ℹ️ Campaign capacity: ${maxAllowed} leads total (max 25 per Gmail account).`;
            if (submitBtn) submitBtn.disabled = false;
        }
        return detected;
    }

    function countEmails() {
        const matches = textarea.value.match(emailRegex);
        counter.textContent = matches ? matches.length : 0;
        return matches ? matches.length : 0;
    }

    textarea.addEventListener('input', renderCapacity);
    renderCapacity();
</script>
@endpush
@endsection
