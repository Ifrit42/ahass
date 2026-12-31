-- =====================================================================
-- Migrasi 004 — Form Inspeksi Final Inspector + serah terima sparepart Partmen
-- JALANKAN SEKALI SAJA, SETELAH migrasi 001 dan 003. Data lama tidak dihapus.
-- phpMyAdmin: klik database ahass_app -> tab Import -> pilih file ini.
-- =====================================================================
USE ahass_app;

-- 1) Siapa & kapan Partmen menyerahkan sparepart
ALTER TABLE queue_spareparts
  ADD COLUMN issued_at DATETIME NULL AFTER received_by,
  ADD COLUMN issued_by INT UNSIGNED NULL AFTER issued_at,
  ADD CONSTRAINT fk_qs_issued_by FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE SET NULL;

-- 2) Nama & paraf Final Inspector pada form inspeksi
ALTER TABLE service_queue
  ADD COLUMN fi_nama  VARCHAR(100) NULL AFTER catatan_inspeksi,
  ADD COLUMN fi_paraf VARCHAR(255) NULL AFTER fi_nama;

-- 3) Satu baris per item inspeksi per PKB
ALTER TABLE fi_checklist_results ADD UNIQUE KEY uq_fi_item (queue_id, item);