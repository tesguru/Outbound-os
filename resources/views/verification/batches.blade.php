@extends('layouts.verification')

@section('title', 'Verification Batches')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight">Verification Batches</h1>
        <p class="text-sm text-gray-500 mt-1">History of all email verification submissions.</p>
    </div>
    <a href="{{ route('verification.verify') }}" class="rd-btn rd-btn-primary">+ New Verification</a>
</div>

<div class="rd-card overflow-x-auto">
    <table class="rd-table">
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
                    <td class="text-gray-500">#{{ $b->id }}</td>
                    <td><a href="{{ route('verification.batches.show', $b->id) }}" class="underline">{{ $b->name }}</a></td>
                    <td>{{ $b->total_emails }}</td>
                    <td>{{ $b->processed_emails }}</td>
                    <td>{{ $b->valid_count }}</td>
                    <td>{{ $b->invalid_count }}</td>
                    <td>{{ $b->unknown_count }}</td>
                    <td>{{ $b->catch_all_count }}</td>
                    <td>{{ $b->error_count }}</td>
                    <td><span class="rd-badge">{{ $b->status }}</span></td>
                    <td class="text-gray-500 whitespace-nowrap">{{ $b->created_at->format('M j, Y g:i A') }}</td>
                    <td><a href="{{ route('verification.batches.export', $b->id) }}" class="text-xs underline">CSV</a></td>
                </tr>
            @empty
                <tr><td colspan="12" class="text-gray-500 py-8 text-center">No verification batches yet. <a href="{{ route('verification.verify') }}" class="underline">Create one</a>.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-5">{{ $batches->links() }}</div>
@endsection
