<?php

declare(strict_types=1);

namespace App\Shared\Support;

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;

/**
 * Single source of truth for active-role-filtered sidebar navigation & Command Palette (`Ctrl+K`).
 *
 * Ensures every user ONLY sees menu groups and links belonging to their currently active role,
 * eliminating multi-role sidebar clutter and duplicate menu entries.
 */
final class RoleNavigationBuilder
{
    /**
     * @return array<int, array{group: string, items: array<int, array{label: string, url: string, active: bool, badge: ?string}>}>
     */
    public static function forUser(?User $user, ?string $activeRole = null): array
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
        $resolvedRole = $activeRole ?? ActiveRoleContext::resolve($user);

        if ($resolvedRole !== null && ! $user->hasRole($resolvedRole)) {
            $resolvedRole = ActiveRoleContext::resolve($user);
        }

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

        foreach (self::sectionsForRole($resolvedRole) as $roleSection) {
            $sections[] = $roleSection;
        }

        return $sections;
    }

    /**
     * Build flat menu items, switchable roles, and switchable hospitals for the Command Palette (`Ctrl+K`).
     *
     * @param  array<int, array{id: string, code: string, name: string, subdomain: string, current: bool}>  $accessibleTenants
     * @return array{
     *     menus: array<int, array{label: string, group: string, url: string, badge: ?string, active: bool}>,
     *     roles: array<int, array{code: string, name: string, active: bool}>,
     *     tenants: array<int, array{id: string, code: string, name: string, current: bool}>
     * }
     */
    public static function commandPaletteData(?User $user, ?string $activeRole = null, array $accessibleTenants = []): array
    {
        $resolvedRole = $user !== null ? ($activeRole ?? ActiveRoleContext::resolve($user)) : null;
        $sections = self::forUser($user, $resolvedRole);

        $menus = [];
        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                $menus[] = [
                    'label' => $item['label'],
                    'group' => $section['group'],
                    'url' => $item['url'],
                    'badge' => $item['badge'],
                    'active' => $item['active'],
                ];
            }
        }

        $roles = [];
        if ($user !== null) {
            $user->loadMissing('roles');
            if ($user->roles->count() > 1) {
                foreach ($user->roles->sortBy('name') as $role) {
                    /** @var Role $role */
                    $roles[] = [
                        'code' => $role->code,
                        'name' => $role->name,
                        'active' => $role->code === $resolvedRole,
                    ];
                }
            }
        }

        $tenants = count($accessibleTenants) > 1
            ? array_values(array_map(
                static fn (array $t): array => [
                    'id' => $t['id'],
                    'code' => $t['code'],
                    'name' => $t['name'],
                    'current' => $t['current'],
                ],
                $accessibleTenants,
            ))
            : [];

        return [
            'menus' => $menus,
            'roles' => $roles,
            'tenants' => $tenants,
        ];
    }

    /**
     * @return array<int, array{group: string, items: array<int, array{label: string, url: string, active: bool, badge: ?string}>}>
     */
    private static function sectionsForRole(?string $roleCode): array
    {
        return match ($roleCode) {
            'admission' => [
                [
                    'group' => 'Admisi & Pendaftaran',
                    'items' => [
                        [
                            'label' => 'Pendaftaran Pasien',
                            'url' => route('admission.patient.registrations.index'),
                            'active' => request()->routeIs('admission.patient.*'),
                            'badge' => 'RME',
                        ],
                        [
                            'label' => 'Antrean & Booking Slot',
                            'url' => route('admission.clinical.appointments.index'),
                            'active' => request()->routeIs('admission.clinical.appointments.*'),
                            'badge' => 'SLOT',
                        ],
                        [
                            'label' => 'Manajemen Kunjungan',
                            'url' => route('admission.clinical.encounters.index'),
                            'active' => request()->routeIs('admission.clinical.encounters.*'),
                            'badge' => 'ENC',
                        ],
                        [
                            'label' => 'Manajemen Bed',
                            'url' => route('admission.clinical.beds.index'),
                            'active' => request()->routeIs('admission.clinical.beds.*'),
                            'badge' => 'BED',
                        ],
                    ],
                ],
            ],
            'dokter', 'perawat' => [
                [
                    'group' => 'Rekam Medis (RME)',
                    'items' => [
                        [
                            'label' => 'CPPT SOAP & Alergi',
                            'url' => route('dokter.clinical.encounters.index'),
                            'active' => request()->routeIs('dokter.clinical.*'),
                            'badge' => 'SOAP',
                        ],
                        [
                            'label' => 'Catatan Observasi',
                            'url' => route('perawat.clinical.encounters.index'),
                            'active' => request()->routeIs('perawat.clinical.*'),
                            'badge' => 'LOINC',
                        ],
                    ],
                ],
            ],
            'apoteker' => [
                [
                    'group' => 'Instalasi Farmasi',
                    'items' => [
                        [
                            'label' => 'Antrean Resep & Dispense',
                            'url' => route('apoteker.pharmacy.queue.index'),
                            'active' => request()->routeIs('apoteker.pharmacy.*'),
                            'badge' => 'FEFO',
                        ],
                        [
                            'label' => 'Master Zat Aktif (BZA)',
                            'url' => route('master.kfa_substances.index'),
                            'active' => request()->routeIs('master.kfa_substances.*'),
                            'badge' => 'KFA',
                        ],
                    ],
                ],
            ],
            'gudang_farmasi' => [
                [
                    'group' => 'Stok & Transaksi',
                    'items' => [
                        [
                            'label' => 'Stok Perbekalan Farmasi',
                            'url' => route('gudang_farmasi.procurement.stock.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.stock.*'),
                            'badge' => 'FEFO',
                        ],
                        [
                            'label' => 'Usulan Pembelian (PR)',
                            'url' => route('gudang_farmasi.procurement.requisitions.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.requisitions.*'),
                            'badge' => 'PR',
                        ],
                        [
                            'label' => 'Penerimaan Barang (GRN)',
                            'url' => route('gudang_farmasi.procurement.receipts.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.receipts.*'),
                            'badge' => 'GRN',
                        ],
                        [
                            'label' => 'Stock Opname & BA',
                            'url' => route('gudang_farmasi.procurement.opnames.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.opnames.*'),
                            'badge' => 'BAP',
                        ],
                    ],
                ],
                [
                    'group' => 'Master Logistik',
                    'items' => [
                        [
                            'label' => 'Master SKU & Katalog',
                            'url' => route('gudang_farmasi.procurement.skus.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.skus.*'),
                            'badge' => 'SKU',
                        ],
                        [
                            'label' => 'Kategori Barang',
                            'url' => route('gudang_farmasi.procurement.categories.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.categories.*'),
                            'badge' => 'KAT',
                        ],
                        [
                            'label' => 'Master Pemasok (PBF)',
                            'url' => route('gudang_farmasi.procurement.vendors.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.vendors.*'),
                            'badge' => 'PBF',
                        ],
                        [
                            'label' => 'Master Manufacturer',
                            'url' => route('gudang_farmasi.procurement.manufacturers.index'),
                            'active' => request()->routeIs('gudang_farmasi.procurement.manufacturers.*'),
                            'badge' => 'MFR',
                        ],
                        [
                            'label' => 'Master Zat Aktif (BZA)',
                            'url' => route('master.kfa_substances.index'),
                            'active' => request()->routeIs('master.kfa_substances.*'),
                            'badge' => 'KFA',
                        ],
                    ],
                ],
            ],
            'pengadaan' => [
                [
                    'group' => 'Unit Pengadaan',
                    'items' => [
                        [
                            'label' => 'Usulan Pembelian (PR)',
                            'url' => route('pengadaan.procurement.requisitions.index'),
                            'active' => request()->routeIs('pengadaan.procurement.requisitions.*'),
                            'badge' => 'PR',
                        ],
                        [
                            'label' => 'Order Pembelian (PO/SP)',
                            'url' => route('pengadaan.procurement.orders.index'),
                            'active' => request()->routeIs('pengadaan.procurement.orders.*'),
                            'badge' => 'PO',
                        ],
                        [
                            'label' => 'Master Pemasok (PBF)',
                            'url' => route('pengadaan.procurement.vendors.index'),
                            'active' => request()->routeIs('pengadaan.procurement.vendors.*'),
                            'badge' => 'PBF',
                        ],
                    ],
                ],
            ],
            'gudang_umum' => [
                [
                    'group' => 'Gudang Umum',
                    'items' => [
                        [
                            'label' => 'Logistik Gudang Umum',
                            'url' => route('gudang_umum.procurement.dashboard'),
                            'active' => request()->routeIs('gudang_umum.procurement.dashboard'),
                            'badge' => 'UMUM',
                        ],
                        [
                            'label' => 'Master SKU & Katalog',
                            'url' => route('gudang_umum.procurement.skus.index'),
                            'active' => request()->routeIs('gudang_umum.procurement.skus.*'),
                            'badge' => 'SKU',
                        ],
                        [
                            'label' => 'Kategori Barang',
                            'url' => route('gudang_umum.procurement.categories.index'),
                            'active' => request()->routeIs('gudang_umum.procurement.categories.*'),
                            'badge' => 'KAT',
                        ],
                    ],
                ],
            ],
            'gudang_gizi' => [
                [
                    'group' => 'Gudang Gizi',
                    'items' => [
                        [
                            'label' => 'Logistik Gudang Gizi',
                            'url' => route('gudang_gizi.procurement.dashboard'),
                            'active' => request()->routeIs('gudang_gizi.procurement.dashboard'),
                            'badge' => 'GIZI',
                        ],
                        [
                            'label' => 'Master SKU & Katalog',
                            'url' => route('gudang_gizi.procurement.skus.index'),
                            'active' => request()->routeIs('gudang_gizi.procurement.skus.*'),
                            'badge' => 'SKU',
                        ],
                        [
                            'label' => 'Kategori Barang',
                            'url' => route('gudang_gizi.procurement.categories.index'),
                            'active' => request()->routeIs('gudang_gizi.procurement.categories.*'),
                            'badge' => 'KAT',
                        ],
                    ],
                ],
            ],
            'kasir' => [
                [
                    'group' => 'Kasir & Billing',
                    'items' => [
                        [
                            'label' => 'Faktur & Pembayaran',
                            'url' => route('kasir.billing.invoices.index'),
                            'active' => request()->routeIs('kasir.billing.*'),
                            'badge' => null,
                        ],
                    ],
                ],
            ],
            'akuntansi' => [
                [
                    'group' => 'Akuntansi ERP',
                    'items' => [
                        [
                            'label' => 'Neraca & Laba-Rugi',
                            'url' => route('akuntansi.accounting.reports.index'),
                            'active' => request()->routeIs('akuntansi.accounting.*'),
                            'badge' => 'ERP',
                        ],
                    ],
                ],
            ],
            'admin' => [
                [
                    'group' => 'Access Control',
                    'items' => [
                        [
                            'label' => 'Users',
                            'url' => route('admin.iam.users.index'),
                            'active' => request()->routeIs('admin.iam.users.*'),
                            'badge' => '3FA',
                        ],
                        [
                            'label' => 'Role Access',
                            'url' => route('admin.iam.roles.index'),
                            'active' => request()->routeIs('admin.iam.roles.*'),
                            'badge' => 'RBAC',
                        ],
                    ],
                ],
                [
                    'group' => 'Master Organizations',
                    'items' => [
                        [
                            'label' => 'Master Profesi',
                            'url' => route('admin.master.professions.index'),
                            'active' => request()->routeIs('admin.master.professions.*'),
                            'badge' => 'PPA',
                        ],
                        [
                            'label' => 'Practitioner',
                            'url' => route('admin.master.practitioners.index'),
                            'active' => request()->routeIs('admin.master.practitioners.*'),
                            'badge' => 'FHIR',
                        ],
                        [
                            'label' => 'Organizations',
                            'url' => route('admin.master.organizations.index'),
                            'active' => request()->routeIs('admin.master.organizations.*'),
                            'badge' => 'FHIR',
                        ],
                        [
                            'label' => 'Services',
                            'url' => route('admin.master.healthcare_services.index'),
                            'active' => request()->routeIs('admin.master.healthcare_services.*'),
                            'badge' => 'SVC',
                        ],
                        [
                            'label' => 'Service Locations',
                            'url' => route('admin.master.locations.index'),
                            'active' => request()->routeIs('admin.master.locations.*'),
                            'badge' => 'BED',
                        ],
                        [
                            'label' => 'Tarif Kamar RI',
                            'url' => route('admin.billing.inpatient_tariffs.index'),
                            'active' => request()->routeIs('admin.billing.inpatient_tariffs.*'),
                            'badge' => 'TARIF',
                        ],
                    ],
                ],
                [
                    'group' => 'Schedules',
                    'items' => [
                        [
                            'label' => 'Slot',
                            'url' => route('admin.master.schedules.index'),
                            'active' => request()->routeIs('admin.master.schedules.*', 'admin.master.slots.*'),
                            'badge' => 'SLOT',
                        ],
                        [
                            'label' => 'Payers',
                            'url' => route('admin.master.payers.index'),
                            'active' => request()->routeIs('admin.master.payers.*', 'admin.master.payer_plans.*'),
                            'badge' => 'PLAN',
                        ],
                    ],
                ],
                [
                    'group' => 'Terminologi & Sistem',
                    'items' => [
                        [
                            'label' => 'Code Systems & Terminologi',
                            'url' => route('admin.master.code_systems.index'),
                            'active' => request()->routeIs('admin.master.code_systems.*', 'admin.master.terminology_concepts.*'),
                            'badge' => 'TERM',
                        ],
                        [
                            'label' => 'Master Zat Aktif (BZA)',
                            'url' => route('master.kfa_substances.index'),
                            'active' => request()->routeIs('master.kfa_substances.*'),
                            'badge' => 'KFA',
                        ],
                        [
                            'label' => 'Penomoran Dokumen',
                            'url' => route('admin.master.document_sequences.index'),
                            'active' => request()->routeIs('admin.master.document_sequences.*'),
                            'badge' => 'SEQ',
                        ],
                        [
                            'label' => 'Pengaturan RS',
                            'url' => route('admin.master.settings.index'),
                            'active' => request()->routeIs('admin.master.settings.*'),
                            'badge' => 'CFG',
                        ],
                        [
                            'label' => 'Lisensi (yankep.or.id)',
                            'url' => route('license.activate'),
                            'active' => request()->routeIs('license.*'),
                            'badge' => 'KEY',
                        ],
                    ],
                ],
            ],
            'org_manager' => [
                [
                    'group' => 'Unit & Operasional',
                    'items' => [
                        [
                            'label' => 'Organisasi & Sub-Unit',
                            'url' => route('org_manager.organizations.index'),
                            'active' => request()->routeIs('org_manager.organizations.*'),
                            'badge' => 'ORG',
                        ],
                        [
                            'label' => 'Lokasi & Bed Unit',
                            'url' => route('org_manager.locations.index'),
                            'active' => request()->routeIs('org_manager.locations.*'),
                            'badge' => 'BED',
                        ],
                        [
                            'label' => 'Jadwal & Slot Unit',
                            'url' => route('org_manager.schedules.index'),
                            'active' => request()->routeIs('org_manager.schedules.*', 'org_manager.slots.*'),
                            'badge' => 'SLOT',
                        ],
                    ],
                ],
                [
                    'group' => 'SDM & Pengadaan',
                    'items' => [
                        [
                            'label' => 'Staf & Praktisi Unit',
                            'url' => route('org_manager.staff.index'),
                            'active' => request()->routeIs('org_manager.staff.*'),
                            'badge' => 'STAF',
                        ],
                        [
                            'label' => 'Approval PR Unit',
                            'url' => route('org_manager.procurement.requisitions.index'),
                            'active' => request()->routeIs('org_manager.procurement.requisitions.*'),
                            'badge' => 'PR',
                        ],
                    ],
                ],
            ],
            default => [],
        };
    }
}
