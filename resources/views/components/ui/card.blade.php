@props([
    'title' => null,
    'subtitle' => null,
    'padding' => true,
])

<section data-his-card {{ $attributes->merge([
    'class' => 'rounded-2xl border border-slate-200/80 bg-white shadow-xs transition-colors duration-150 dark:border-slate-800 dark:bg-slate-900/80',
]) }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/70 px-5 py-3.5 dark:border-slate-800">
            <div>
                @if ($title)
                    <h2 class="text-sm font-semibold tracking-tight text-slate-900 dark:text-slate-100">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    <div @class(['p-5' => $padding])>
        {{ $slot }}
    </div>
</section>
