@extends('layouts.app')

@section('title', 'Review Recipients')
@section('subtitle', 'Split accounts · assign templates per recipient · confirm')

@section('topbar-actions')
    <a href="{{ route('campaigns.recipients.paste', $campaign->id) }}" class="btn btn-ghost">← Back</a>
@endsection

@section('content')

<form action="{{ route('campaigns.recipients.confirm', $campaign->id) }}" method="POST">
@csrf

{{-- Recipients are auto-split across selected Gmail accounts on confirm (max 25 per account). --}}

{{-- STEP 1: Review Recipients + Assign Template Per Row --}}
<div class="card" style="margin-bottom:1.5rem;">
    <div class="card-title" style="margin-bottom:0.3rem;">Step 1 — Review Names & Personalization</div>
    <div class="card-sub" style="margin-bottom:1.25rem;">
        Company is default. You can still personalize by first name and edit the name to use for each recipient.
    </div>

    {{-- Quick set all --}}
    <div style="display:flex;gap:0.5rem;margin-bottom:1rem;padding:0.75rem 1rem;background:var(--bg);border:1px solid var(--border);border-radius:8px;align-items:center;flex-wrap:wrap;">
        <span style="font-size:0.65rem;color:var(--muted);margin-right:0.5rem;">Set all personalization to:</span>
        <button type="button" class="btn btn-ghost" style="padding:0.3rem 0.75rem;font-size:0.65rem;" onclick="setAllTemplates('company')">
            🏢 Company (default)
        </button>
        <button type="button" class="btn btn-ghost" style="padding:0.3rem 0.75rem;font-size:0.65rem;" onclick="setAllTemplates('personal')">
            👤 First name
        </button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Email</th>
                    <th>Name to use (First name)</th>
                    <th>Company Name</th>
                    <th>Personalization</th>
                </tr>
            </thead>
            <tbody>
                @foreach($analysed as $index => $recipient)
                <tr>
                    <td style="color:var(--muted);font-size:0.68rem;">{{ $index + 1 }}</td>

                    {{-- Email --}}
                    <td>
                        <div style="font-size:0.75rem;">{{ $recipient['email'] }}</div>
                        <div style="font-size:0.6rem;color:var(--muted);margin-top:0.1rem;">Extracted from email</div>
                    </td>

                    {{-- First Name / Name to use --}}
                    <td>
                        <input
                            type="text"
                            name="first_names[]"
                            value="{{ $recipient['first_name'] }}"
                            class="form-input first-name-input"
                            data-index="{{ $index }}"
                            oninput="syncPillName({{ $index }})"
                            style="width:150px;padding:0.35rem 0.5rem;font-size:0.72rem;"
                            placeholder="Name to use"
                        >
                    </td>

                    {{-- Company Name --}}
                    <td>
                        <input
                            type="text"
                            name="company_names[]"
                            value="{{ $recipient['company_name'] }}"
                            class="form-input company-name-input"
                            data-index="{{ $index }}"
                            oninput="syncPillCompany({{ $index }})"
                            style="width:150px;padding:0.35rem 0.5rem;font-size:0.72rem;"
                            placeholder="Company name"
                        >
                    </td>

                    {{-- Personalization picker per recipient (company default) --}}
                    <td>
                        <div style="display:flex;gap:0.4rem;flex-wrap:wrap;">
                            <label style="cursor:pointer;">
                                <input type="radio" name="use_types[{{ $index }}]" value="company" checked style="display:none;" class="template-radio" data-index="{{ $index }}" onchange="setTemplatePill({{ $index }}, 'company')">
                                <div class="template-pill company-pill active-company" data-index="{{ $index }}" data-type="company" onclick="selectTemplatePill({{ $index }}, 'company')">
                                    🏢 <span class="pill-company">{{ $recipient['company_name'] }}</span> Team
                                </div>
                            </label>
                            <label style="cursor:pointer;">
                                <input type="radio" name="use_types[{{ $index }}]" value="personal" style="display:none;" class="template-radio" data-index="{{ $index }}" onchange="setTemplatePill({{ $index }}, 'personal')">
                                <div class="template-pill personal-pill" data-index="{{ $index }}" data-type="personal" onclick="selectTemplatePill({{ $index }}, 'personal')">
                                    👤 <span class="pill-name">{{ $recipient['first_name'] ?: 'First name' }}</span>
                                </div>
                            </label>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>


{{-- STEP 2: Company Initial Template --}}
<div class="card" style="margin-bottom:1.5rem;">
    <div class="card-title" style="margin-bottom:0.3rem;">Step 2 — Company Initial Template</div>
    <div class="card-sub" style="margin-bottom:1.25rem;">
        Pick the company initial template. Follow-up templates are auto-picked in order from your saved company follow-up templates when you click “Create Follow-ups”.
    </div>

    <div class="form-group" style="max-width:420px;">
        <label class="form-label">Company Initial Template</label>
        <select name="company_initial_template_id" class="form-input">
            <option value="">— Auto pick latest company initial —</option>
            @foreach($companyInitialTemplates as $t)
                <option value="{{ $t->id }}">{{ $t->name }}</option>
            @endforeach
        </select>
    </div>
</div>

<div style="display:flex;gap:0.75rem;justify-content:flex-end;margin-top:1rem;">
    <a href="{{ route('campaigns.recipients.paste', $campaign->id) }}" class="btn btn-ghost">← Re-paste</a>
    <button type="submit" class="btn btn-primary">
        Confirm & Save {{ count($analysed) }} Recipients →
    </button>
</div>

</form>

@endsection

@push('styles')
<style>
.template-pill {
    padding: 0.3rem 0.65rem;
    border-radius: 20px;
    font-size: 0.65rem;
    border: 1px solid var(--border-hover);
    background: var(--bg);
    color: var(--muted);
    cursor: pointer;
    transition: all 0.15s ease;
    white-space: nowrap;
}
.template-pill:hover { border-color: var(--accent); }
.active-personal {
    background: var(--blue-dim);
    border-color: rgba(96,165,250,0.3);
    color: var(--blue);
}
.active-company {
    background: var(--yellow-dim);
    border-color: rgba(250,204,21,0.3);
    color: var(--yellow);
}
</style>
@endpush

@push('scripts')
<script>
function setTemplatePill(index, type) {
    const personal = document.querySelector(`.personal-pill[data-index="${index}"]`);
    const company = document.querySelector(`.company-pill[data-index="${index}"]`);
    if (!personal || !company) return;
    personal.classList.toggle('active-personal', type === 'personal');
    company.classList.toggle('active-company', type === 'company');
}

function selectTemplatePill(index, type) {
    const radio = document.querySelector(`input.template-radio[name="use_types[${index}]"][value="${type}"]`);
    if (radio) radio.checked = true;
    setTemplatePill(index, type);
}

function setAllTemplates(type) {
    document.querySelectorAll('.template-radio').forEach(r => {
        if (r.value === type) {
            r.checked = true;
            setTemplatePill(r.dataset.index, type);
        }
    });
}

function syncPillName(index) {
    const input = document.querySelector(`.first-name-input[data-index="${index}"]`);
    const pill = document.querySelector(`.personal-pill[data-index="${index}"] .pill-name`);
    if (input && pill) pill.textContent = input.value.trim() || 'First name';
}

function syncPillCompany(index) {
    const input = document.querySelector(`.company-name-input[data-index="${index}"]`);
    const pill = document.querySelector(`.company-pill[data-index="${index}"] .pill-company`);
    if (input && pill) pill.textContent = input.value.trim() || 'Company';
}
</script>
@endpush