-- =====================================================================
-- Migrasi 006 — Tampilan baru: biaya jasa, data pembawa, alasan batal,
-- catatan tindakan, dan penghapusan kolom Kategori & Lokasi rak.
-- JALANKAN SEKALI SAJA, SETELAH migrasi 001, 003, 004, dan 005.
-- phpMyAdmin: klik database ahass_app -> tab Import -> pilih file ini.
-- =====================================================================
USE ahass_app;
SET NAMES utf8mb4;

-- 1) Kategori & Lokasi rak sparepart tidak dipakai lagi
ALTER TABLE spareparts DROP COLUMN kategori, DROP COLUMN lokasi_rak;

-- 2) Biaya jasa per jenis servis (dasar "Estimasi biaya" & Billing)
ALTER TABLE jenis_pekerjaan ADD COLUMN biaya_jasa INT UNSIGNED NOT NULL DEFAULT 0 AFTER nama;
UPDATE jenis_pekerjaan SET biaya_jasa = CASE nama
  WHEN 'Service Berkala' THEN 50000 WHEN 'Ganti Oli' THEN 18000 WHEN 'Tune Up' THEN 75000
  WHEN 'Perbaikan' THEN 40000 WHEN 'Cuci Motor' THEN 15000 WHEN 'Ganti Sparepart' THEN 25000 ELSE 0 END;
ALTER TABLE queue_jenis_pekerjaan ADD COLUMN biaya_jasa INT UNSIGNED NOT NULL DEFAULT 0;
UPDATE queue_jenis_pekerjaan q JOIN jenis_pekerjaan j ON j.id = q.jenis_pekerjaan_id SET q.biaya_jasa = j.biaya_jasa;
ALTER TABLE job_additions ADD COLUMN biaya_jasa INT UNSIGNED NOT NULL DEFAULT 0 AFTER qty;

-- 3) Data pembawa motor per kunjungan, alasan batal, dan pembuat billing
ALTER TABLE service_queue
  ADD COLUMN pembawa_hubungan VARCHAR(100) NULL AFTER nama,
  ADD COLUMN pembawa_status ENUM('Pemilik','Pemakai','Lainnya') NOT NULL DEFAULT 'Pemilik' AFTER pembawa_hubungan,
  ADD COLUMN cancel_reason VARCHAR(255) NULL AFTER cancelled_at,
  ADD COLUMN billing_user_id INT UNSIGNED NULL AFTER billing_at,
  ADD CONSTRAINT fk_sq_billing_user FOREIGN KEY (billing_user_id) REFERENCES users(id) ON DELETE SET NULL;

-- 4) Catatan tindakan penting (mis. hapus PKB)
CREATE TABLE audit_log (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(40)  NOT NULL,
  ref        VARCHAR(60)  NULL,
  detail     VARCHAR(500) NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_action (action, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
