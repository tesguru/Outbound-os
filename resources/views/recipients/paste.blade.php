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
            <div style="font-size:0.65rem;color:var(--muted);">{{ ucfirst($campaign->template_type) }} campaign · {{ $campaign->gmailAccounts->count() }} account(s)</div>
        </div>
        <div style="display:flex;gap:0.5rem;">
            @foreach($campaign->gmailAccounts as $account)
            <div style="padding:0.25rem 0.65rem;background:var(--bg);border:1px solid var(--border);border-radius:20px;font-size:0.62rem;color:var(--muted);">
                {{ $account->email }} <span style="color:var(--accent);">{{ $account->pivot->recipient_limit }} limit</span>
            </div>
            @endforeach
        </div>
    </div>

    <form action="{{ route('campaigns.recipients.analyse', $campaign->id) }}" method="POST">
        @csrf

        {{-- Card 1: Recipient Emails --}}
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

            {{-- Live counter --}}
            <div style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;margin-top:0.75rem;padding:0.75rem 1rem;background:var(--bg);border:1px solid var(--border);border-radius:8px;">
                <div style="font-size:0.68rem;color:var(--muted);">
                    Emails detected: <span id="emailCount" style="color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">0</span>
                    <span style="margin-left:0.5rem;color:var(--muted);">· Max for this campaign: <span id="maxAllowed" style="color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">{{ $campaign->gmailAccounts->sum(fn($a) => min((int)$a->pivot->recipient_limit, 25)) }}</span></span>
                </div>
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <span id="autosaveStatus" style="font-size:0.62rem;color:var(--muted);"></span>
                    <input type="text" id="saveListName" class="form-input" placeholder="List name (optional)" style="width:170px;font-size:0.65rem;padding:0.35rem 0.5rem;">
                    <button type="button" class="btn btn-ghost" style="padding:0.35rem 0.75rem;font-size:0.65rem;" onclick="saveLeadsToMaster()">
                        💾 Save to Leads Saver
                    </button>
                    <button type="button" class="btn btn-ghost" style="padding:0.35rem 0.75rem;font-size:0.65rem;" onclick="document.getElementById('importLeadsModal').classList.add('open')">
                        ☾ Import Saved Leads
                    </button>
                </div>
            </div>

            <div id="capacityResult" style="display:none;margin-top:0.6rem;padding:0.6rem 0.875rem;border-radius:8px;font-size:0.68rem;"></div>

            {{-- Autosave result --}}
            <div id="autosaveResult" style="display:none;margin-top:0.6rem;padding:0.6rem 0.875rem;background:var(--accent-dim);border:1px solid rgba(74,222,128,0.2);border-radius:8px;font-size:0.68rem;color:var(--accent);"></div>

            {{-- What happens next info --}}
            <div style="margin-top:1rem;padding:0.875rem 1rem;background:var(--accent-dim);border:1px solid rgba(74,222,128,0.15);border-radius:8px;">
                <div style="font-size:0.72rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:600;margin-bottom:0.5rem;">What happens next:</div>
                <div style="display:flex;flex-direction:column;gap:0.3rem;">
                    <div style="font-size:0.68rem;color:var(--muted);">1. Invalid emails removed automatically</div>
                    <div style="font-size:0.68rem;color:var(--muted);">2. Duplicates removed automatically</div>

                    <div style="font-size:0.68rem;color:var(--muted);">4. Company names extracted from email domains</div>
                    <div style="font-size:0.68rem;color:var(--muted);">5. You review and confirm before saving</div>
                </div>
            </div>
        </div>



        <div style="display:flex;gap:0.75rem;justify-content:flex-end;margin-top:1rem;">
            <a href="{{ route('campaigns.show', $campaign->id) }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Analyse Recipients →</button>
        </div>

    </form>
</div>

{{-- Import Saved Leads Modal --}}
<div class="modal-overlay" id="importLeadsModal">
    <div class="modal">
        <button class="modal-close" onclick="document.getElementById('importLeadsModal').classList.remove('open')">✕</button>
        <div class="modal-title">☾ Import Saved Leads</div>
        <div class="modal-sub">Pick a list — all its emails <b>and website links</b> get pre-filled into the boxes below</div>

        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.75rem;">
            <button type="button" class="btn btn-ghost import-list-chip" data-list="all" onclick="showImportList('all')" style="padding:0.35rem 0.75rem;font-size:0.62rem;">
                All ({{ $savedLeads->count() }})
            </button>
            @foreach($leadLists as $listName => $group)
            <button type="button" class="btn btn-ghost import-list-chip" data-list="{{ $listName }}" onclick="showImportList('{{ addslashes((string)$listName) }}')" style="padding:0.35rem 0.75rem;font-size:0.62rem;">
                ☾ {{ $listName }} ({{ $group->count() }})
            </button>
            @endforeach
        </div>

        <div style="display:flex;gap:0.5rem;margin-bottom:0.75rem;">
            <button type="button" class="btn btn-ghost" style="padding:0.35rem 0.75rem;font-size:0.65rem;" onclick="toggleAllLeads(true)">✅ Select All (in list)</button>
            <button type="button" class="btn btn-ghost" style="padding:0.35rem 0.75rem;font-size:0.65rem;" onclick="toggleAllLeads(false)">✕ Deselect</button>
            <span style="font-size:0.65rem;color:var(--muted);align-self:center;margin-left:auto;" id="importSelectedCount">0 selected</span>
        </div>

        <div style="max-height:340px;overflow-y:auto;margin-bottom:1rem;border:1px solid var(--border);border-radius:8px;">
            @forelse($savedLeads as $lead)
            <label style="display:flex;align-items:center;gap:0.75rem;padding:0.6rem 0.875rem;border-bottom:1px solid var(--border);cursor:pointer;transition:background 0.1s;">
                <input type="checkbox" class="lead-import-checkbox"
                       value="{{ $lead->email }}"
                       data-list="{{ $lead->list_name ?: 'No list' }}"
                       data-website="{{ $lead->website }}"
                       style="accent-color:var(--accent);width:15px;height:15px;flex-shrink:0;">
                <div style="flex:1;min-width:0;">
                    <div style="font-size:0.75rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $lead->email }}</div>
                    <div style="font-size:0.62rem;color:var(--muted);margin-top:0.1rem;">
                        {{ $lead->first_name ?? '—' }} · {{ $lead->company_name ?? '—' }}
                        @if($lead->list_name)
                            · <span style="color:var(--blue);">☾ {{ $lead->list_name }}</span>
                        @endif
                    </div>
                </div>
                @if($lead->website)
                    <span style="font-size:0.62rem;color:var(--accent);">🌐 saved</span>
                @endif
            </label>
            @empty
                <div style="padding:1.5rem;text-align:center;font-size:0.75rem;color:var(--muted);">
                    No saved leads yet. <a href="{{ route('leads.index') }}" style="color:var(--accent);">Save some first →</a>
                </div>
            @endforelse
        </div>

        <div style="display:flex;gap:0.75rem;justify-content:flex-end;">
            <button type="button" class="btn btn-ghost" onclick="document.getElementById('importLeadsModal').classList.remove('open')">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="importSelectedLeads()">Import List →</button>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
    // Email counter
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



    // ============================================================
    // SAVE PASTED LEADS TO MASTER LIST
    // Autosaves 30s after you stop typing + a manual Save button.
    // ============================================================
    const CAMPAIGN_DOMAIN = @json($campaign->domain);
    const CAMPAIGN_ID     = {{ $campaign->id }};
    const CSRF_TOKEN      = '{{ csrf_token() }}';
    const AUTOSAVE_MS     = 30000;
    let   autosaveTimer   = null;
    let   lastSavedRaw    = '';

    function showAutosaveResult(msg) {
        const el = document.getElementById('autosaveResult');
        el.textContent = msg;
        el.style.display = 'block';
        clearTimeout(el._t);
        el._t = setTimeout(() => { el.style.display = 'none'; }, 4000);
    }

    function setAutosaveStatus(text) {
        const el = document.getElementById('autosaveStatus');
        if (el) el.textContent = text;
    }

    async function saveLeadsToMaster() {
        const raw      = textarea.value;
        const detected = countEmails();
        if (!detected) {
            showAutosaveResult('⚠️ No emails detected to save.');
            return;
        }
        if (raw === lastSavedRaw) {
            showAutosaveResult('💾 Already saved — nothing new.');
            return;
        }

        const listName = (document.getElementById('saveListName') || {}).value || '';

        setAutosaveStatus('⏳ Saving…');

        try {
            const res = await fetch('{{ route("leads.bulk-store") }}', {
                method:  'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'Accept':       'application/json',
                },
                body: JSON.stringify({
                    emails:      raw,
                    domain:      CAMPAIGN_DOMAIN,
                    campaign_id: CAMPAIGN_ID,
                    list_name:   listName,
                }),
            });

            const data = await res.json();

            if (data.success) {
                lastSavedRaw = raw;
                setAutosaveStatus('');
                showAutosaveResult(`💾 Saved ${data.created} new + ${data.updated} existing leads to Leads Saver → <a href="{{ route('leads.index') }}" style="color:var(--accent);text-decoration:underline;">view leads</a>`);
            } else {
                setAutosaveStatus('');
                showAutosaveResult('⚠️ Could not save leads — please try the Analyse button.');
            }
        } catch (e) {
            setAutosaveStatus('');
            showAutosaveResult('⚠️ Network error while saving — your leads are still safe, keep going!');
        }
    }

    // Debounce: autosave after 30s of inactivity
    textarea.addEventListener('input', () => {
        clearTimeout(autosaveTimer);
        setAutosaveStatus('⚡ Auto-saves 30s after you stop typing');
        autosaveTimer = setTimeout(() => {
            setAutosaveStatus('⏳ Auto-saving…');
            saveLeadsToMaster();
        }, AUTOSAVE_MS);
    });

    // ============================================================
    // IMPORT SAVED LEADS (by list name)
    // ============================================================
    const importCheckboxes = () => document.querySelectorAll('.lead-import-checkbox');

    function updateImportCount() {
        const checked = document.querySelectorAll('.lead-import-checkbox:checked').length;
        document.getElementById('importSelectedCount').textContent = checked + ' selected';
    }

    function showImportList(name) {
        document.querySelectorAll('.import-list-chip').forEach(chip => {
            const active = chip.dataset.list === name;
            chip.style.background    = active ? 'var(--accent-dim)' : '';
            chip.style.borderColor   = active ? 'rgba(74,222,128,0.3)' : '';
            chip.style.color         = active ? 'var(--accent)' : '';
        });

        document.querySelectorAll('.lead-import-checkbox').forEach(cb => {
            const visible = name === 'all' || cb.dataset.list === name;
            cb.closest('label').style.display = visible ? '' : 'none';
            if (!visible) cb.checked = false;
        });

        updateImportCount();
    }

    function toggleAllLeads(check) {
        document.querySelectorAll('.lead-import-checkbox').forEach(cb => {
            if (cb.closest('label').style.display !== 'none') cb.checked = check;
        });
        updateImportCount();
    }

    document.querySelectorAll('.lead-import-checkbox').forEach(cb => cb.addEventListener('change', updateImportCount));
    showImportList('all');

    function importSelectedLeads() {
        const checked = [...importCheckboxes()].filter(cb => cb.checked);
        if (!checked.length) return;

        // ── Emails ──────────────────────────────────────────────
        const emails   = checked.map(cb => cb.value);
        const current  = textarea.value.trim();
        const existing = new Set((current.match(emailRegex) || []).map(e => e.toLowerCase()));
        const newEmails = emails.filter(e => !existing.has(e.toLowerCase()));
        if (newEmails.length) {
            textarea.value = current ? current + '\n' + newEmails.join('\n') : newEmails.join('\n');
            countEmails();
        }

        // ── Website links ───────────────────────────────────────
        const websites   = checked.map(cb => cb.dataset.website).filter(w => w && w.trim());
        const seenUrls   = new Set();
        const toAddUrls  = [];
        if (websites.length) {
            const existingUrls = new Set(urlTextarea.value.split('\n').map(l => l.trim().toLowerCase()).filter(Boolean));
            websites.forEach(w => {
                const key = w.trim().toLowerCase();
                if (!existingUrls.has(key) && !seenUrls.has(key)) {
                    seenUrls.add(key);
                    toAddUrls.push(w.trim());
                }
            });
            if (toAddUrls.length) {
                urlTextarea.value = urlTextarea.value.trim() ? urlTextarea.value.trim() + '\n' + toAddUrls.join('\n') : toAddUrls.join('\n');
                countUrls();
            }
        }

        document.getElementById('importLeadsModal').classList.remove('open');

        if (newEmails.length) {
            showAutosaveResult(`☾ Imported ${newEmails.length} saved lead(s)` + (toAddUrls.length ? ` + ${toAddUrls.length} website link(s) pre-filled` : '') + `. Click "Analyse Recipients" to continue.`);
        } else {
            showAutosaveResult(`ℹ️ Those emails were already in the list${toAddUrls.length ? ` — ${toAddUrls.length} website link(s) added instead` : '.'}`);
        }

        // Restart autosave timer so imported leads get saved with campaign context
        clearTimeout(autosaveTimer);
        autosaveTimer = setTimeout(() => saveLeadsToMaster(), AUTOSAVE_MS);
    }
</script>
@endpush