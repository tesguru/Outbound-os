@extends('layouts.app')

@section('title', 'Create Campaign')
@section('subtitle', 'Set up a new outbound campaign')

@section('topbar-actions')
    <a href="{{ route('campaigns.index') }}" class="btn btn-ghost">← Back</a>
@endsection

@section('content')

<div style="max-width:760px;">
<form action="{{ route('campaigns.store') }}" method="POST" id="campaignForm">
@csrf

{{-- STEP 1: Leads + Accounts --}}
<div class="card" id="step1" style="margin-bottom:1rem;">
    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.35rem;">
        <span style="width:22px;height:22px;border-radius:50%;background:var(--accent);color:#000;font-size:0.68rem;font-family:'Syne',sans-serif;font-weight:700;display:inline-flex;align-items:center;justify-content:center;">1</span>
        <div class="card-title" style="margin:0;">Paste Leads & Check Capacity</div>
    </div>
    <div class="card-sub" style="margin-bottom:1.25rem;">Paste your leads first. We'll remove duplicates and confirm your selected Gmail accounts can handle them (max 25 per account).</div>

    <div class="form-group">
        <label class="form-label">Email Leads</label>
        <textarea name="emails" id="emailsInput" class="form-input" rows="12" placeholder="john@acme.com&#10;sarah@techco.com&#10;mike@startup.io" required style="resize:vertical;line-height:1.8;font-size:0.8rem;">{{ old('emails') }}</textarea>
        @error('emails')
            <div style="color:var(--red);font-size:0.65rem;margin-top:0.3rem;">{{ $message }}</div>
        @enderror
    </div>

    <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:1rem;padding:0.75rem 1rem;background:var(--bg);border:1px solid var(--border);border-radius:8px;font-size:0.68rem;color:var(--muted);">
        <div>Detected: <strong id="leadCount" style="color:var(--accent);">0</strong></div>
        <div>Unique: <strong id="uniqueCount" style="color:var(--accent);">0</strong></div>
        <div>Duplicates removed: <strong id="dupCount" style="color:var(--text);">0</strong></div>
        <div>Selected capacity: <strong id="capTotal" style="color:var(--accent);">0</strong></div>
    </div>

    <div id="capacityWarning" style="display:none;margin-bottom:1rem;padding:0.75rem 1rem;border-radius:8px;font-size:0.68rem;"></div>

    <div style="margin-bottom:0.75rem;">
        <div style="font-size:0.72rem;font-family:'Syne',sans-serif;font-weight:700;margin-bottom:0.25rem;">Select Gmail Accounts</div>
        <div style="font-size:0.65rem;color:var(--muted);">Only selected accounts count toward capacity. Max 50 recipients per account.</div>
    </div>

    @if($gmailAccounts->isEmpty())
        <div style="padding:1rem;background:var(--yellow-dim);border:1px solid rgba(250,204,21,0.2);border-radius:8px;font-size:0.75rem;color:var(--yellow);">
            ⚠️ No active Gmail accounts. <a href="{{ route('google.add-account') }}" style="color:var(--accent);">Connect one first →</a>
        </div>
    @else
        <div style="display:flex;flex-direction:column;gap:0.75rem;">
            @foreach($gmailAccounts as $account)
            <div style="display:flex;align-items:center;gap:1rem;padding:0.875rem 1rem;background:var(--bg);border:1px solid var(--border);border-radius:10px;">
                <input type="checkbox" name="gmail_accounts[]" value="{{ $account->id }}" id="account_{{ $account->id }}" class="account-checkbox" style="width:16px;height:16px;accent-color:var(--accent);cursor:pointer;">
                <label for="account_{{ $account->id }}" style="display:flex;align-items:center;gap:0.65rem;flex:1;cursor:pointer;">
                    @if($account->avatar)
                        <img src="{{ $account->avatar }}" style="width:28px;height:28px;border-radius:50%;border:1px solid var(--border-hover);">
                    @else
                        <div style="width:28px;height:28px;border-radius:50%;background:var(--accent-dim);display:flex;align-items:center;justify-content:center;font-size:0.7rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">
                            {{ strtoupper(substr($account->email, 0, 1)) }}
                        </div>
                    @endif
                    <div>
                        <div style="font-size:0.78rem;font-family:'Syne',sans-serif;font-weight:600;">{{ $account->name }}</div>
                        <div style="font-size:0.65rem;color:var(--muted);">{{ $account->email }}</div>
                    </div>
                </label>
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <span style="font-size:0.65rem;color:var(--muted);">Capacity (max 25):</span>
                    <input type="number" name="recipient_limits[]" value="{{ min((int) $account->daily_limit, 25) }}" min="1" max="25" class="form-input recipient-limit-input" data-account-id="{{ $account->id }}" style="width:80px;padding:0.4rem 0.5rem;font-size:0.75rem;">
                </div>
            </div>
            @endforeach
        </div>
        @error('gmail_accounts')
            <div style="color:var(--red);font-size:0.65rem;margin-top:0.5rem;">{{ $message }}</div>
        @enderror
    @endif

    <div style="display:flex;justify-content:flex-end;margin-top:1.25rem;">
        <button type="button" class="btn btn-primary" id="toStep2Btn" onclick="goToStep2()">Next: Campaign Details →</button>
    </div>
</div>

{{-- STEP 2: Campaign Details --}}
<div class="card" id="step2" style="margin-bottom:1rem;display:none;">
    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.35rem;">
        <span style="width:22px;height:22px;border-radius:50%;background:var(--accent);color:#000;font-size:0.68rem;font-family:'Syne',sans-serif;font-weight:700;display:inline-flex;align-items:center;justify-content:center;">2</span>
        <div class="card-title" style="margin:0;">Campaign Details</div>
    </div>
    <div class="card-sub" style="margin-bottom:1.25rem;">Name your campaign and set the domain/offer text.</div>

    <div class="form-group">
        <label class="form-label">Campaign Name</label>
        <input type="text" name="name" id="campaignName" class="form-input" placeholder="e.g. SaaS Outreach Q2" value="{{ old('name') }}" required>
        @error('name')
            <div style="color:var(--red);font-size:0.65rem;margin-top:0.3rem;">{{ $message }}</div>
        @enderror
    </div>

    <div class="form-group">
        <label class="form-label">Domain / Offer Text</label>
        <div style="position:relative;">
            <input type="text" name="domain" id="campaignDomain" class="form-input" placeholder="e.g. Acme.com, MyBrand, or any text" value="{{ old('domain') }}" required style="padding-left:2.5rem;">
            <span style="position:absolute;left:0.875rem;top:50%;transform:translateY(-50%);font-size:0.75rem;color:var(--muted);">🌐</span>
        </div>
        <div style="font-size:0.62rem;color:var(--muted);margin-top:0.3rem;">
            Saved exactly as you type it (case preserved). Replaces @{{domain}} in templates. Not auto-linked.
        </div>
        @error('domain')
            <div style="color:var(--red);font-size:0.65rem;margin-top:0.3rem;">{{ $message }}</div>
        @enderror
    </div>

    <div style="padding:0.875rem 1rem;background:var(--accent-dim);border:1px solid rgba(74,222,128,0.15);border-radius:8px;margin-bottom:1.5rem;">
        <div style="font-size:0.72rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:600;margin-bottom:0.4rem;">Ready to create</div>
        <div style="font-size:0.68rem;color:var(--muted);">We'll create the campaign, remove duplicates, check account capacity, and move you to recipient review/splitting.</div>
    </div>

    <div style="display:flex;gap:0.75rem;justify-content:space-between;">
        <button type="button" class="btn btn-ghost" onclick="goToStep1()">← Back to Leads</button>
        <div style="display:flex;gap:0.75rem;">
            <a href="{{ route('campaigns.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary" id="submitBtn">Create Campaign & Review Recipients →</button>
        </div>
    </div>
</div>

</form>
</div>

@endsection

@push('scripts')
<script>
    const emailRegex = /[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/g;
    const emailsInput = document.getElementById('emailsInput');
    const leadCount = document.getElementById('leadCount');
    const uniqueCount = document.getElementById('uniqueCount');
    const dupCount = document.getElementById('dupCount');
    const capTotal = document.getElementById('capTotal');
    const capWarn = document.getElementById('capacityWarning');
    const toStep2Btn = document.getElementById('toStep2Btn');
    const submitBtn = document.getElementById('submitBtn');

    const accountCheckboxes = () => Array.from(document.querySelectorAll('.account-checkbox'));
    const limitInputs = () => Array.from(document.querySelectorAll('.recipient-limit-input'));

    function getUniqueEmails() {
        const matches = (emailsInput.value.match(emailRegex) || []).map(e => e.trim().toLowerCase());
        const unique = [...new Set(matches)];
        return { total: matches.length, unique, duplicates: Math.max(0, matches.length - unique.length) };
    }

    function getCapacity() {
        const selected = accountCheckboxes().filter(cb => cb.checked);
        let total = 0;
        selected.forEach(cb => {
            const input = document.querySelector(`.recipient-limit-input[data-account-id="${cb.value}"]`);
            const val = Math.min(25, Math.max(1, parseInt(input?.value || '0', 10) || 0));
            if (input) input.value = val;
            total += val;
        });
        return { selectedCount: selected.length, total };
    }

    function renderState() {
        const { total, unique, duplicates } = getUniqueEmails();
        const { selectedCount, total: capacity } = getCapacity();

        leadCount.textContent = total;
        uniqueCount.textContent = unique.length;
        dupCount.textContent = duplicates;
        capTotal.textContent = capacity;

        let ok = true;
        let message = '';
        let color = 'var(--yellow)';
        let bg = 'rgba(250,204,21,0.08)';
        let border = 'rgba(250,204,21,0.2)';

        if (unique.length === 0) {
            ok = false;
            message = 'Paste at least one valid email lead to continue.';
        } else if (selectedCount === 0) {
            ok = false;
            message = 'Select at least one Gmail account.';
        } else if (unique.length > capacity) {
            ok = false;
            const needed = unique.length - capacity;
            const accountsNeeded = Math.ceil(needed / 25);
            color = 'var(--red)';
            bg = 'rgba(239,68,68,0.08)';
            border = 'rgba(239,68,68,0.2)';
            message = `⚠️ ${unique.length} unique leads need ${needed} more slot(s). Selected capacity is ${capacity}. Connect/select at least ${accountsNeeded} more Gmail account(s) (max 25 each).`;
        } else {
            color = 'var(--accent)';
            bg = 'var(--accent-dim)';
            border = 'rgba(74,222,128,0.2)';
            message = `✅ ${unique.length} unique leads fit within ${capacity} available slot(s). Duplicates will be removed on submit.`;
        }

        capWarn.style.display = 'block';
        capWarn.style.color = color;
        capWarn.style.background = bg;
        capWarn.style.border = `1px solid ${border}`;
        capWarn.textContent = message;

        toStep2Btn.disabled = !ok;
        submitBtn.disabled = !ok;
        return ok;
    }

    function goToStep2() {
        if (!renderState()) return;
        document.getElementById('step1').style.display = 'none';
        document.getElementById('step2').style.display = 'block';
        document.getElementById('campaignName').focus();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function goToStep1() {
        document.getElementById('step2').style.display = 'none';
        document.getElementById('step1').style.display = 'block';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    emailsInput.addEventListener('input', renderState);
    accountCheckboxes().forEach(cb => cb.addEventListener('change', renderState));
    limitInputs().forEach(i => i.addEventListener('input', renderState));
    document.getElementById('campaignForm').addEventListener('submit', function (e) {
        if (!renderState()) {
            e.preventDefault();
            goToStep1();
        }
    });
    renderState();
</script>
@endpush