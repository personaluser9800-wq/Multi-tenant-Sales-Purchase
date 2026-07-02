@php
    $statusValue = (string) ($status ?? 'active');
    $statusLabel = $badgeLabel ?? str($statusValue)->replace('_', ' ')->title();
    $statusClasses = match ($statusValue) {
        'active' => 'border-green-200 bg-green-50 text-green-700',
        'grace' => 'border-amber-200 bg-amber-50 text-amber-800',
        'locked', 'blocked' => 'border-red-200 bg-red-50 text-red-700',
        'pending', 'pending_payment' => 'border-indigo-200 bg-indigo-50 text-indigo-700',
        'paid', 'approved' => 'border-green-200 bg-green-50 text-green-700',
        'rejected' => 'border-slate-200 bg-slate-100 text-slate-600',
        'no_expiry' => 'border-slate-200 bg-slate-50 text-slate-600',
        default => 'border-slate-200 bg-slate-50 text-slate-600',
    };
@endphp

<span class="inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-bold {{ $statusClasses }}">
    {{ $statusLabel }}
</span>
