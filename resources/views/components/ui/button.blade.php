@props([
    'variant' => 'primary',
    'type' => 'button',
])

@php
    $styles = match ($variant) {
        'primary' => 'bg-sky-600 text-white hover:bg-sky-500 focus-visible:outline-sky-500 dark:bg-cyan-500 dark:text-slate-950 dark:hover:bg-cyan-400',
        'danger' => 'bg-rose-600 text-white hover:bg-rose-500 focus-visible:outline-rose-500',
        'ghost' => 'bg-transparent text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800',
        default => 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800/80 dark:text-slate-200 dark:hover:bg-slate-800',
    };
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->merge([
        'class' => "inline-flex min-h-[40px] cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-medium transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 disabled:pointer-events-none disabled:opacity-50 {$styles}",
    ]) }}
>
    {{ $slot }}
</button>
