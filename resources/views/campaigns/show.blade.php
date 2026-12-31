@extends('layouts.app')

@section('title', $campaign->name)
@section('subtitle', ucfirst($campaign->status) . ' campaign · ' . $campaign->recipients()->count() . ' recipients')

@section('topbar-actions')
    <a href="{{ route('campaigns.index') }}" class="btn btn-ghost">← Back</a>
    <a href="{{ route('campaigns.recipients.paste', $campaign->id) }}" class="btn btn-ghost">+ Add Recipients</a>


    @if($statusCounts['pending'] > 0)
    <button class="btn btn-primary" onclick="createDrafts()">
        ⚡ Create {{ $statusCounts['pending'] }} Drafts
    </button>
    @endif

    @if(($statusCounts['sent'] + $statusCounts['draft_created']) > 0)
    <button class="btn btn-ghost" onclick="document.getElementById('followupModal').classList.add('open')">
        🔁 Create Follow-ups
    </button>
    @endif

    <form action="{{ route('campaigns.destroy', $campaign->id) }}" method="POST" style="display:inline;" onsubmit="return confirm('Delete this campaign and its Gmail drafts created by this campaign? Sent emails already in Gmail will not be deleted.')">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">Delete Campaign</button>
    </form>
@endsection

@section('content')

{{-- Loading Overlay --}}
{{-- Loading Overlay --}}
<div id="loadingOverlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.85);z-index:999;align-items:center;justify-content:center;flex-direction:column;gap:1.5rem;">
    <div style="text-align:center;width:340px;">
        <div style="width:56px;height:56px;border:3px solid var(--border);border-top-color:var(--accent);border-radius:50%;animation:spin 0.8s linear infinite;margin:0 auto 1.5rem;"></div>
        <div id="loadingTitle" style="font-family:'Syne',sans-serif;font-weight:700;font-size:1.1rem;color:var(--text);margin-bottom:0.75rem;"></div>

        {{-- Progress bar --}}
        <div style="height:6px;background:var(--border);border-radius:3px;overflow:hidden;margin-bottom:0.6rem;">
            <div id="loadingBar" style="height:100%;width:0%;background:var(--accent);border-radius:3px;transition:width 0.3s ease;"></div>
        </div>
        <div id="loadingPct" style="font-size:0.65rem;color:var(--accent);margin-bottom:0.75rem;">0%</div>

        <div id="loadingSubtitle" style="font-size:0.75rem;color:var(--muted);"></div>

        <div id="loadingTimer" style="margin-top:1rem;font-size:0.68rem;color:var(--muted);display:none;">
            ⏱ Large batch — this can take a while. It's safe to leave this tab open in the background; progress is saved, so if it's interrupted you can just click the button again to resume.
        </div>
    </div>
</div>

{{-- Result Toast --}}
<div id="resultToast" style="display:none;position:fixed;bottom:2rem;right:2rem;z-index:1000;padding:1.25rem 1.5rem;background:var(--surface);border:1px solid var(--border-hover);border-radius:12px;max-width:420px;box-shadow:0 8px 32px rgba(0,0,0,0.5);animation:fadeUp 0.3s ease both;">
    <div id="toastMessage" style="font-size:0.8rem;line-height:1.5;margin-bottom:0.875rem;"></div>
    <button onclick="reloadPage()" style="width:100%;padding:0.6rem;background:var(--accent);border:none;border-radius:8px;color:#000;font-family:'Syne',sans-serif;font-weight:700;font-size:0.78rem;cursor:pointer;letter-spacing:0.01em;">
        OK — Reload Page →
    </button>
</div>

{{-- Status Overview --}}
<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:1rem;margin-bottom:1.5rem;">
    @foreach([
        ['label'=>'Pending',       'key'=>'pending',       'color'=>'var(--muted)'],
        ['label'=>'Draft Created', 'key'=>'draft_created', 'color'=>'var(--blue)'],
        ['label'=>'Sent',          'key'=>'sent',          'color'=>'var(--yellow)'],
        ['label'=>'Replied',       'key'=>'replied',       'color'=>'var(--accent)'],
    ] as $s)
    <div style="background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:1.25rem;text-align:center;">
        <div style="font-family:'Syne',sans-serif;font-weight:800;font-size:1.8rem;color:{{ $s['color'] }};">{{ $statusCounts[$s['key']] }}</div>
        <div style="font-size:0.62rem;color:var(--muted);letter-spacing:0.08em;text-transform:uppercase;margin-top:0.3rem;">{{ $s['label'] }}</div>
    </div>
    @endforeach
</div>

{{-- Campaign Info + Gmail Accounts --}}
<div class="grid-2" style="gap:1rem;margin-bottom:1.5rem;">

    {{-- Campaign Info --}}
    <div class="card">
        <div class="card-header">
            <div>
                <div class="card-title">Campaign Info</div>
                <div class="card-sub">Templates and settings</div>
            </div>
        </div>
        <div style="display:flex;flex-direction:column;">

            <div style="display:flex;justify-content:space-between;align-items:center;padding:0.65rem 0;border-bottom:1px solid var(--border);">
                <span style="font-size:0.65rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;">🌐 Domain / Offer</span>
                <span style="font-size:0.75rem;color:var(--text);">{{ $campaign->domain ?? '—' }}</span>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;padding:0.65rem 0;border-bottom:1px solid var(--border);">
                <span style="font-size:0.65rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;">🏢 Company Initial</span>
                <span style="font-size:0.75rem;">{{ $campaign->companyInitialTemplate?->name ?? '—' }}</span>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;padding:0.65rem 0;">
                <span style="font-size:0.65rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.08em;">🏢 Follow-ups</span>
                <span style="font-size:0.75rem;color:var(--yellow);">Auto from saved company follow-up templates</span>
            </div>

        </div>
    </div>

    {{-- Gmail Accounts --}}
    <div class="card">
        <div class="card-header">
            <div>
                <div class="card-title">Gmail Accounts</div>
                <div class="card-sub">Sending accounts for this campaign</div>
            </div>
        </div>
        @foreach($campaign->gmailAccounts as $account)
        @php $accountRecipients = $account->recipients->where('campaign_id', $campaign->id); @endphp
        <div style="padding:0.75rem 0;border-bottom:1px solid var(--border);">
            <div style="display:flex;align-items:center;gap:0.65rem;margin-bottom:0.5rem;">
                @if($account->avatar)
                    <img src="{{ $account->avatar }}" style="width:28px;height:28px;border-radius:50%;border:1px solid var(--border-hover);">
                @else
                    <div style="width:28px;height:28px;border-radius:50%;background:var(--accent-dim);border:1px solid rgba(74,222,128,0.2);display:flex;align-items:center;justify-content:center;font-size:0.7rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">
                        {{ strtoupper(substr($account->email, 0, 1)) }}
                    </div>
                @endif
                <div style="flex:1;min-width:0;">
                    <div style="font-size:0.75rem;font-family:'Syne',sans-serif;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $account->email }}</div>
                    <div style="font-size:0.62rem;color:var(--muted);">{{ $accountRecipients->count() }} / {{ $account->pivot->recipient_limit }} recipients</div>
                </div>
            </div>
            @php $pct = $account->pivot->recipient_limit > 0 ? min(100, ($accountRecipients->count() / $account->pivot->recipient_limit) * 100) : 0; @endphp
            <div style="height:3px;background:var(--border);border-radius:2px;overflow:hidden;">
                <div style="height:100%;width:{{ $pct }}%;background:var(--accent);border-radius:2px;"></div>
            </div>
        </div>
        @endforeach
    </div>

</div>

{{-- Recipients by Account --}}
@foreach($campaign->gmailAccounts as $account)
@php $accountRecipients = $account->recipients->where('campaign_id', $campaign->id); @endphp
@if($accountRecipients->count())
<div class="card" style="margin-bottom:1rem;">
    <div class="card-header">
        <div style="display:flex;align-items:center;gap:0.65rem;">
            @if($account->avatar)
                <img src="{{ $account->avatar }}" style="width:28px;height:28px;border-radius:50%;border:1px solid var(--border-hover);">
            @else
                <div style="width:28px;height:28px;border-radius:50%;background:var(--accent-dim);display:flex;align-items:center;justify-content:center;font-size:0.7rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">
                    {{ strtoupper(substr($account->email, 0, 1)) }}
                </div>
            @endif
            <div>
                <div class="card-title">{{ $account->email }}</div>
                <div class="card-sub">{{ $accountRecipients->count() }} recipients assigned</div>
            </div>
        </div>
        <button class="btn btn-ghost" style="padding:0.4rem 0.75rem;font-size:0.68rem;" onclick="toggleTable('table_{{ $account->id }}')">Toggle ↕</button>
    </div>

    <div id="table_{{ $account->id }}">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Name Used</th>
                        <th>Follow-ups Done</th>
                        <th>Status</th>
                        <th>Thread</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($accountRecipients as $recipient)
                    <tr>
                        <td style="font-size:0.75rem;">{{ $recipient->email }}</td>
                        <td>
                            <span style="font-size:0.72rem;">{{ $recipient->company_name ?: $recipient->first_name }}</span>
                            <span class="badge badge-yellow" style="margin-left:0.3rem;">🏢 company</span>
                        </td>

                        <td>
                            @php $followupCount = $recipient->followups()->count(); @endphp
                            @if($followupCount > 0)
                                <span style="font-size:0.72rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">{{ $followupCount }}</span>
                                <span style="font-size:0.65rem;color:var(--muted);"> follow-up{{ $followupCount > 1 ? 's' : '' }}</span>
                            @else
                                <span style="font-size:0.65rem;color:var(--muted);">—</span>
                            @endif
                        </td>

                        <td>
                            @php
                                $statusMap = [
                                    'pending'       => ['badge-gray',   'Pending'],
                                    'draft_created' => ['badge-blue',   'Draft Created'],
                                    'sent'          => ['badge-yellow', 'Sent'],
                                    'replied'       => ['badge-green',  'Replied'],
                                ];
                                $s = $statusMap[$recipient->status] ?? ['badge-gray', $recipient->status];
                            @endphp
                            <span class="badge {{ $s[0] }}">{{ $s[1] }}</span>
                        </td>

                        <td style="font-size:0.65rem;color:var(--muted);">
                            {{ $recipient->thread_id ? substr($recipient->thread_id, 0, 12).'...' : '—' }}
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif
@endforeach

@if($campaign->recipients()->count() === 0)
<div class="card">
    <div class="empty">
        <div class="empty-icon">📋</div>
        <h3>No recipients yet</h3>
        <p>Paste your recipient emails to get started</p>
        <br>
        <a href="{{ route('campaigns.recipients.paste', $campaign->id) }}" class="btn btn-primary">+ Add Recipients</a>
    </div>
</div>
@endif



{{-- Follow-up Modal --}}
<div class="modal-overlay" id="followupModal">
    <div class="modal">
        <button class="modal-close" onclick="document.getElementById('followupModal').classList.remove('open')">✕</button>
        <div class="modal-title">🔁 Create Follow-up Drafts</div>
        <div class="modal-sub">Creates the next follow-up for sent recipients. Follow-up templates are picked automatically from your saved company follow-up templates (in order).</div>

        <div style="padding:0.75rem 1rem;background:var(--accent-dim);border:1px solid rgba(74,222,128,0.15);border-radius:8px;margin-bottom:1rem;">
            <div style="font-size:0.72rem;color:var(--accent);">✅ Auto-picks next company follow-up template. If a template includes <code style="color:var(--yellow);">@{{price}}</code>, enter price below.</div>
        </div>

        <div class="form-group">
            <label class="form-label">Price (optional, used only if template has @{{price}})</label>
            <input type="number" id="followupPrice" class="form-input" placeholder="e.g. 299" min="0" step="0.01">
        </div>

        <div style="display:flex;gap:0.75rem;justify-content:flex-end;margin-top:1.25rem;">
            <button type="button" class="btn btn-ghost" onclick="document.getElementById('followupModal').classList.remove('open')">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="createFollowups()">Create Follow-up Drafts →</button>
        </div>
    </div>
</div>

@endsection

@push('styles')
<style>
@keyframes spin {
    to { transform: rotate(360deg); }
}
@keyframes dotPulse {
    0%, 100% { opacity: 0.3; transform: scale(0.8); }
    50%       { opacity: 1;   transform: scale(1.2); }
}
@keyframes fadeUp {
    from { opacity: 0; transform: translateY(8px); }
    to   { opacity: 1; transform: translateY(0); }
}
</style>
@endpush

@push('scripts')
<script>
const CAMPAIGN_ID       = {{ $campaign->id }};
const CSRF_TOKEN        = '{{ csrf_token() }}';
let   timerHandle       = null;

// ============================================================
// LOADING HELPERS
// ============================================================
function showLoading(title) {
    document.getElementById('loadingTitle').textContent     = title;
    document.getElementById('loadingSubtitle').textContent  = 'Starting…';
    document.getElementById('loadingBar').style.width        = '0%';
    document.getElementById('loadingPct').textContent        = '0%';
    document.getElementById('loadingTimer').style.display    = 'none';
    document.getElementById('loadingOverlay').style.display  = 'flex';

    timerHandle = setTimeout(() => {
        document.getElementById('loadingTimer').style.display = 'block';
    }, 6000);
}

function updateLoadingStatus(text, pct) {
    document.getElementById('loadingSubtitle').textContent = text;
    if (pct !== undefined) {
        const clamped = Math.max(0, Math.min(100, pct));
        document.getElementById('loadingBar').style.width = clamped + '%';
        document.getElementById('loadingPct').textContent = clamped + '%';
    }
}

function hideLoading() {
    document.getElementById('loadingOverlay').style.display = 'none';
    if (timerHandle) clearTimeout(timerHandle);
}

function showToast(message) {
    document.getElementById('toastMessage').innerHTML = message;
    document.getElementById('resultToast').style.display = 'block';
}

function reloadPage() {
    window.location.reload();
}

// ============================================================
// SLEEP HELPER
// ============================================================
function sleep(ms) {
    return new Promise(resolve => setTimeout(resolve, ms));
}

// ============================================================
// QUEUE-DRIVEN DRAFT & FOLLOW-UP CREATION
// ============================================================
async function pollCampaignProgress(mode, initial) {
    let lastChange = Date.now();
    let lastSignature = '';
    let polls = 0;

    while (true) {
        const res = await fetch(`/campaigns/${CAMPAIGN_ID}/jobs/progress`, {headers:{'Accept':'application/json'}});
        const data = await res.json();
        polls++;
        const signature = `${data.pending}|${data.draft_created}|${data.followups_done}`;
        if (signature !== lastSignature) {
            lastSignature = signature;
            lastChange = Date.now();
        }

        const pct = mode === 'drafts'
            ? (initial > 0 ? Math.round(((initial - data.pending) / initial) * 100) : 100)
            : (data.followups_target > 0 ? Math.min(100, Math.round((data.followups_done / data.followups_target) * 100)) : 100);

        if (mode === 'drafts') {
            updateLoadingStatus(
                `✅ ${data.draft_created} drafts done · ⏳ ${data.pending} pending · ⚠️ ${data.draft_errors} errors · ${data.pending_jobs} queued`,
                pct
            );
        } else {
            updateLoadingStatus(
                `✅ ${data.followups_done} / ${data.followups_target} follow-ups done · ${data.pending_jobs} queued`,
                pct
            );
        }

        const finished = mode === 'drafts'
            ? data.pending === 0
            : (data.followups_target === 0 || data.followups_done >= data.followups_target) && data.pending_jobs === 0;

        if (finished) {
            hideLoading();
            showToast(mode === 'drafts'
                ? `✅ Draft job finished. ${data.draft_created} drafts created${data.draft_errors ? `, ${data.draft_errors} with errors` : ''}.`
                : `✅ Follow-up job finished. ${data.followups_done} follow-up drafts created.`);
            setTimeout(() => location.reload(), 1200);
            return;
        }

        if (polls === 10 && Date.now() - lastChange < 5000 && data.pending_jobs > 0) {
            showToast('⏳ Queue is processing. Make sure two queue worker processes are running via Supervisor (php artisan queue:work database --queue=default --tries=3 --timeout=90).');
        }

        await sleep(2500);
    }
}

async function createDrafts() {
    const totalPending = {{ $statusCounts['pending'] }};
    if (!confirm(`Queue draft creation for all ${totalPending} pending recipients? Work continues in the background.`)) return;

    showLoading('⚡ Queueing Drafts...');
    try {
        const res = await fetch(`/campaigns/${CAMPAIGN_ID}/jobs/drafts`, {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF_TOKEN,'Accept':'application/json'},
            body: JSON.stringify({}),
        });
        const data = await res.json();
        if (!data.success) {
            hideLoading();
            showToast(`❌ ${data.error || 'Could not queue drafts.'}`);
            return;
        }
        updateLoadingStatus(`⚡ Dispatched ${data.dispatched} draft job(s) to the queue…`);
        await pollCampaignProgress('drafts', Math.max(totalPending, data.dispatched));
    } catch (err) {
        hideLoading();
        console.error(err);
        showToast('❌ Failed to queue draft jobs. Check your connection and try again.');
    }
}

async function createFollowups() {
    const priceEl = document.getElementById('followupPrice');
    const price   = priceEl ? priceEl.value.trim() : '';
    if (priceEl) priceEl.style.borderColor = '';
    document.getElementById('followupModal').classList.remove('open');

    showLoading('🔁 Queueing Follow-up Drafts...');
    try {
        const res = await fetch(`/campaigns/${CAMPAIGN_ID}/jobs/followups`, {
            method: 'POST',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':CSRF_TOKEN,'Accept':'application/json'},
            body: JSON.stringify({price}),
        });
        const data = await res.json();
        if (!data.success) {
            hideLoading();
            showToast(`❌ ${data.error || 'Could not queue follow-ups.'}`);
            return;
        }
        updateLoadingStatus(`🔁 Dispatched ${data.dispatched} follow-up job(s) to the queue…`);
        await pollCampaignProgress('followups', data.dispatched);
    } catch (err) {
        hideLoading();
        console.error(err);
        showToast('❌ Failed to queue follow-up jobs. Check your connection and try again.');
    }
}

// ============================================================
// HELPERS
// ============================================================
function toggleTable(id) {
    const el = document.getElementById(id);
    el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

function selectAllSent(check) {
    document.querySelectorAll('.sent-checkbox').forEach(cb => cb.checked = check);
}
</script>
@endpush