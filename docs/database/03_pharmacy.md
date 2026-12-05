# 03 — Schema `pharmacy` (14 Tabel — Tenant-Scoped, RLS Active)

**External FKs:**
- `tenant_id -> master.tenants(id)` (semua 14 tabel)
- `master.terminology_concepts` (KFA / SNOMED CT / ATC)
- `master.practitioners`, `master.users`
- `clinical.patients`, `clinical.encounters`, `clinical.allergy_intolerances` (sumber CDS)
- `procurement.inventory_items`, `procurement.stock_batches`, `procurement.warehouses` (FEFO deduction)

## Skema Ringkas (14 Tabel — Medication Safety)

| Tabel | Kolom Kunci, Constraint & Catatan Teknis | Fungsi |
| :--- | :--- | :--- |
| `pharmacy.medications` | `id UUID PK`, `tenant_id`, `inventory_item_id FK -> procurement.inventory_items`, `kfa_code`, `snomed_code`, `atc_code`, `is_high_alert BOOL`, `is_lasa BOOL`, `is_narcotic BOOL`, `is_psychotropic BOOL` | Master obat RS |
| `pharmacy.medication_requests` | `id UUID PK`, `tenant_id`, `encounter_id FK -> clinical.encounters`, `prescriber_id FK -> master.practitioners`, `prescription_number`, `status`, `priority` | Header resep elektronik dari dokter |
| `pharmacy.medication_request_items` | `id UUID PK`, `tenant_id`, `medication_request_id FK`, `medication_id FK`, `is_compound BOOL`, `dose`, `route`, `frequency`, `duration`, `instructions`, `is_high_alert BOOL`, `stopped_by FK -> master.users`, `stopped_at`, `stop_reason` | Detail item resep (tunggal/racikan) + penghentian obat permanen (*stop obat*) |
| `pharmacy.medication_request_ingredients` | `id UUID PK`, `tenant_id`, `medication_request_item_id FK`, `medication_id FK`, `qty`, `uom` | Komposisi bahan penyusun resep **racikan** (*compounding*) |
| `pharmacy.prescription_reviews` | `id UUID PK`, `tenant_id`, `medication_request_item_id FK`, `reviewer_id FK -> master.practitioners`, `admin_ok`, `pharmaceutical_ok`, `clinical_ok`, `notes` | **Telaah resep per-item** oleh apoteker (administratif, farmasetis, klinis/interaksi/alergi) |
| `pharmacy.prescription_clarifications` | `id UUID PK`, `tenant_id`, `medication_request_item_id FK`, `pharmacist_id FK`, `doctor_id FK`, `proposed_change`, `status` (pending/approved/rejected), `responded_at` | Alur **klarifikasi & substitusi obat** Apoteker <-> Dokter (audit timestamp) |
| `pharmacy.medication_dispenses` | `id UUID PK`, `tenant_id`, `medication_request_id FK`, `warehouse_id FK -> procurement.warehouses`, `dispensed_by FK`, `double_check_by FK -> master.practitioners`, `double_check_at` (wajib untuk *high-alert*) | Penyerahan obat ke pasien/perawat |
| `pharmacy.medication_dispense_items` | `id UUID PK`, `tenant_id`, `medication_dispense_id FK`, `medication_request_item_id FK`, `stock_batch_id FK -> procurement.stock_batches`, `qty`, `unit_cost` | Detail item & batch yang diserahkan (hasil `procurement.fn_deduct_stock_fefo`) |
| `pharmacy.medication_administrations` | `id UUID PK`, `tenant_id`, `encounter_id FK`, `medication_request_item_id FK`, `nurse_id FK`, `double_check_by FK`, `six_rights_verified BOOL`, `administered_at` | Catatan pemberian obat (e-MAR) perawat di ruang rawat (6 Benar + double check high-alert) |
| `pharmacy.medication_returns` | `id UUID PK`, `tenant_id`, `encounter_id FK`, `medication_dispense_id FK`, `returned_by FK`, `received_by FK`, `status` | Retur obat dari RI/pasien ke farmasi (memicu kredit billing & pengembalian stok) |
| `pharmacy.medication_return_items` | `id UUID PK`, `tenant_id`, `medication_return_id FK`, `stock_batch_id FK -> procurement.stock_batches`, `qty` | Detail batch & jumlah obat diretur |
| `pharmacy.drug_interactions` | `id UUID PK`, `tenant_id`, `substance_a_code`, `substance_b_code`, `severity`, `description` | Basis data aturan interaksi obat-obat & obat-alergi lokal/RS |
| `pharmacy.formulary_items` | `id UUID PK`, `tenant_id`, `medication_id FK`, `formulary_type` (RS/Fornas), `restrictions` | Formularium RS & Fornas untuk validasi klaim BPJS |
| `pharmacy.counseling_records` | `id UUID PK`, `tenant_id`, `encounter_id FK`, `medication_dispense_id FK`, `pharmacist_id FK`, `notes` | Catatan PIO & konseling apoteker kepada pasien |
