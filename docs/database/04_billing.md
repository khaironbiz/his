# 04 — Schema `billing` (12 Tabel — Tenant-Scoped, RLS Active)

**External FKs:**
- `tenant_id -> master.tenants(id)` (semua 12 tabel)
- `master.payers`, `master.payer_plans`, `master.users`
- `clinical.patients`, `clinical.encounters`, `clinical.procedures`, `clinical.encounter_locations`
- `pharmacy.medication_dispenses`, `pharmacy.medication_returns`
- `accounting.journal_entries` (via Domain Events)

## Skema Ringkas (12 Tabel)

| Tabel | Kolom Kunci, Constraint & Catatan Teknis | Fungsi |
| :--- | :--- | :--- |
| `billing.tariff_categories` | `id UUID PK`, `tenant_id`, `code`, `name` | Kelompok tarif (Akomodasi, Visite, Tindakan Medis, Penunjang, Farmasi, BHP) |
| `billing.tariffs` | `id UUID PK`, `tenant_id`, `tariff_category_id FK`, `payer_plan_id FK -> master.payer_plans`, `code` (`UNIQUE (tenant_id, code)`), `care_class` (`kelas_3\|kelas_2\|kelas_1\|vip_b\|vip_a\|vvip\|president_suite`), `amount`, `effective_from`, `effective_to`, `is_active` | Master tarif layanan & tarif kamar rawat inap per kelas perawatan & penjamin |
| `billing.tariff_components` | `id UUID PK`, `tenant_id`, `tariff_id FK`, `component_type` (Jasa Sarana / Jasa Pelayanan / BHP), `amount` | Pecahan komponen tarif untuk distribusi jasa medis & akuntansi |
| `billing.charge_items` | `id UUID PK`, `tenant_id`, `encounter_id FK -> clinical.encounters`, `tariff_id FK`, `source_module`, `source_id`, `qty`, `unit_price`, `total_amount` | Transaksi tagihan granular dari Domain Events (tindakan, dispense farmasi, kamar, lab/rad) |
| `billing.invoices` | `id UUID PK`, `tenant_id`, `encounter_id FK`, `patient_id FK`, `payer_id FK -> master.payers`, `invoice_number`, `subtotal`, `discount`, `tax`, `total`, `status`; **`UNIQUE (tenant_id, invoice_number)`** | Faktur tagihan pasien / penjamin |
| `billing.invoice_items` | `id UUID PK`, `tenant_id`, `invoice_id FK`, `charge_item_id FK`, `qty`, `amount` | Rincian baris faktur terhubung ke `charge_items` |
| `billing.payments` | `id UUID PK`, `tenant_id`, `cashier_shift_id FK`, `payment_method` (tunai/QRIS/EDC/transfer/deposit), `amount`, `paid_at` | Pembayaran kasir |
| `billing.payment_allocations` | `id UUID PK`, `tenant_id`, `payment_id FK`, `invoice_id FK`, `allocated_amount` | Alokasi pembayaran ke 1+ faktur (*split billing* pasien + asuransi) |
| `billing.patient_deposits` | `id UUID PK`, `tenant_id`, `patient_id FK`, `encounter_id FK`, `amount`, `balance`, `type` (in/used/refund) | Uang muka rawat inap & riwayat penggunaannya |
| `billing.insurance_claims` | `id UUID PK`, `tenant_id`, `encounter_id FK`, `payer_id FK`, `claim_number`, `sep_number`, `inacbg_code`, `submitted_amount`, `approved_amount`, `verification_status` | Pengajuan klaim BPJS (INA-CBG/SEP) & asuransi swasta |
| `billing.insurance_claim_items` | `id UUID PK`, `tenant_id`, `insurance_claim_id FK`, `invoice_item_id FK`, `claimed_amount` | Detail berkas & item tagihan yang diklaimkan |
| `billing.cashier_shifts` | `id UUID PK`, `tenant_id`, `cashier_user_id FK -> master.users`, `opened_at`, `closed_at`, `opening_balance`, `totals_by_method JSONB`, `status` | Manajemen shift kasir & closing |
