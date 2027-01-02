@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Overview of your outreach')

@section('topbar-actions')
    <a href="{{ route('campaigns.create') }}" class="btn btn-primary">+ New Campaign</a>
@endsection

@php
    $user = Auth::user();
    $campaignsCount = $user->campaigns()->count();
    $totalRecipients = \App\Models\Recipient::whereHas('campaign', fn($q) => $q->where('user_id', $user->id))->count();
    $draftsCreated   = \App\Models\Recipient::whereHas('campaign', fn($q) => $q->where('user_id', $user->id))->where('status', 'draft_created')->count();
    $sent            = \App\Models\Recipient::whereHas('campaign', fn($q) => $q->where('user_id', $user->id))->whereIn('status', ['sent', 'replied'])->count();
    $replied         = \App\Models\Recipient::whereHas('campaign', fn($q) => $q->where('user_id', $user->id))->where('status', 'replied')->count();
    $vs = $verificationStats ?? ['total_verified'=>0,'valid'=>0,'invalid'=>0,'unknown'=>0,'catch_all'=>0,'batches'=>0];
    $recentCampaigns = $user->campaigns()->orderBy('created_at','desc')->take(6)->get();
@endphp

@section('content')
<div class="grid-4 mb-4">
    <div class="stat-card">
        <div class="stat-label">Campaigns</div>
        <div class="stat-value"><span>{{ $campaignsCount }}</span></div>
        <div class="stat-desc">Total campaigns</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Recipients</div>
        <div class="stat-value"><span>{{ $totalRecipients }}</span></div>
        <div class="stat-desc">Across all campaigns</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Drafts / Sent</div>
        <div class="stat-value"><span>{{ $draftsCreated + $sent }}</span></div>
        <div class="stat-desc">{{ $draftsCreated }} drafts · {{ $sent }} sent</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Replies</div>
        <div class="stat-value"><span style="color:var(--accent);">{{ $replied }}</span></div>
        <div class="stat-desc">Received replies</div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <div>
                <div class="card-title">Recent Campaigns</div>
                <div class="card-sub">Your latest campaigns</div>
            </div>
            <a href="{{ route('campaigns.index') }}" class="btn btn-ghost">View All</a>
        </div>
        @if($recentCampaigns->isEmpty())
            <div class="empty">
                <div class="empty-icon">◎</div>
                <h3>No campaigns yet</h3>
                <p>Create your first campaign to get started.</p>
            </div>
        @else
            <div style="display:flex;flex-direction:column;">
                @foreach($recentCampaigns as $campaign)
                <a href="{{ route('campaigns.show', $campaign->id) }}" style="display:flex;align-items:center;gap:0.75rem;padding:0.75rem 0;border-bottom:1px solid var(--border);text-decoration:none;color:var(--text);">
                    <div style="flex:1;min-width:0;">
                        <div style="font-size:0.78rem;font-family:'Syne',sans-serif;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $campaign->name }}</div>
                        <div style="font-size:0.62rem;color:var(--muted);">{{ $campaign->domain ?? '—' }} · {{ $campaign->recipients()->count() }} recipients</div>
                    </div>
                    <span style="font-size:0.65rem;color:var(--muted);">{{ $campaign->created_at->diffForHumans() }}</span>
                </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <div class="card-header">
            <div>
                <div class="card-title">Email Verification</div>
                <div class="card-sub">Quick summary</div>
            </div>
            <a href="{{ route('verification.verify') }}" class="btn btn-ghost">Verify Emails</a>
        </div>
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:0.75rem;padding:0 1.25rem 1rem;">
            <div class="stat-card"><div class="stat-label">Total Verified</div><div class="stat-value"><span>{{ $vs['total_verified'] }}</span></div></div>
            <div class="stat-card"><div class="stat-label">Valid</div><div class="stat-value"><span style="color:var(--accent);">{{ $vs['valid'] }}</span></div></div>
            <div class="stat-card"><div class="stat-label">Invalid</div><div class="stat-value"><span style="color:var(--red);">{{ $vs['invalid'] }}</span></div></div>
            <div class="stat-card"><div class="stat-label">Unknown / Catch-all</div><div class="stat-value"><span style="color:var(--yellow);">{{ $vs['unknown'] + $vs['catch_all'] }}</span></div></div>
        </div>
        <div style="padding:0 1.25rem 1.25rem;">
            <a href="{{ route('verification.batches') }}" class="btn btn-ghost" style="width:100%;justify-content:center;">View Batches</a>
        </div>
    </div>
</div>
@endsection
