@extends('layouts.app')

@section('title', 'Gudang Farmasi — Stock Opname & Berita Acara')
@section('page_title', 'Gudang Farmasi — Stock Opname & Berita Acara Stock Opname')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Stock Opname">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Pelaksanaan Stock Opname Baru" subtitle="Setiap pelaksanaan Stock Opname otomatis menerbitkan Nomor Berita Acara resmi">
        @if ($batches->isEmpty())
            <p class="py-4 text-xs text-slate-500">Belum ada stok batch di {{ $warehouse->name }}. Lakukan penerimaan barang (GRN) terlebih dahulu.</p>
        @else
            <form method="POST" action="{{ route('gudang_farmasi.procurement.opnames.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">

                <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tanggal Opname</label>
                        <input type="date" name="opname_date" required value="{{ now()->toDateString() }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Saksi 1 / Ketua Tim</label>
                        <input type="text" name="witness_1_name" required placeholder="Nama Saksi 1"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Saksi 2 (Opsional)</label>
                        <input type="text" name="witness_2_name" placeholder="Nama Saksi 2"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Mengetahui / Ka. Instalasi</label>
                        <input type="text" name="supervisor_name" required placeholder="Nama Kepala Instalasi Farmasi"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Judul Berita Acara</label>
                        <input type="text" name="ba_title" value="Berita Acara Stock Opname Perbekalan Farmasi"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan Umum / Dasar Penyesuaian</label>
                        <input type="text" name="adjustment_notes" placeholder="Hasil pemeriksaan fisik berkala akhir bulan"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-500 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                <th class="px-3 py-2 font-medium">Perbekalan</th>
                                <th class="px-3 py-2 font-medium">Batch / ED</th>
                                <th class="px-3 py-2 text-right font-medium">Stok Sistem</th>
                                <th class="px-3 py-2 text-right font-medium">Stok Fisik</th>
                                <th class="px-3 py-2 font-medium">Keterangan Selisih</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($batches as $idx => $batch)
                                <tr>
                                    <td class="px-3 py-2 font-medium text-slate-900 dark:text-white">
                                        {{ $batch->item?->name }}
                                        <input type="hidden" name="entries[{{ $idx }}][stock_batch_id]" value="{{ $batch->id }}">
                                    </td>
                                    <td class="px-3 py-2 font-mono text-slate-600 dark:text-slate-300">
                                        {{ $batch->batch_number }}
                                        @if ($batch->expired_date)
                                            · ED {{ $batch->expired_date->format('d/m/Y') }}
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                        {{ number_format((float) $batch->qty_on_hand, 2, ',', '.') }}
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        <input type="number" step="0.01" min="0" name="entries[{{ $idx }}][physical_qty]"
                                               value="{{ $batch->qty_on_hand }}" required
                                               class="w-28 rounded-lg border border-slate-300 bg-white px-2 py-1 text-right font-mono text-xs tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    </td>
                                    <td class="px-3 py-2">
                                        <input type="text" name="entries[{{ $idx }}][notes]" placeholder="Sesuai / rusak / hilang"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="finalize_immediately" value="1" class="rounded border-slate-300">
                        Langsung finalisasi & sesuaikan stok sistem sesuai hasil fisik
                    </label>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                        Simpan Stock Opname & Terbitkan Berita Acara
                    </button>
                </div>
            </form>
        @endif
    </x-ui.card>

    <x-ui.card title="Daftar Berita Acara Stock Opname" subtitle="Riwayat stock opname Gudang Farmasi">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">No. Berita Acara</th>
                        <th class="py-2 pr-3 font-medium">Tanggal</th>
                        <th class="py-2 pr-3 font-medium">Pelaksana & Saksi</th>
                        <th class="py-2 pr-3 font-medium">Status</th>
                        <th class="py-2 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($opnames as $op)
                        <tr>
                            <td class="py-2.5 pr-3 font-mono font-semibold text-slate-900 dark:text-white">
                                {{ $op->ba_number }}
                                <div class="text-[11px] font-normal text-slate-500">{{ $op->opname_number }}</div>
                            </td>
                            <td class="py-2.5 pr-3 font-mono text-slate-700 dark:text-slate-300">{{ $op->opname_date?->format('d M Y') }}</td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                <div>Pelaksana: {{ $op->conductor?->name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500">Saksi: {{ $op->witness_1_name }}{{ $op->witness_2_name ? ', '.$op->witness_2_name : '' }} · Mengetahui: {{ $op->supervisor_name }}</div>
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$op->isFinalized() ? 'verified' : 'warning'">{{ strtoupper($op->status) }}</x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <a href="{{ route('gudang_farmasi.procurement.opnames.berita_acara', $op) }}"
                                   class="inline-flex items-center rounded-lg border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 hover:bg-sky-100 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300">
                                    Lihat Berita Acara
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-slate-500">Belum ada berita acara stock opname.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
