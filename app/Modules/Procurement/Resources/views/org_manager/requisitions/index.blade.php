@extends('layouts.app')

@section('title', 'Approval PR Unit — Manager Organisasi')
@section('page_title', 'Approval Usulan Pembelian (PR) Unit Kelolaan')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if (! $hasApproveCapability)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            Penugasan Manager Organisasi Anda saat ini belum mengaktifkan delegasi <strong>Approval PR Pengadaan Unit</strong>. Hubungi Admin RS jika diperlukan.
        </div>
    @endif

    <x-ui.card title="Daftar Usulan Pembelian (PR) Unit" subtitle="Hanya menampilkan PR yang berasal dari organisasi yang Anda kelola dengan delegasi Approve PR">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Nomor PR &amp; Gudang</th>
                        <th class="px-4 py-3">Prioritas &amp; Item</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="py-3 pl-4 text-right">Keputusan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($requisitions as $pr)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-mono font-semibold text-sky-600 dark:text-cyan-400">{{ $pr->pr_number }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $pr->warehouse?->name ?? '-' }} • {{ $pr->created_at?->format('Y-m-d H:i') }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <p class="font-medium uppercase">{{ $pr->priority }} • {{ $pr->items->count() }} item</p>
                                @if ($pr->notes)
                                    <p class="text-slate-500 dark:text-slate-400">{{ $pr->notes }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$pr->status === 'approved' ? 'verified' : ($pr->status === 'rejected' ? 'alert' : 'warn')">
                                    {{ $pr->statusLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                @if (in_array($pr->status, ['draft', 'submitted'], true))
                                    <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                        <form method="POST" action="{{ route('org_manager.procurement.requisitions.approve', $pr) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="cursor-pointer rounded-lg border border-emerald-300 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-300">
                                                Setujui PR
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('org_manager.procurement.requisitions.reject', $pr) }}" class="inline-flex items-center gap-1">
                                            @csrf
                                            <input name="rejected_reason" required placeholder="Alasan tolak..." class="w-36 rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                            <button type="submit" class="cursor-pointer rounded-lg border border-rose-300 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300">
                                                Tolak
                                            </button>
                                        </form>
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">Selesai diproses</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-xs text-slate-400">Tidak ada Usulan Pembelian (PR) dalam cakupan approval Anda.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
