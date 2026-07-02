@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <section class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-4">
                <div class="app-page-heading">
                    <h1 class="app-page-title text-2xl font-semibold text-gray-900">Procurement Notices</h1>
                    <p class="app-page-subtitle mt-1 text-sm text-gray-500">Choose a Nepali date range, then search to load stored procurement notices.</p>
                </div>

                <form method="GET" action="{{ route('procurement.index') }}" class="app-filter-card sales-purchase-search-grid">
                    <div>
                        <label for="source_key" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">Municipality</label>
                        <select id="source_key" name="source_key" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
                            <option value="">All municipalities</option>
                            @foreach ($sources as $source)
                                <option value="{{ $source['key'] }}" @selected(($filters['source_key'] ?? null) === $source['key'])>{{ $source['municipality_name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    @include('partials.bs-date-selector', ['name' => 'from_date_bs', 'label' => 'From BS Date', 'value' => $filters['from_date_bs'] ?? null])
                    @include('partials.bs-date-selector', ['name' => 'to_date_bs', 'label' => 'To BS Date', 'value' => $filters['to_date_bs'] ?? null])
                    <div class="flex flex-wrap items-center gap-3 md:pb-0.5">
                        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Search</button>
                        <a href="{{ route('procurement.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Reset</a>
                    </div>
                </form>
            </div>
        </section>

        <section class="space-y-4">
            @forelse ($notices as $notice)
                <article class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex rounded-full bg-indigo-50 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-indigo-700">{{ $notice->municipality_name }}</span>
                                <span class="text-xs text-gray-500">{{ optional($notice->published_on)->format('d M Y') ?? $notice->first_seen_at?->format('d M Y') }}</span>
                            </div>
                            <h2 class="mt-3 text-lg font-semibold text-gray-900">{{ $notice->title }}</h2>
                            @if ($notice->excerpt)
                                <p class="mt-2 text-sm leading-6 text-gray-600">{{ $notice->excerpt }}</p>
                            @endif
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            <a href="{{ $notice->notice_url }}" target="_blank" rel="noreferrer" class="inline-flex items-center rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 transition hover:border-indigo-300 hover:bg-indigo-100">Open Notice</a>
                            @if ($notice->document_url)
                                <a href="{{ $notice->document_url }}" target="_blank" rel="noreferrer" class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700 transition hover:border-gray-400 hover:bg-gray-50">Open PDF</a>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="app-mobile-empty rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
                    {{ $hasSearched ? 'No procurement notices match the selected filters yet.' : 'Pick a Nepali date range and click Search to load procurement notices.' }}
                </div>
            @endforelse
        </section>

        @if ($hasSearched && $notices->hasPages())
            <div class="app-panel rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
                {{ $notices->links() }}
            </div>
        @endif
    </div>
@endsection
