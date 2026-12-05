<?php

declare(strict_types=1);

namespace App\Shared\Support;

use App\Modules\IAM\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for role-filtered sidebar navigation.
 *
 * Ensures every user ONLY sees menu groups and links that their assigned role(s)
 * are authorized to access (supports multi-role staff accounts without duplicates).
 */
final class RoleNavigationBuilder
{
    /**
     * @return array<int, array{group: string, items: array<int, array{label: string, url: string, active: bool, badge: ?string}>}>
     */
    public static function forUser(?User $user): array
    {
        if ($user === null) {
            return [
                [
                    'group' => 'Umum',
                    'items' => [
                        [
                            'label' => 'Workspace',
                            'url' => route('workspace.home'),
                            'active' => request()->routeIs('workspace.home'),
                            'badge' => null,
                        ],
                    ],
                ],
            ];
        }

        $user->loadMissing('roles');

        $sections = [
            [
                'group' => 'Umum',
                'items' => [
                    [
                        'label' => 'Workspace',
                        'url' => route('workspace.home'),
                        'active' => request()->routeIs('workspace.home'),
                        'badge' => null,
                    ],
                ],
            ],
        ];

        // 1. Admisi (Strictly `admission` role ONLY)
        if ($user->hasRole('admission')) {
            $sections[] = [
                'group' => 'Admisi & Pendaftaran',
                'items' => [
                    [
                        'label' => 'Pendaftaran Pasien',
                        'url' => route('admission.patient.registrations.index'),
                        'active' => request()->routeIs('admission.patient.*'),
                        'badge' => 'RME',
                    ],
                ],
            ];
        }

        // 2. Klinis & RME (`dokter`, `perawat`)
        if ($user->hasRole(['dokter', 'perawat'])) {
            $demoEncounterId = DB::table(SchemaTable::name('clinical.encounters'))
                ->where('tenant_id', TenantContext::id())
                ->value('id');

            $clinicalItems = [];
            if ($demoEncounterId) {
                $clinicalItems[] = [
                    'label' => 'CPPT SOAP & Alergi',
                    'url' => route('dokter.clinical.encounters.show', $demoEncounterId),
                    'active' => request()->routeIs('dokter.clinical.*'),
                    'badge' => 'SOAP',
                ];
                $clinicalItems[] = [
                    'label' => 'Catatan Observasi',
                    'url' => route('perawat.clinical.observations.index', $demoEncounterId),
                    'active' => request()->routeIs('perawat.clinical.*'),
                    'badge' => 'LOINC',
                ];
            }

            if ($clinicalItems !== []) {
                $sections[] = [
                    'group' => 'Rekam Medis (RME)',
                    'items' => $clinicalItems,
                ];
            }
        }

        // 3. Farmasi (`apoteker`)
        if ($user->hasRole('apoteker')) {
            $sections[] = [
                'group' => 'Instalasi Farmasi',
                'items' => [
                    [
                        'label' => 'Antrean Resep & Dispense',
                        'url' => route('apoteker.pharmacy.queue.index'),
                        'active' => request()->routeIs('apoteker.pharmacy.*'),
                        'badge' => 'FEFO',
                    ],
                ],
            ];
        }

        // 4. Kasir / Billing (`kasir`)
        if ($user->hasRole('kasir')) {
            $sections[] = [
                'group' => 'Kasir & Billing',
                'items' => [
                    [
                        'label' => 'Faktur & Pembayaran',
                        'url' => route('kasir.billing.invoices.index'),
                        'active' => request()->routeIs('kasir.billing.*'),
                        'badge' => null,
                    ],
                ],
            ];
        }

        // 5. Akuntansi ERP (`akuntansi`)
        if ($user->hasRole('akuntansi')) {
            $sections[] = [
                'group' => 'Akuntansi ERP',
                'items' => [
                    [
                        'label' => 'Neraca & Laba-Rugi',
                        'url' => route('akuntansi.accounting.reports.index'),
                        'active' => request()->routeIs('akuntansi.accounting.*'),
                        'badge' => 'ERP',
                    ],
                ],
            ];
        }

        // 6. Administrasi & IAM (`admin`)
        if ($user->hasRole('admin')) {
            $sections[] = [
                'group' => 'IAM & Master RS',
                'items' => [
                    [
                        'label' => 'Staf & Akun IAM',
                        'url' => route('admin.iam.users.index'),
                        'active' => request()->routeIs('admin.iam.users.*'),
                        'badge' => '3FA',
                    ],
                    [
                        'label' => 'Role & Hak Akses',
                        'url' => route('admin.iam.roles.index'),
                        'active' => request()->routeIs('admin.iam.roles.*'),
                        'badge' => 'RBAC',
                    ],
                    [
                        'label' => 'Organisasi HL7 FHIR',
                        'url' => route('admin.master.organizations.index'),
                        'active' => request()->routeIs('admin.master.organizations.*'),
                        'badge' => 'FHIR',
                    ],
                    [
                        'label' => 'Lokasi & Bed FHIR',
                        'url' => route('admin.master.locations.index'),
                        'active' => request()->routeIs('admin.master.locations.*'),
                        'badge' => 'BED',
                    ],
                    [
                        'label' => 'Lisensi (yankep.or.id)',
                        'url' => route('license.activate'),
                        'active' => request()->routeIs('license.*'),
                        'badge' => 'KEY',
                    ],
                ],
            ];
        }

        return $sections;
    }
}
