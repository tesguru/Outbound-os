@extends('layouts.app')

@section('title', 'Verification Batches')
@section('subtitle', 'History of all email verification submissions')

@section('topbar-actions')
    <a href="{{ route('verification.verify') }}" class="btn btn-primary">+ New Verification</a>
@endsection

@section('content')
<div class="card">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th><th>Name</th><th>Total</th><th>Processed</th>
                    <th>Valid</th><th>Invalid</th><th>Unknown</th><th>Catch-all</th><th>Error</th>
                    <th>Status</th><th>Created</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($batches as $b)
                    <tr>
                        <td style="color:var(--muted);">#{{ $b->id }}</td>
                        <td><a href="{{ route('verification.batches.show', $b->id) }}" style="color:var(--accent);">{{ $b->name }}</a></td>
                        <td>{{ $b->total_emails }}</td>
                        <td>{{ $b->processed_emails }}</td>
                        <td style="color:var(--accent);">{{ $b->valid_count }}</td>
                        <td style="color:var(--red);">{{ $b->invalid_count }}</td>
                        <td style="color:var(--yellow);">{{ $b->unknown_count }}</td>
                        <td>{{ $b->catch_all_count }}</td>
                        <td>{{ $b->error_count }}</td>
                        <td><span class="badge badge-green">{{ $b->status }}</span></td>
                        <td style="color:var(--muted);white-space:nowrap;">{{ $b->created_at->format('M j, Y g:i A') }}</td>
                        <td><a href="{{ route('verification.batches.export', $b->id) }}" style="color:var(--accent);font-size:0.68rem;">CSV</a></td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="empty" style="padding:3rem;text-align:center;">No verification batches yet. <a href="{{ route('verification.verify') }}" style="color:var(--accent);">Create one</a>.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div style="margin-top:1rem;color:var(--muted);font-size:0.7rem;">{{ $batches->links() }}</div>
@endsection
