-- =====================================================================
-- Migrasi 001 — LCR dari database + timer mekanik
-- JALANKAN SEKALI SAJA pada database yang sudah ada (data tidak dihapus).
-- phpMyAdmin: pilih database ahass_app -> tab Import -> pilih file ini.
-- =====================================================================
USE ahass_app;

-- 1) Daftar LCR
CREATE TABLE IF NOT EXISTS lcr_list (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  no_rangka     VARCHAR(30)  NOT NULL,
  kampanye      VARCHAR(150) NOT NULL,
  status        ENUM('pending','done') NOT NULL DEFAULT 'pending',
  done_at       DATETIME     NULL,
  done_queue_id INT UNSIGNED NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rangka_kampanye (no_rangka, kampanye),
  KEY idx_lcr_rangka (no_rangka),
  CONSTRAINT fk_lcr_queue FOREIGN KEY (done_queue_id) REFERENCES service_queue(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 2) Kolom baru di service_queue
ALTER TABLE service_queue
  ADD COLUMN lcr_status ENUM('belum_dicek','tidak_ada_list','sudah_dilakukan','belum_dilakukan')
      NOT NULL DEFAULT 'belum_dicek' AFTER lcr,
  ADD COLUMN lcr_checked_at DATETIME NULL AFTER lcr_status,
  ADD COLUMN mechanic_started_at DATETIME NULL AFTER processed_at;

-- 3) Pertahankan data lama: switch LCR yang dulu dicentang dianggap "sudah dilakukan"
UPDATE service_queue SET lcr_status = 'sudah_dilakukan' WHERE lcr = 1;

-- 4) Kolom switch lama tidak dipakai lagi
ALTER TABLE service_queue DROP COLUMN lcr;