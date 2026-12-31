@extends('layouts.app')

@section('title', 'Gmail Accounts')
@section('subtitle', 'Manage your connected sending accounts')

@section('topbar-actions')
    <a href="{{ route('google.add-account') }}" class="btn btn-primary">+ Connect Account</a>
@endsection

@section('content')

@if($accounts->isEmpty())
    <div class="card">
        <div class="empty">
            <div class="empty-icon">✉</div>
            <h3>No Gmail accounts connected</h3>
            <p>Connect a Gmail account to start sending outbound emails</p>
            <br>
            <a href="{{ route('google.add-account') }}" class="btn btn-primary">+ Connect Gmail Account</a>
        </div>
    </div>
@else
    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Account</th>
                        <th>Daily Limit</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($accounts as $account)
                    <tr>
                        <td>
                            <div class="flex items-center gap-3">
                                @if($account->avatar)
                                    <img src="{{ $account->avatar }}" style="width:32px;height:32px;border-radius:50%;border:1px solid var(--border-hover);">
                                @else
                                    <div style="width:32px;height:32px;border-radius:50%;background:var(--accent-dim);display:flex;align-items:center;justify-content:center;font-size:0.75rem;color:var(--accent);font-family:'Syne',sans-serif;font-weight:700;">
                                        {{ strtoupper(substr($account->email, 0, 1)) }}
                                    </div>
                                @endif
                                <div>
                                    <div style="font-size:0.8rem;font-family:'Syne',sans-serif;font-weight:600;">{{ $account->name ?? 'No Name' }}</div>
                                    <div style="font-size:0.68rem;color:var(--muted);">{{ $account->email }}</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <form action="{{ route('gmail-accounts.limit', $account->id) }}" method="POST" class="flex gap-2 items-center">
                                @csrf
                                <input type="number" name="daily_limit" value="{{ min((int) $account->daily_limit, 25) }}" min="1" max="25" class="form-input" style="width:80px;padding:0.4rem 0.5rem;">
                                <button type="submit" class="btn btn-ghost" style="padding:0.4rem 0.75rem;font-size:0.68rem;">Save</button>
                            </form>
                        </td>
                        <td>
                            <span class="badge {{ $account->is_active ? 'badge-green' : 'badge-red' }}">
                                {{ $account->is_active ? 'Active' : 'Paused' }}
                            </span>
                        </td>
                        <td>
                            <div class="flex gap-2" style="flex-wrap:wrap;">
                                <button type="button" class="btn btn-ghost" style="padding:0.4rem 0.75rem;font-size:0.68rem;" onclick="toggleLabels({{ $account->id }})">Labels</button>
                                <form action="{{ route('gmail-accounts.toggle', $account->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-ghost" style="padding:0.4rem 0.75rem;font-size:0.68rem;">
                                        {{ $account->is_active ? 'Pause' : 'Activate' }}
                                    </button>
                                </form>
                                <form action="{{ route('gmail-accounts.destroy', $account->id) }}" method="POST" onsubmit="return confirm('Remove this account?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger" style="padding:0.4rem 0.75rem;font-size:0.68rem;">Remove</button>
                                </form>
                            </div>
                            <div id="labels-panel-{{ $account->id }}" style="display:none;margin-top:0.75rem;padding:0.75rem;background:var(--bg);border:1px solid var(--border);border-radius:8px;min-width:320px;">
                                <div style="font-size:0.68rem;color:var(--muted);margin-bottom:0.5rem;">Gmail labels for this account</div>
                                <div id="labels-list-{{ $account->id }}" style="font-size:0.7rem;color:var(--muted);">Click Labels to load...</div>
                            </div>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@endsection

@push('scripts')
<script>
const CSRF = '{{ csrf_token() }}';
async function toggleLabels(id) {
  const panel = document.getElementById('labels-panel-' + id);
  panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
  if (panel.style.display === 'block') await loadLabels(id);
}
async function loadLabels(id) {
  const el = document.getElementById('labels-list-' + id);
  el.textContent = 'Loading labels...';
  try {
    const res = await fetch(`/gmail-accounts/${id}/labels`, {headers:{'Accept':'application/json'}});
    const data = await res.json();
    if (!data.success) { el.textContent = 'Failed: ' + (data.error || 'unknown'); return; }
    const labels = data.labels || [];
    if (!labels.length) { el.textContent = 'No labels found.'; return; }

    const deletable = labels.filter(l => l.deletable);
    const header = `
      <div style="display:flex;justify-content:space-between;gap:0.5rem;align-items:center;margin-bottom:0.5rem;">
        <div style="font-size:0.65rem;color:var(--muted);">${deletable.length} deletable label(s)</div>
        <div style="display:flex;gap:0.4rem;align-items:center;">
          <button class="btn btn-ghost" style="padding:0.2rem 0.45rem;font-size:0.62rem;" onclick="toggleAllLabels(${id}, true)" ${deletable.length ? '' : 'disabled'}>Select all</button>
          <button class="btn btn-ghost" style="padding:0.2rem 0.45rem;font-size:0.62rem;" onclick="toggleAllLabels(${id}, false)" ${deletable.length ? '' : 'disabled'}>Clear</button>
          <button class="btn btn-danger" style="padding:0.2rem 0.45rem;font-size:0.62rem;" onclick="deleteSelectedLabels(${id}, this)" ${deletable.length ? '' : 'disabled'}>Delete selected</button>
        </div>
      </div>`;

    el.innerHTML = header + labels.map(l => `
      <div style="display:flex;justify-content:space-between;gap:0.5rem;align-items:center;padding:0.35rem 0;border-bottom:1px solid var(--border);">
        <label style="display:flex;gap:0.5rem;align-items:flex-start;min-width:0;cursor:${l.deletable ? 'pointer' : 'default'};">
          ${l.deletable ? `<input type="checkbox" class="label-checkbox-${id}" value="${escapeAttr(l.id)}" style="margin-top:0.2rem;accent-color:var(--accent);">` : `<span style="width:14px;display:inline-block;"></span>`}
          <div style="min-width:0;">
            <div style="font-size:0.72rem;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(l.name)}</div>
            <div style="font-size:0.6rem;color:var(--muted);">${escapeHtml(l.type || '')}${l.deletable ? '' : ' · system'}</div>
          </div>
        </label>
        ${l.deletable ? `<button class="btn btn-danger" style="padding:0.2rem 0.45rem;font-size:0.62rem;" onclick="deleteLabel(${id}, '${escapeJs(l.id)}', this)">Delete</button>` : ''}
      </div>`).join('');
  } catch(e) { el.textContent = 'Error loading labels.'; }
}

function toggleAllLabels(accountId, checked) {
  document.querySelectorAll(`.label-checkbox-${accountId}`).forEach(cb => cb.checked = checked);
}

async function deleteSelectedLabels(accountId, btn) {
  const ids = Array.from(document.querySelectorAll(`.label-checkbox-${accountId}:checked`)).map(cb => cb.value);
  if (!ids.length) { alert('Select at least one label.'); return; }
  if (!confirm(`Delete ${ids.length} selected Gmail label(s)? This removes them from Gmail.`)) return;
  const old = btn.textContent;
  btn.disabled = true; btn.textContent = 'Deleting...';
  try {
    const res = await fetch(`/gmail-accounts/${accountId}/labels`, {method:'DELETE', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF,'Accept':'application/json'}, body: JSON.stringify({label_ids: ids})});
    const data = await res.json();
    if (!data.success && !data.deleted) { alert('Delete failed: ' + (data.error || 'unknown')); }
    else if (data.failed && data.failed.length) { alert(`Deleted ${data.deleted || 0}. Failed: ${data.failed.length}.`); }
    await loadLabels(accountId);
  } catch(e) { alert('Delete failed.'); }
  finally { btn.disabled = false; btn.textContent = old; }
}

async function deleteLabel(accountId, labelId, btn) {
  if (!confirm('Delete this Gmail label? This removes it from Gmail.')) return;
  btn.disabled = true; btn.textContent = '...';
  try {
    const res = await fetch(`/gmail-accounts/${accountId}/labels`, {method:'DELETE', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':CSRF,'Accept':'application/json'}, body: JSON.stringify({label_id: labelId})});
    const data = await res.json();
    if (!data.success) { alert('Delete failed: ' + (data.error || 'unknown')); btn.disabled=false; btn.textContent='Delete'; return; }
    await loadLabels(accountId);
  } catch(e) { alert('Delete failed.'); btn.disabled=false; btn.textContent='Delete'; }
}
function escapeHtml(s){ return String(s).replace(/[&<>"']/g, m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m])); }
function escapeAttr(s){ return escapeHtml(s).replace(/`/g,'&#96;'); }
function escapeJs(s){ return String(s).replace(/\\/g,'\\\\').replace(/'/g, "\\'"); }
</script>
@endpush
