<x-app-layout>
    <div class="w-full py-6 sm:py-8 px-4 sm:px-6 lg:px-8 animate-fade-in space-y-5 sm:space-y-6">
        {{-- Header Bar --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">Medical Logs</h1>
            </div>
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 sm:gap-3 w-full sm:w-auto">
                <form method="GET" action="{{ route('medical-logs.index') }}" class="flex items-center gap-2 w-full sm:w-auto flex-wrap sm:flex-nowrap">
                    @if(request('filter') && request('filter') !== 'all')
                        <input type="hidden" name="filter" value="{{ request('filter') }}" />
                    @endif
                    <div class="relative inline-flex items-center shrink-0">
                        <svg class="w-4 h-4 text-slate-400 dark:text-slate-400 pointer-events-none absolute left-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <select name="month" onchange="this.form.submit()" aria-label="Filter medical logs by month"
                                class="appearance-none !bg-none pl-9 pr-9 py-2.5 text-xs sm:text-sm bg-white dark:bg-[#0C0D13] border border-slate-200 dark:border-white/[0.12] text-slate-700 dark:text-slate-100 rounded-xl focus:border-[#199CA4] focus:ring-2 focus:ring-[#199CA4]/20 font-semibold cursor-pointer shadow-2xs">
                            <option value="all" {{ ($selectedMonth ?? 'all') === 'all' ? 'selected' : '' }}>All Months</option>
                            @foreach(($availableMonths ?? []) as $mKey => $mLabel)
                                <option value="{{ $mKey }}" {{ ($selectedMonth ?? 'all') === $mKey ? 'selected' : '' }}>{{ $mLabel }}</option>
                            @endforeach
                        </select>
                        <svg class="w-4 h-4 text-slate-500 dark:text-slate-300 pointer-events-none absolute right-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                    <div class="relative flex-1 sm:w-56">
                        <input 
                            name="q" 
                            value="{{ old('q', request('q')) }}" 
                            placeholder="Search pet, breed, or vet..." 
                            class="w-full pl-9 {{ request('q') ? 'pr-8' : 'pr-4' }} py-2.5 bg-white dark:bg-[#0C0D13] border border-slate-200 dark:border-white/[0.08] text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 rounded-xl text-xs sm:text-sm focus:outline-none focus:ring-2 focus:ring-[#199CA4]/20 focus:border-[#199CA4] shadow-2xs transition font-medium" 
                        />
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        @if(request('q'))
                            <a href="{{ route('medical-logs.index', ['filter' => request('filter', 'all'), 'month' => $selectedMonth ?? 'all']) }}" title="Clear search" class="absolute right-2.5 top-3 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                            </a>
                        @endif
                    </div>
                    <button type="submit" class="px-4 sm:px-5 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-white/[0.06] dark:hover:bg-white/[0.1] text-slate-700 dark:text-slate-200 font-bold rounded-xl text-xs sm:text-sm border border-slate-200 dark:border-white/[0.08] shadow-2xs transition-colors cursor-pointer shrink-0">Search</button>
                </form>
                <a href="{{ route('medical-logs.create') }}" class="inline-flex items-center justify-center gap-1.5 px-4 sm:px-5 py-2.5 rounded-xl bg-[#199CA4] hover:bg-[#13787F] text-white text-xs sm:text-sm font-bold shadow-xs transition-all duration-200 shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                    <span>Record Medical Log</span>
                </a>
            </div>
        </div>

        @if(($pendingVetProofsCount ?? 0) > 0)
            <div class="px-4 py-3 bg-amber-500/10 border border-amber-500/20 text-amber-700 dark:text-amber-300 rounded-2xl flex items-center justify-between gap-3 text-xs sm:text-sm font-semibold shadow-2xs">
                <div class="flex items-center gap-2.5">
                    <svg class="w-5 h-5 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>{{ $pendingVetProofsCount }} external vet vaccination & deworming {{ Str::plural('proof', $pendingVetProofsCount) }} awaiting shelter verification.</span>
                </div>
                <a href="{{ route('adopters.reports', ['tab' => 'vet_proofs', 'vet_status' => 'pending']) }}" class="px-3 py-1.5 rounded-xl bg-amber-500 text-white font-bold text-xs hover:bg-amber-600 transition shrink-0 shadow-2xs">
                    Review Queue &rarr;
                </a>
            </div>
        @endif

        @if(session('success'))
            <div class="px-4 py-3 bg-[#199CA4]/10 dark:bg-[#199CA4]/15 border border-[#199CA4]/25 text-[#146970] dark:text-[#41C1CB] rounded-2xl flex items-center gap-2 text-sm font-semibold shadow-2xs">
                <svg class="w-5 h-5 text-[#199CA4] dark:text-[#41C1CB] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        {{-- Compact Filter Pill Tags --}}
        <div class="flex flex-wrap items-center gap-2">
            {{-- Total Clinical Records Pill --}}
            <a href="{{ route('medical-logs.index', array_merge(request()->except('filter', 'page'), ['filter' => 'all'])) }}"
               class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold transition-all duration-200 {{ $filter === 'all' ? 'bg-[#199CA4] text-white border border-[#199CA4] shadow-xs ring-2 ring-[#199CA4]/20' : 'bg-white dark:bg-[#12141C] text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-white/[0.08] hover:border-slate-300 dark:hover:border-white/[0.16]' }}">
                <svg class="w-3.5 h-3.5 {{ $filter === 'all' ? 'text-white' : 'text-[#199CA4] dark:text-[#41C1CB]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>
                <span>Total Logs</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-black leading-none {{ $filter === 'all' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200' }}">{{ $totalLogsCount }}</span>
            </a>

            {{-- Vaccinations Pill --}}
            <a href="{{ route('medical-logs.index', array_merge(request()->except('filter', 'page'), ['filter' => 'vaccination'])) }}"
               class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold transition-all duration-200 {{ $filter === 'vaccination' ? 'bg-[#199CA4] text-white border border-[#199CA4] shadow-xs ring-2 ring-[#199CA4]/20' : 'bg-white dark:bg-[#12141C] text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-white/[0.08] hover:border-slate-300 dark:hover:border-white/[0.16]' }}">
                <svg class="w-3.5 h-3.5 {{ $filter === 'vaccination' ? 'text-white' : 'text-[#199CA4] dark:text-[#41C1CB]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                <span>Vaccinations</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-black leading-none {{ $filter === 'vaccination' ? 'bg-white/20 text-white' : 'bg-[#199CA4]/10 dark:bg-[#199CA4]/15 text-[#15838B] dark:text-[#41C1CB]' }}">{{ $vaccineCount }}</span>
            </a>

            {{-- Dewormings Pill --}}
            <a href="{{ route('medical-logs.index', array_merge(request()->except('filter', 'page'), ['filter' => 'deworming'])) }}"
               class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full text-xs font-bold transition-all duration-200 {{ $filter === 'deworming' ? 'bg-[#4F46E5] text-white border border-[#4F46E5] shadow-xs ring-2 ring-[#4F46E5]/20' : 'bg-white dark:bg-[#12141C] text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-white/[0.08] hover:border-slate-300 dark:hover:border-white/[0.16]' }}">
                <svg class="w-3.5 h-3.5 {{ $filter === 'deworming' ? 'text-white' : 'text-[#4F46E5] dark:text-[#818CF8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/></svg>
                <span>Dewormings</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-black leading-none {{ $filter === 'deworming' ? 'bg-white/20 text-white' : 'bg-[#4F46E5]/10 dark:bg-[#6366F1]/15 text-[#4F46E5] dark:text-[#818CF8]' }}">{{ $dewormingCount }}</span>
            </a>
        </div>

        {{-- Main Container Card --}}
        <div class="bg-white dark:bg-[#12141C] rounded-2xl sm:rounded-3xl shadow-sm dark:shadow-xl dark:shadow-black/40 border border-slate-200/80 dark:border-white/[0.07] overflow-hidden">
            
            {{-- Card Header Bar --}}
            <div class="p-4 sm:p-5 border-b border-slate-100 dark:border-white/[0.06] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-slate-50/50 dark:bg-[#171923]">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-[#199CA4]/10 dark:bg-[#199CA4]/20 text-[#199CA4] dark:text-[#41C1CB] flex items-center justify-center font-bold text-sm shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    </div>
                    <div>
                        <h2 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white">Clinical & Immunization Registry</h2>
                        <p class="text-[11px] text-slate-400 dark:text-slate-500 font-medium">Registry of verified vaccinations and routine parasite prevention</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 text-xs font-semibold">
                    <span class="text-[11px] text-slate-600 dark:text-slate-300 font-extrabold bg-slate-100 dark:bg-white/[0.06] px-3 py-1 rounded-full border border-slate-200 dark:border-white/[0.08]">
                        Showing {{ $logs->total() }} {{ $filter === 'vaccination' ? 'Vaccination' : ($filter === 'deworming' ? 'Deworming' : 'Total') }} {{ Str::plural('Record', $logs->total()) }}{{ ($selectedMonth ?? 'all') !== 'all' ? ' in ' . $selectedMonthLabel : '' }}
                    </span>
                    @if($filter !== 'all' || ($selectedMonth ?? 'all') !== 'all')
                        <a href="{{ route('medical-logs.index', array_filter(['q' => request('q')])) }}" class="text-[11px] font-bold text-[#199CA4] dark:text-[#41C1CB] hover:underline ms-1">
                            Reset filter
                        </a>
                    @endif
                </div>
            </div>

            {{-- 1. Mobile Feed Presentation (< md screens) --}}
            <div class="block md:hidden divide-y divide-slate-100 dark:divide-white/[0.06]">
                @php $mobileCurrentMonthKey = null; @endphp
                @forelse($logs as $log)
                    @php
                        $logMonthKey = $log->date ? $log->date->format('Y-m') : ($log->created_at?->format('Y-m') ?? 'unknown');
                        $logMonthLabel = $log->date ? $log->date->format('F Y') : ($log->created_at?->format('F Y') ?? 'Undated');
                        $logMonthTotal = $monthGroupCounts[$logMonthKey] ?? 0;
                    @endphp
                    @if($logMonthKey !== $mobileCurrentMonthKey)
                        @php $mobileCurrentMonthKey = $logMonthKey; @endphp
                        <div class="px-4 py-2 bg-slate-50/90 dark:bg-[#171923] flex items-center justify-between gap-2">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">{{ $logMonthLabel }}</span>
                            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400">{{ $logMonthTotal }} {{ Str::plural('record', $logMonthTotal) }}</span>
                        </div>
                    @endif
                    @php
                        if ($log->category === 'vaccination') {
                            $badgeStyle = 'bg-[#199CA4]/10 dark:bg-[#199CA4]/15 text-[#15838B] dark:text-[#41C1CB] border-[#199CA4]/25';
                            $dotStyle = 'bg-[#199CA4] dark:bg-[#41C1CB]';
                        } elseif ($log->category === 'deworming') {
                            $badgeStyle = 'bg-[#4F46E5]/10 dark:bg-[#6366F1]/15 text-[#4338CA] dark:text-[#A5B4FC] border-[#4F46E5]/25 dark:border-[#6366F1]/30';
                            $dotStyle = 'bg-[#4F46E5] dark:bg-[#818CF8]';
                        } else {
                            $badgeStyle = 'bg-slate-100 dark:bg-white/[0.06] text-slate-700 dark:text-slate-300 border-slate-200/80 dark:border-white/[0.08]';
                            $dotStyle = null;
                        }
                    @endphp
                    <div class="p-4 space-y-3 hover:bg-slate-50/50 dark:hover:bg-[#161822] transition-colors">
                        {{-- Top Row: Pet Photo, Pet Name & Category Badge --}}
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5 min-w-0">
                                @if($log->pet?->photo_path)
                                    <img src="{{ asset('storage/'.ltrim($log->pet->photo_path, '/')) }}" alt="{{ $log->pet->name }}" class="w-9 h-9 rounded-xl object-cover border border-slate-200 dark:border-slate-700 shrink-0" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                    <div class="hidden w-9 h-9 rounded-xl bg-[#199CA4]/10 text-[#199CA4] items-center justify-center font-bold text-xs shrink-0">#{{ $log->pet->id }}</div>
                                @else
                                    <div class="w-9 h-9 rounded-xl bg-[#199CA4]/10 text-[#199CA4] flex items-center justify-center font-bold text-xs shrink-0">#{{ $log->pet_id }}</div>
                                @endif
                                <div class="min-w-0">
                                    <a href="{{ route('pets.show', $log->pet_id) }}" class="font-extrabold text-slate-900 dark:text-white hover:text-[#199CA4] truncate block text-xs sm:text-sm">
                                        {{ $log->pet->name ?? ('Pet no. ' . $log->pet_id) }}
                                    </a>
                                    <p class="text-[10px] text-slate-400 truncate">{{ ucfirst($log->pet->type ?? 'Pet') }} &bull; {{ $log->pet->breed ?? 'Mixed' }}</p>
                                </div>
                            </div>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border shrink-0 {{ $badgeStyle }}">
                                @if($dotStyle)
                                    <span class="w-1.5 h-1.5 rounded-full {{ $dotStyle }}"></span>
                                @endif
                                <span>{{ ucfirst(str_replace('_', ' ', $log->category)) }}</span>
                            </span>
                        </div>

                        {{-- Details Grid (3 columns, no due date indicators) --}}
                        <div class="grid grid-cols-3 gap-2 text-[11px] bg-slate-50 dark:bg-white/[0.02] p-2.5 rounded-xl border border-slate-100 dark:border-white/[0.04]">
                            <div>
                                <span class="text-slate-400 block text-[10px] font-medium">Date Given:</span>
                                <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $log->date->format('M d, Y') }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] font-medium">Medication:</span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 truncate block">{{ $log->vaccine_name ?: ($log->category === 'vaccination' ? 'Core Vaccine' : 'Routine Dose') }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[10px] font-medium">Administered By:</span>
                                <span class="font-medium text-slate-600 dark:text-slate-400 truncate block">
                                    {{ $log->administered_by ?: ($log->creator?->name ?? 'Shelter Clinician') }}
                                    <span class="text-[10px] text-slate-400 font-normal">({{ $log->administered_role_label }})</span>
                                </span>
                            </div>
                        </div>

                        @if($log->is_external)
                            <div class="px-2.5 py-1.5 text-[11px] bg-slate-50 dark:bg-white/[0.02] rounded-xl border border-slate-100 dark:border-white/[0.04] flex items-center justify-between gap-2 flex-wrap">
                                <span class="text-slate-600 dark:text-slate-300 font-medium">
                                    Vet: {{ $log->clinic_name ?: 'Private Clinic' }} (Verified{{ $log->verifier ? ' by ' . $log->verifier->name . ' (' . ucfirst($log->verifier->role ?? 'Staff') . ')' : '' }})
                                </span>
                                @if($log->proof_photo_url)
                                    <a href="{{ $log->proof_photo_url }}" target="_blank" class="font-bold text-[#199CA4] hover:underline text-[10px]">View Proof &rarr;</a>
                                @endif
                            </div>
                        @endif

                        {{-- Touch-Friendly Actions Row --}}
                        <div class="flex items-center gap-2 pt-1">
                            <a href="{{ route('medical-logs.edit', $log) }}"
                                class="flex-1 py-2 text-center rounded-xl border border-slate-200 dark:border-white/[0.08] bg-white dark:bg-[#171923] text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-[#1D1F2C] font-bold text-xs transition shadow-2xs">
                                Edit
                            </a>
                            @if(Auth::user()?->role === 'admin')
                                <button 
                                    type="button" 
                                    data-title='Delete "<strong>Medical Log for {{ $log->pet->name ?? ('Pet no. ' . $log->pet_id) }}</strong>"?'
                                    data-message="This action cannot be undone."
                                    data-action="{{ route('medical-logs.destroy', $log) }}"
                                    data-confirm-text="Delete"
                                    data-method="DELETE"
                                    onclick="openConfirmModal(this.dataset)"
                                    class="px-3.5 py-2 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 font-bold hover:bg-rose-100 dark:hover:bg-rose-900/60 transition text-xs cursor-pointer"
                                >
                                    Delete
                                </button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-8 sm:p-12 text-center text-slate-400 dark:text-slate-500">
                        <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-white/[0.04] text-slate-400 flex items-center justify-center mx-auto mb-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </div>
                        <p class="font-extrabold text-sm text-slate-700 dark:text-slate-200 mb-1">No medical log records found</p>
                        <p class="text-xs text-slate-400 dark:text-slate-500">Try switching filter tabs or click "Record Medical Log" to record a new clinical entry.</p>
                    </div>
                @endforelse
            </div>

            {{-- 2. Desktop High-Density Data Table (>= md screens) --}}
            <div class="hidden md:block overflow-x-auto">
                <table class="min-w-full text-left border-collapse">
                    <thead class="bg-slate-50/80 dark:bg-[#171923] border-b border-slate-200/80 dark:border-white/[0.06]">
                        <tr>
                            <th class="px-6 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Pet Information</th>
                            <th class="px-6 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Medication / Vaccine</th>
                            <th class="px-6 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Date Administered</th>
                            <th class="px-6 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">Administered By</th>
                            <th class="px-6 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-400 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @php $desktopCurrentMonthKey = null; @endphp
                        @forelse($logs as $log)
                            @php
                                $logMonthKey = $log->date ? $log->date->format('Y-m') : ($log->created_at?->format('Y-m') ?? 'unknown');
                                $logMonthLabel = $log->date ? $log->date->format('F Y') : ($log->created_at?->format('F Y') ?? 'Undated');
                                $logMonthTotal = $monthGroupCounts[$logMonthKey] ?? 0;
                            @endphp
                            @if($logMonthKey !== $desktopCurrentMonthKey)
                                @php $desktopCurrentMonthKey = $logMonthKey; @endphp
                                <tr class="bg-slate-50/90 dark:bg-[#171923]/80">
                                    <td colspan="5" class="px-6 py-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                                {{ $logMonthLabel }}
                                            </span>
                                            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 bg-white dark:bg-[#12141C] px-2 py-0.5 rounded-full border border-slate-200/80 dark:border-white/[0.08]">
                                                {{ $logMonthTotal }} {{ Str::plural('record', $logMonthTotal) }}
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                            @php
                                if ($log->category === 'vaccination') {
                                    $badgeStyle = 'bg-[#199CA4]/10 dark:bg-[#199CA4]/15 text-[#15838B] dark:text-[#41C1CB] border-[#199CA4]/25';
                                    $dotStyle = 'bg-[#199CA4] dark:bg-[#41C1CB]';
                                    $fallbackMed = 'Core Vaccination';
                                } elseif ($log->category === 'deworming') {
                                    $badgeStyle = 'bg-[#4F46E5]/10 dark:bg-[#6366F1]/15 text-[#4338CA] dark:text-[#A5B4FC] border-[#4F46E5]/25 dark:border-[#6366F1]/30';
                                    $dotStyle = 'bg-[#4F46E5] dark:bg-[#818CF8]';
                                    $fallbackMed = 'Routine Deworming';
                                } else {
                                    $badgeStyle = 'bg-slate-100 dark:bg-white/[0.06] text-slate-700 dark:text-slate-300 border-slate-200/80 dark:border-white/[0.08]';
                                    $dotStyle = null;
                                    $fallbackMed = 'General Treatment';
                                }
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-[#181A24] transition-colors text-xs sm:text-sm">
                                {{-- 1. Pet Information --}}
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        @if($log->pet?->photo_path)
                                            <img src="{{ asset('storage/'.ltrim($log->pet->photo_path, '/')) }}" alt="{{ $log->pet->name }}" class="w-10 h-10 rounded-xl object-cover border border-slate-200 dark:border-slate-700 shrink-0" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                            <div class="hidden w-10 h-10 rounded-xl bg-[#199CA4]/10 text-[#199CA4] items-center justify-center font-bold text-xs shrink-0">#{{ $log->pet->id }}</div>
                                        @else
                                            <div class="w-10 h-10 rounded-xl bg-[#199CA4]/10 text-[#199CA4] flex items-center justify-center font-bold text-xs shrink-0">#{{ $log->pet_id }}</div>
                                        @endif
                                        <div>
                                            <div class="flex items-center gap-1.5">
                                                <a href="{{ route('pets.show', $log->pet_id) }}" class="font-extrabold text-slate-900 dark:text-white hover:text-[#199CA4] dark:hover:text-[#41C1CB] hover:underline">
                                                    {{ $log->pet->name ?? ('Pet no. ' . $log->pet_id) }}
                                                </a>
                                                <span class="text-[10px] font-mono text-slate-400">#PET-{{ str_pad((string)$log->pet_id, 4, '0', STR_PAD_LEFT) }}</span>
                                            </div>
                                            <p class="text-[11px] text-slate-400 dark:text-slate-500 font-medium mt-0.5">
                                                {{ ucfirst($log->pet->type ?? 'Pet') }} &bull; {{ $log->pet->breed ?? 'Mixed Breed' }}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                {{-- 2. Medication / Vaccine --}}
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex flex-col gap-1">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold border w-fit {{ $badgeStyle }}">
                                                @if($dotStyle)
                                                    <span class="w-1.5 h-1.5 rounded-full {{ $dotStyle }}"></span>
                                                @endif
                                                <span>{{ ucfirst(str_replace('_', ' ', $log->category)) }}</span>
                                            </span>
                                            @if($log->is_external)
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-violet-50 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300 border border-violet-200 dark:border-violet-800/50">
                                                    {{ $log->clinic_name ? 'Vet: '.$log->clinic_name : 'External Vet' }}
                                                </span>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/50">
                                                    Verified
                                                </span>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-slate-800 dark:text-slate-200 text-xs">
                                                {{ $log->vaccine_name ?: $fallbackMed }}
                                            </span>
                                            @if($log->proof_photo_url)
                                                <a href="{{ $log->proof_photo_url }}" target="_blank" title="View Vet Record Proof" class="inline-flex items-center gap-1 text-[11px] text-[#199CA4] hover:text-[#13787F] dark:text-[#41C1CB] font-bold hover:underline">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                                    Proof
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                {{-- 3. Date Administered --}}
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="font-semibold text-slate-800 dark:text-slate-200 block">{{ $log->date->format('M d, Y') }}</span>
                                    <span class="text-[11px] text-slate-400 font-medium">{{ $log->date->diffForHumans() }}</span>
                                </td>

                                {{-- 4. Administered By --}}
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <div class="w-6 h-6 rounded-full bg-slate-100 dark:bg-white/[0.08] text-slate-600 dark:text-slate-300 flex items-center justify-center font-bold text-[10px] shrink-0">
                                            {{ strtoupper(substr($log->administered_by ?: ($log->creator?->name ?? 'S'), 0, 1)) }}
                                        </div>
                                        <div>
                                            <span class="font-medium text-slate-700 dark:text-slate-300 block text-xs">
                                                {{ $log->administered_by ?: ($log->creator?->name ?? 'Shelter Clinician') }}
                                            </span>
                                            <span class="text-[10px] text-slate-400 font-medium block">{{ $log->administered_role_label }}</span>
                                            @if($log->is_external && $log->verifier)
                                                <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold block mt-0.5"
                                                      @if($log->verified_at) title="Verified on {{ $log->verified_at->format('M d, Y h:i A') }}" @endif>
                                                    Verified by {{ $log->verifier->name }} ({{ ucfirst($log->verifier->role ?? 'Staff') }})
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                {{-- 5. Actions --}}
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('medical-logs.edit', $log) }}" 
                                            class="px-3.5 py-1.5 text-center rounded-xl border border-slate-200 dark:border-white/[0.08] bg-white dark:bg-[#171923] text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-[#1D1F2C] font-bold transition text-xs shadow-2xs inline-block">
                                            Edit
                                        </a>
                                        @if(Auth::user()?->role === 'admin')
                                            <button 
                                                type="button" 
                                                data-title='Delete "<strong>Medical Log for {{ $log->pet->name ?? ('Pet no. ' . $log->pet_id) }}</strong>"?'
                                                data-message="This action cannot be undone."
                                                data-action="{{ route('medical-logs.destroy', $log) }}"
                                                data-confirm-text="Delete"
                                                data-method="DELETE"
                                                onclick="openConfirmModal(this.dataset)"
                                                class="px-3.5 py-1.5 text-center rounded-xl border border-slate-200 dark:border-white/[0.08] bg-white dark:bg-[#171923] text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white hover:bg-slate-50 dark:hover:bg-[#1D1F2C] font-bold transition text-xs cursor-pointer"
                                            >
                                                Delete
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-16 text-center text-slate-400 dark:text-slate-500">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </div>
                                    <p class="font-bold text-sm text-slate-700 dark:text-slate-200">No medical log records found</p>
                                    <p class="text-xs text-slate-400 mt-1">Try switching filter tabs or click "Record Medical Log" to record a new clinical entry.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Footer Pagination --}}
            <div class="p-4 border-t border-slate-100 dark:border-white/[0.06] bg-slate-50/50 dark:bg-[#171923]">
                <div class="flex flex-col sm:flex-row items-center justify-between gap-3 text-center sm:text-left">
                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                        Showing {{ $logs->firstItem() ?? 0 }} to {{ $logs->lastItem() ?? 0 }} of {{ $logs->total() }} entries
                    </p>
                    <div class="w-full sm:w-auto flex justify-center">
                        {{ $logs->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>