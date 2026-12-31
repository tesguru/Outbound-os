<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ReachDraft — @yield('title', 'Email Verification')</title>
    <link rel="stylesheet" href="{{ asset('css/verification.css') }}">
    @stack('styles')
</head>
<body class="min-h-screen">
    <header class="border-b border-gray-200 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-4">
            <div class="flex items-center gap-6">
                <a href="{{ route('dashboard') }}" class="font-bold tracking-tight text-base">ReachDraft</a>
                <nav class="hidden sm:flex items-center gap-4 text-sm">
                    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'font-semibold text-gray-900' : 'text-gray-500 hover:text-gray-900' }}">Dashboard</a>
                    <a href="{{ route('verification.verify') }}" class="{{ request()->routeIs('verification.verify') ? 'font-semibold text-gray-900' : 'text-gray-500 hover:text-gray-900' }}">Verify</a>
                    <a href="{{ route('verification.batches') }}" class="{{ request()->routeIs('verification.batches*') ? 'font-semibold text-gray-900' : 'text-gray-500 hover:text-gray-900' }}">Batches</a>
                    <a href="{{ route('campaigns.index') }}" class="{{ request()->routeIs('campaigns.*') ? 'font-semibold text-gray-900' : 'text-gray-500 hover:text-gray-900' }}">Campaigns</a>
                </nav>
            </div>
            <div class="flex items-center gap-3 text-sm text-gray-500">
                <span class="hidden md:inline">{{ auth()->user()->name }}</span>
                <a href="{{ route('logout') }}" class="rd-btn py-1 px-2 text-xs">Logout</a>
            </div>
        </div>
        <nav class="sm:hidden border-t border-gray-100 px-4 py-2 flex gap-4 text-xs">
            <a href="{{ route('dashboard') }}">Dashboard</a>
            <a href="{{ route('verification.verify') }}">Verify</a>
            <a href="{{ route('verification.batches') }}">Batches</a>
            <a href="{{ route('campaigns.index') }}">Campaigns</a>
        </nav>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-8">
        @if(session('success'))
            <div class="mb-5 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="mb-5 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
