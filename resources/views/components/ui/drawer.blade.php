@props([
    'name' => 'drawerOpen',
    'title' => 'Detail',
    'subtitle' => null,
])

<div
    x-show="{{ $name }}"
    x-cloak
    class="fixed inset-0 z-50 flex justify-end"
    role="dialog"
    aria-modal="true"
>
    <div
        x-show="{{ $name }}"
        x-transition.opacity.duration.150ms
        @click="{{ $name }} = false"
        class="fixed inset-0 bg-slate-950/50 backdrop-blur-xs"
    ></div>

    <div
        x-show="{{ $name }}"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="relative z-10 flex h-full w-full max-w-full flex-col border-l border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900 sm:max-w-xl"
    >
        <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div class="min-w-0">
                <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $title }}</h3>
                @if ($subtitle)
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>
                @endif
            </div>
            <button
                type="button"
                @click="{{ $name }} = false"
                class="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
                aria-label="Tutup panel"
            >
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto p-5">
            {{ $slot }}
        </div>
    </div>
</div>
