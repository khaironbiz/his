# 02 — Pattern, Struktur Kode & Urutan Migrasi

## 1. Struktur Internal Setiap Modul
```text
app/Modules/<ModuleName>/
├── Contracts/                 # Interface untuk pembacaan sinkron lintas modul
├── Domain/
│   ├── Enums/                 # Backed Enums PHP 8.3+
│   ├── Events/                # Domain Events (auto-billing, COGS journal, provenance)
│   └── DTOs/                  # Readonly DTOs
├── Http/
│   ├── Controllers/           # WAJIB dipisah ke folder per Role
│   │   ├── Admin/   ├── Dokter/   ├── Perawat/
│   │   ├── Apoteker/├── Kasir/    └── Akuntansi/
│   ├── Requests/              # FormRequest validasi
│   └── Resources/             # JsonResource output API
├── Listeners/                 # Handler Domain Events
├── Models/                    # Extend BaseGlobalModel atau BaseTenantModel
├── Repositories/              # Extend BaseRepository
├── Resources/
│   └── views/                 # Blade views per Role (namespace: <module>::<role>.<view>)
├── Services/                  # Business logic & DB::transaction()
└── Routes/
    ├── web.php                # Route halaman Blade (nama: <role>.<module>.<action>)
    └── api.php                # Route AJAX/autocomplete & bridging eksternal
```

## 2. Aturan Batas Modul & Konvensi Kode
1. **Dilarang Mutasi Model Lintas Modul:** Modul A dilarang `create/update/delete` langsung ke Eloquent Model Modul B. Gunakan `Contracts/` (baca sinkron) & `Domain/Events/` + `Listeners/` (efek samping: *auto-billing*, *COGS journal*, notifikasi, *provenance*).
2. **Thin Controllers, Fat Services:** Controller hanya validasi (`FormRequest`), kirim `readonly DTO` ke `Service`, lalu kembalikan `View`/`RedirectResponse` (Web/Blade) atau `JsonResource` (AJAX/API).
3. **Modular Blade Views:** Setiap modul mendaftarkan view namespace via ServiceProvider (`loadViewsFrom(..., '<module>')`), dipisah per role (`pharmacy::apoteker.dispense.index`). Layout & komponen UI bersama diletakkan di `resources/views/{layouts,components}/`.
4. **Explicit PostgreSQL Schema Prefix:** `search_path => 'public'` di `config/database.php` (khusus tabel Laravel). Semua tabel bisnis wajib prefix schema di Migration (`Schema::create('pharmacy.medication_dispenses', ...)`), Model (`protected $table = 'pharmacy.medication_dispenses';`), Pivot, & FormRequest (`exists:procurement.inventory_items,id`).

## 3. Urutan Migrasi 10 Fase (Anti-Error Foreign Key)
Jalankan pembuatan migrasi secara berurutan agar tidak terjadi error dependensi antar schema:

| Fase | Schema / Target | Cakupan Tabel & Objek |
| :---: | :--- | :--- |
| **0** | Init & Tenant | 7 Schemas (`master`, `clinical`, `pharmacy`, `billing`, `accounting`, `procurement`, `audit`), ekstensi `pgcrypto` & `pg_trgm`, `master.tenants`. |
| **1** | Global Master | `master.code_systems`, `master.terminology_concepts`, `master.permissions`. |
| **2** | IAM & Master RS | `roles`, `role_permissions`, `users`, `user_roles`, `professions`, `organizations`, `locations`, `healthcare_services`, `healthcare_service_locations`, `practitioners`, `practitioner_roles`, `schedules`, `schedule_slots`, `payers`, `payer_plans`, `document_sequences`, `tenant_settings`. |
| **3** | `procurement.*` | `vendors`, `item_categories`, `inventory_items`, `item_uoms`, `warehouses`, `stock_batches`, `stock_movements`, `purchase_requisitions`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`, `stock_opnames`. |
| **4** | `clinical.*` (Core) | `patients`, `patient_identifiers`, `patient_contacts`, `appointments`, `encounters`, `encounter_participants`, `encounter_locations`, `triage_assessments`, `observations` (partitioned), `allergy_intolerances`, `conditions`. |
| **5** | `clinical.*` (Care) | `clinical_notes` (SOAP), `care_plans` (multidisiplin), `care_plan_activities`, `procedures`, `service_requests`, `specimens`, `diagnostic_reports`, `diagnostic_report_observations`, `imaging_studies`, `surgical_schedules`, `surgical_records`, `nursing_assessments`, `fluid_balances`, `discharge_summaries`, `referrals`. |
| **6** | `pharmacy.*` | `medications`, `medication_requests`, `medication_request_items`, `medication_request_ingredients`, `prescription_reviews`, `prescription_clarifications`, `medication_dispenses`, `medication_dispense_items`, `medication_administrations`, `medication_returns`, `medication_return_items`, `drug_interactions`, `formulary_items`, `counseling_records`. |
| **7** | `billing.*` | `tariff_categories`, `tariffs`, `tariff_components`, `charge_items`, `invoices`, `invoice_items`, `payments`, `payment_allocations`, `patient_deposits`, `insurance_claims`, `insurance_claim_items`, `cashier_shifts`. |
| **8** | `accounting.*` | `chart_of_accounts`, `cost_centers`, `fiscal_periods`, `journal_entries`, `journal_lines` + Deferred Trigger Balance, `accounts_receivable`, `accounts_payable`, `bank_accounts`, `bank_transactions`, `fixed_assets`, `asset_depreciations`. |
| **9** | `audit.*` | `provenances` (partitioned), `provenance_targets`, `provenance_agents`, `audit_events`, `patient_consents`, `integration_logs`. |
| **10** | PL/pgSQL & RLS | `procurement.fn_deduct_stock_fefo` & Skrip PL/pgSQL Otomatis Aktivasi RLS pada 99 tabel tenant-scoped (lihat `docs/database/08_rls_dan_query_laporan.md`). |
