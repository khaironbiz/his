@extends('layouts.app')

@section('title', 'Pendaftaran Pasien (Admisi)')
@section('page_title', 'Admisi — Pendaftaran Pasien (Kamus Data RME Kemenkes)')

@section('content')
<div x-data="{ registerDrawerOpen: {{ $errors->any() ? 'true' : 'false' }}, isNewborn: {{ old('is_newborn') ? 'true' : 'false' }}, domicileSame: {{ old('domicile_same_as_ktp', '1') ? 'true' : 'false' }} }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Daftar Pasien Terdaftar" subtitle="Khusus Petugas Admisi • KMK 1423/2022 &amp; Profil FHIR Patient SATUSEHAT">
        <x-slot:actions>
            <form method="GET" action="{{ route('admission.patient.registrations.index') }}" class="flex items-center gap-2">
                <input
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari No. RM / Nama..."
                    class="h-10 w-48 rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white sm:w-64"
                >
                <x-ui.button type="submit" variant="secondary" class="min-h-[40px] px-3 text-xs">Cari</x-ui.button>
            </form>
            <x-ui.button variant="primary" @click="registerDrawerOpen = true">+ Daftar Pasien Baru</x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">No. RM (MRN)</th>
                        <th class="px-4 py-3">Pasien &amp; Ibu Kandung</th>
                        <th class="px-4 py-3">TTL / JK</th>
                        <th class="px-4 py-3">Status &amp; Identitas</th>
                        <th class="px-4 py-3">Kontak</th>
                        <th class="py-3 pl-4 text-right">Aksi Admisi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($patients as $patient)
                        <tr>
                            <td class="py-3 pr-4 font-mono text-xs font-semibold tabular-nums text-sky-600 dark:text-cyan-400">
                                {{ $patient->mrn }}
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $patient->full_name }}</p>
                                @if ($patient->mother_name)
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Ibu: {{ $patient->mother_name }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                <span class="uppercase">{{ $patient->gender }}</span>
                                @if ($patient->birth_place || $patient->birth_date)
                                    • {{ $patient->birth_place }} <span class="font-mono tabular-nums">{{ $patient->birth_date?->format('d/m/Y') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @if ($patient->is_unknown_identity)
                                        <x-ui.badge variant="critical">Mr./Mrs. X</x-ui.badge>
                                    @endif
                                    @if ($patient->is_newborn)
                                        <x-ui.badge variant="warning">Bayi Baru Lahir</x-ui.badge>
                                    @endif
                                    @if ($patient->nik_hash)
                                        <x-ui.badge variant="verified">NIK</x-ui.badge>
                                    @endif
                                    @foreach ($patient->identifiers->where('system', 'bpjs') as $bpjs)
                                        <x-ui.badge variant="primary">BPJS</x-ui.badge>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-400">
                                {{ $patient->mobile_phone ?: ($patient->contacts->first()?->phone ?? '-') }}
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="flex justify-end gap-1.5">
                                    <a href="{{ route('admission.clinical.encounters.index', ['patient_id' => $patient->id]) }}" class="rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10">
                                        + Kunjungan
                                    </a>
                                    <a href="{{ route('admission.clinical.appointments.index', ['patient_id' => $patient->id]) }}" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                        Booking Slot
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-xs text-slate-500">Belum ada pasien terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer: Pendaftaran Pasien Sesuai Kamus Data RME Kemenkes --}}
    <x-ui.drawer name="registerDrawerOpen" title="Pendaftaran Pasien (RME Kemenkes)">
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admission.patient.registrations.store') }}" class="space-y-4">
            @csrf

            {{-- Status Khusus --}}
            <div class="flex flex-wrap gap-4 rounded-xl bg-slate-50 p-3 text-xs dark:bg-slate-800/60">
                <label class="flex items-center gap-2 font-medium text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="is_newborn" value="1" x-model="isNewborn" class="rounded border-slate-300 text-sky-600">
                    Bayi Baru Lahir (NIK Ibu)
                </label>
                <label class="flex items-center gap-2 font-medium text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="is_unknown_identity" value="1" @checked(old('is_unknown_identity')) class="rounded border-slate-300 text-rose-600">
                    Pasien Tidak Dikenal (IGD)
                </label>
            </div>

            {{-- Identitas Demografi --}}
            <div class="space-y-3">
                <p class="text-xs font-semibold uppercase tracking-wider text-sky-600 dark:text-cyan-400">1. Identitas Umum Pasien</p>
                <input name="full_name" value="{{ old('full_name') }}" required placeholder="Nama Lengkap Pasien *" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <input name="mother_name" value="{{ old('mother_name') }}" placeholder="Nama Ibu Kandung" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">

                <div class="grid grid-cols-2 gap-3">
                    <select name="gender" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="male" @selected(old('gender') === 'male')>Laki-laki</option>
                        <option value="female" @selected(old('gender') === 'female')>Perempuan</option>
                        <option value="other" @selected(old('gender') === 'other')>Lainnya</option>
                        <option value="unknown" @selected(old('gender') === 'unknown')>Tidak Diketahui</option>
                    </select>
                    <input name="birth_place" value="{{ old('birth_place') }}" placeholder="Tempat Lahir" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <input name="birth_date" type="date" value="{{ old('birth_date') }}" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="nik" type="text" inputmode="numeric" maxlength="16" value="{{ old('nik') }}" placeholder="NIK Pasien (16 Digit)" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>

                <div x-show="isNewborn" x-cloak class="grid grid-cols-2 gap-3">
                    <input name="mother_nik" type="text" inputmode="numeric" maxlength="16" value="{{ old('mother_nik') }}" placeholder="NIK Ibu (Wajib Bayi) *" class="block min-h-[42px] w-full rounded-xl border border-amber-400 bg-white px-3 font-mono text-sm tabular-nums dark:bg-slate-950/60 dark:text-white">
                    <input name="multiple_birth_order" type="number" min="1" max="10" value="{{ old('multiple_birth_order') }}" placeholder="Urutan Kembar (opsional)" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <select name="religion_code" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Agama --</option>
                        @foreach ($religions as $code => $label)
                            <option value="{{ $code }}" @selected(old('religion_code') === (string) $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="marital_status_code" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Status Nikah --</option>
                        @foreach ($maritalStatuses as $code => $meta)
                            <option value="{{ $code }}" @selected(old('marital_status_code') === (string) $code)>{{ $meta['label'] }}</option>
                        @endforeach
                    </select>
                    <select name="education_code" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Pendidikan --</option>
                        @foreach ($educations as $code => $label)
                            <option value="{{ $code }}" @selected(old('education_code') === (string) $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="occupation_code" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Pekerjaan --</option>
                        @foreach ($occupations as $code => $label)
                            <option value="{{ $code }}" @selected(old('occupation_code') === (string) $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-3 gap-2">
                    <input name="ethnicity" value="{{ old('ethnicity') }}" placeholder="Suku" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="language_code" value="{{ old('language_code', 'id') }}" placeholder="Bahasa (id)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <select name="citizenship" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="WNI" @selected(old('citizenship', 'WNI') === 'WNI')>WNI</option>
                        <option value="WNA" @selected(old('citizenship') === 'WNA')>WNA</option>
                    </select>
                </div>
            </div>

            {{-- Alamat KTP Kemendagri --}}
            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <p class="text-xs font-semibold uppercase tracking-wider text-sky-600 dark:text-cyan-400">2. Alamat KTP (Kode Wilayah Kemendagri)</p>
                <input name="ktp_address_line" value="{{ old('ktp_address_line') }}" placeholder="Jalan / Blok / No. Rumah" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <div class="grid grid-cols-3 gap-2">
                    <input name="ktp_rt" value="{{ old('ktp_rt') }}" placeholder="RT (001)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="ktp_rw" value="{{ old('ktp_rw') }}" placeholder="RW (002)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="ktp_postal_code" value="{{ old('ktp_postal_code') }}" placeholder="Kode Pos" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input name="ktp_province_code" value="{{ old('ktp_province_code') }}" placeholder="Kode Prov (31)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="ktp_city_code" value="{{ old('ktp_city_code') }}" placeholder="Kode Kab/Kota (3171)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="ktp_district_code" value="{{ old('ktp_district_code') }}" placeholder="Kode Kec (317101)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="ktp_village_code" value="{{ old('ktp_village_code') }}" placeholder="Kode Kel/Desa (3171011001)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <label class="flex items-center gap-2 pt-1 text-xs text-slate-600 dark:text-slate-400">
                    <input type="hidden" name="domicile_same_as_ktp" value="0">
                    <input type="checkbox" name="domicile_same_as_ktp" value="1" x-model="domicileSame" class="rounded border-slate-300 text-sky-600">
                    Alamat domisili sama dengan KTP
                </label>
                <div x-show="!domicileSame" x-cloak class="space-y-2 pt-1">
                    <input name="domicile_address_line" value="{{ old('domicile_address_line') }}" placeholder="Alamat Domisili Saat Ini" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            {{-- Kontak & Penanggung Jawab --}}
            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <p class="text-xs font-semibold uppercase tracking-wider text-sky-600 dark:text-cyan-400">3. Kontak Pasien &amp; Penanggung Jawab</p>
                <div class="grid grid-cols-2 gap-2">
                    <input name="mobile_phone" value="{{ old('mobile_phone') }}" placeholder="No. HP Pasien" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="bpjs_number" value="{{ old('bpjs_number') }}" placeholder="No. Kartu BPJS" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <input name="emergency_contact_name" value="{{ old('emergency_contact_name') }}" placeholder="Nama Kontak Darurat / Penanggung Jawab" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <div class="grid grid-cols-2 gap-2">
                    <input name="emergency_contact_relationship" value="{{ old('emergency_contact_relationship') }}" placeholder="Hubungan (Suami/Istri/Ortu)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="emergency_contact_phone" value="{{ old('emergency_contact_phone') }}" placeholder="Telp Kontak Darurat" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">Daftarkan Pasien &amp; Generate No. RM</x-ui.button>
        </form>
    </x-ui.drawer>
</div>
@endsection
