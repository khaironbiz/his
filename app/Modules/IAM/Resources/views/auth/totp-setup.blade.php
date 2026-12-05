@extends('layouts.app')

@section('title', 'Aktivasi Google Authenticator')
@section('page_title', 'Aktivasi Google Authenticator (TOTP)')

@section('content')
<div class="mx-auto max-w-xl space-y-5">
    <x-ui.card title="Hubungkan Google Authenticator" subtitle="Tambahkan kode rahasia berikut ke aplikasi Google Authenticator di perangkat Anda.">
        <div class="space-y-4">
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/60">
                <p class="text-xs text-slate-500 dark:text-slate-400">Secret Key (Base32 — Manual Entry)</p>
                <p class="mt-1 select-all font-mono text-base font-semibold tracking-wider text-sky-600 dark:text-cyan-400">{{ $secret }}</p>
                <p class="mt-2 break-all font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $provisioningUri }}</p>
            </div>

            @if ($errors->any())
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('auth.totp.confirm') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="otp" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Masukkan 6-Digit Kode OTP Saat Ini</label>
                    <input
                        id="otp"
                        name="otp"
                        type="text"
                        inputmode="numeric"
                        maxlength="6"
                        required
                        placeholder="000000"
                        class="mt-1.5 block min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 font-mono text-base tracking-[0.35em] tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <x-ui.button type="submit" variant="primary" class="w-full">
                    Konfirmasi &amp; Aktifkan Authenticator
                </x-ui.button>
            </form>
        </div>
    </x-ui.card>
</div>
@endsection
