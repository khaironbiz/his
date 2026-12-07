<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Database\Seeder;

final class ProfessionSeeder extends Seeder
{
    /**
     * Default Indonesian hospital professions (PPA & non-clinical staff).
     *
     * @var list<array{code: string, name: string, is_clinical: bool, fhir_code: ?string, description: string}>
     */
    private const DEFAULT_PROFESSIONS = [
        [
            'code' => 'DR-UMUM',
            'name' => 'Dokter Umum',
            'is_clinical' => true,
            'fhir_code' => 'doctor',
            'description' => 'Dokter pelayanan medis umum (IGD, Rawat Jalan, Rawat Inap)',
        ],
        [
            'code' => 'DR-SP',
            'name' => 'Dokter Spesialis',
            'is_clinical' => true,
            'fhir_code' => 'doctor',
            'description' => 'Dokter Penanggung Jawab Pelayanan (DPJP) spesialis & subspesialis',
        ],
        [
            'code' => 'DRG',
            'name' => 'Dokter Gigi',
            'is_clinical' => true,
            'fhir_code' => 'doctor',
            'description' => 'Pelayanan kesehatan gigi dan mulut',
        ],
        [
            'code' => 'PRW',
            'name' => 'Perawat',
            'is_clinical' => true,
            'fhir_code' => 'nurse',
            'description' => 'Asuhan keperawatan (SDKI/SLKI/SIKI) & observasi klinis',
        ],
        [
            'code' => 'BDN',
            'name' => 'Bidan',
            'is_clinical' => true,
            'fhir_code' => 'nurse',
            'description' => 'Asuhan kebidanan maternal & neonatal',
        ],
        [
            'code' => 'APT',
            'name' => 'Apoteker',
            'is_clinical' => true,
            'fhir_code' => 'pharmacist',
            'description' => 'Pelayanan kefarmasian klinis, telaah resep, & dispensing obat',
        ],
        [
            'code' => 'TTK',
            'name' => 'Tenaga Teknis Kefarmasian',
            'is_clinical' => true,
            'fhir_code' => 'pharmacist',
            'description' => 'Dukungan penyiapan obat, logistik farmasi, & peracikan',
        ],
        [
            'code' => 'GIZI',
            'name' => 'Nutrisionis / Dietisien',
            'is_clinical' => true,
            'fhir_code' => 'dietitian',
            'description' => 'Asuhan gizi klinis (ADIME) & manajemen diet pasien',
        ],
        [
            'code' => 'FISIO',
            'name' => 'Fisioterapis',
            'is_clinical' => true,
            'fhir_code' => 'physiotherapist',
            'description' => 'Rehabilitasi medik & terapi fisik pasien',
        ],
        [
            'code' => 'ATLM',
            'name' => 'Ahli Teknologi Laboratorium Medik',
            'is_clinical' => true,
            'fhir_code' => 'lab-tech',
            'description' => 'Pemeriksaan & validasi teknis laboratorium klinis',
        ],
        [
            'code' => 'RAD',
            'name' => 'Radiografer',
            'is_clinical' => true,
            'fhir_code' => 'radiographer',
            'description' => 'Pelayanan pencitraan diagnostik radiologi',
        ],
        [
            'code' => 'PMIK',
            'name' => 'Perekam Medis & Informasi Kesehatan',
            'is_clinical' => false,
            'fhir_code' => null,
            'description' => 'Pengelolaan rekam medis, koding ICD-10/ICD-9-CM, & pelaporan RS',
        ],
        [
            'code' => 'ADM',
            'name' => 'Administrasi & Manajemen RS',
            'is_clinical' => false,
            'fhir_code' => null,
            'description' => 'Staf admisi, kasir, akuntansi, pengadaan, & administrasi rumah sakit',
        ],
    ];

    public function run(): void
    {
        $tenant = Tenant::query()->where('code', config('his.default_tenant_code', 'RS-DEMO'))->first();
        if ($tenant === null) {
            return;
        }

        TenantContext::run($tenant->id, function (): void {
            foreach (self::DEFAULT_PROFESSIONS as $item) {
                Profession::query()->updateOrCreate(
                    ['code' => $item['code']],
                    [
                        'name' => $item['name'],
                        'is_clinical' => $item['is_clinical'],
                        'is_active' => true,
                        'fhir_code' => $item['fhir_code'],
                        'description' => $item['description'],
                    ],
                );
            }
        });
    }
}
