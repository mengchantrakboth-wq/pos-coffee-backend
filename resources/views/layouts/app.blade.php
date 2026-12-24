<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'POS System')</title>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
</head>
<body class="bg-slate-100 text-slate-800 antialiased">
@php($currentUser = auth('web')->user())

<div class="min-h-screen flex">
    {{-- Sidebar --}}
    <aside class="hidden md:flex md:flex-col w-64 shrink-0 bg-slate-900 text-slate-200">
        <div class="h-16 flex items-center gap-2 px-5 border-b border-slate-800">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-500 text-white font-bold">P</span>
            <span class="font-semibold tracking-wide">POS System</span>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1 text-sm">
            <a href="{{ route('dashboard') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 {{ request()->routeIs('dashboard') ? 'bg-indigo-600 text-white' : 'hover:bg-slate-800' }}">
                <span>Dashboard</span>
            </a>

            <p class="px-3 pt-4 pb-1 text-xs uppercase tracking-wider text-slate-500">Sales</p>
            @foreach ([
                ['POS', '#'],
                ['Orders', '#'],
                ['Customers', '#'],
                ['Tables', '#'],
            ] as [$label, $href])
                <a href="{{ $href }}" class="flex items-center justify-between rounded-lg px-3 py-2 text-slate-400 hover:bg-slate-800">
                    <span>{{ $label }}</span>
                    <span class="text-[10px] rounded bg-slate-800 px-1.5 py-0.5 text-slate-500">soon</span>
                </a>
            @endforeach

            <p class="px-3 pt-4 pb-1 text-xs uppercase tracking-wider text-slate-500">Catalog</p>
            @foreach (['Categories', 'Products', 'Variants'] as $label)
                <a href="#" class="flex items-center justify-between rounded-lg px-3 py-2 text-slate-400 hover:bg-slate-800">
                    <span>{{ $label }}</span>
                    <span class="text-[10px] rounded bg-slate-800 px-1.5 py-0.5 text-slate-500">soon</span>
                </a>
            @endforeach

            <p class="px-3 pt-4 pb-1 text-xs uppercase tracking-wider text-slate-500">Back Office</p>
            @foreach (['Discounts', 'Payments', 'Ingredients', 'Recipes', 'Users & Roles', 'Reports'] as $label)
                <a href="#" class="flex items-center justify-between rounded-lg px-3 py-2 text-slate-400 hover:bg-slate-800">
                    <span>{{ $label }}</span>
                    <span class="text-[10px] rounded bg-slate-800 px-1.5 py-0.5 text-slate-500">soon</span>
                </a>
            @endforeach
        </nav>

        <div class="border-t border-slate-800 px-4 py-3 text-xs text-slate-500">
            POS Backend · v0.1
        </div>
    </aside>

    {{-- Main --}}
    <div class="flex-1 flex flex-col min-w-0">
        <header class="h-16 bg-white border-b border-slate-200 flex items-center justify-between px-4 md:px-6">
            <div>
                <h1 class="text-lg font-semibold text-slate-900">@yield('header', 'Dashboard')</h1>
            </div>

            <div class="flex items-center gap-4">
                @if ($currentUser)
                    <div class="text-right leading-tight hidden sm:block">
                        <p class="text-sm font-medium text-slate-900">{{ $currentUser->full_name }}</p>
                        <p class="text-xs text-slate-500">{{ $currentUser->role?->name ?? 'User' }}</p>
                    </div>
                    <div class="h-9 w-9 rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-semibold">
                        {{ strtoupper(substr($currentUser->full_name, 0, 1)) }}
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                            Logout
                        </button>
                    </form>
                @endif
            </div>
        </header>

        <main class="flex-1 p-4 md:p-6 space-y-6">
            @if (session('status'))
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                    <ul class="list-disc pl-5 space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
