@props([
    'level' => 'critical',
    'title' => 'Peringatan Klinis',
])

@php
    $styles = match ($level) {
        'warning' => 'border-amber-300/80 bg-amber-50/90 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200',
        'info' => 'border-sky-300/80 bg-sky-50/90 text-sky-900 dark:border-sky-500/40 dark:bg-sky-500/10 dark:text-sky-200',
        default => 'border-rose-300/80 bg-rose-50/90 text-rose-900 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-200',
    };
@endphp

<div role="alert" {{ $attributes->merge(['class' => "flex items-start gap-3 rounded-xl border px-4 py-3 text-sm {$styles}"]) }}>
    <svg class="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
    </svg>
    <div class="min-w-0 flex-1">
        <p class="font-semibold">{{ $title }}</p>
        <div class="mt-0.5 text-xs opacity-90">{{ $slot }}</div>
    </div>
</div>
