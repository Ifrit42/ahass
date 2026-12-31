-- =====================================================================
-- Migrasi 005 — Modul Partmen: antrian serah terima, stok, riwayat stok
-- JALANKAN SEKALI SAJA, SETELAH migrasi 001, 003, dan 004. Data lama tidak dihapus.
-- phpMyAdmin: klik database ahass_app -> tab Import -> pilih file ini.
-- =====================================================================
USE ahass_app;

-- 1) Info sparepart untuk daftar Suku Cadang
ALTER TABLE spareparts
  ADD COLUMN kategori   VARCHAR(50)  NULL AFTER nama,
  ADD COLUMN lokasi_rak VARCHAR(20)  NULL AFTER kategori,
  ADD COLUMN keterangan VARCHAR(150) NULL AFTER lokasi_rak,
  ADD COLUMN stok_minimum INT NOT NULL DEFAULT 5 AFTER stok;

-- 2) Nomor antrian serah terima (S01, S02, ... per hari) + antriannya
CREATE TABLE handover_counters (
  queue_date  DATE         NOT NULL PRIMARY KEY,
  last_number INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE parts_handover (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_date        DATE         NOT NULL,
  handover_no       INT UNSIGNED NOT NULL,
  queue_id          INT UNSIGNED NOT NULL,
  kind              ENUM('pkb','tambahan') NOT NULL,
  status            ENUM('menunggu','selesai','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu',
  requested_by      INT UNSIGNED NULL,
  note              VARCHAR(255) NULL,
  recipient_user_id INT UNSIGNED NULL,
  recipient_name    VARCHAR(100) NULL,
  decision_note     VARCHAR(255) NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  done_at           DATETIME     NULL,
  done_by           INT UNSIGNED NULL,
  UNIQUE KEY uq_handover_day (queue_date, handover_no),
  KEY idx_handover_status (status),
  KEY idx_handover_queue (queue_id),
  FOREIGN KEY (queue_id)          REFERENCES service_queue(id) ON DELETE CASCADE,
  FOREIGN KEY (requested_by)      REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (done_by)           REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 3) Sparepart per PKB: jumlah yang sudah diserahkan Partmen + antriannya
ALTER TABLE queue_spareparts
  ADD COLUMN qty_issued  INT UNSIGNED NOT NULL DEFAULT 0 AFTER issued_by,
  ADD COLUMN handover_id INT UNSIGNED NULL AFTER qty_issued,
  ADD COLUMN line_status ENUM('aktif','ditolak') NOT NULL DEFAULT 'aktif' AFTER handover_id,
  ADD CONSTRAINT fk_qs_handover FOREIGN KEY (handover_id) REFERENCES parts_handover(id) ON DELETE SET NULL;

-- Data lama: sparepart yang sudah dicentang diterima mekanik dianggap sudah diserahkan
UPDATE queue_spareparts SET issued_at = COALESCE(issued_at, received_at) WHERE qty_received > 0 AND issued_at IS NULL;
UPDATE queue_spareparts SET qty_issued = GREATEST(qty_received, IF(issued_at IS NOT NULL, qty, 0));
-- Permintaan sparepart lama yang masih menggantung (dulu lewat SA/Partmen inbox) dibatalkan; mekanik bisa mengajukan ulang
UPDATE job_additions SET status = 'dibatalkan' WHERE type = 'sparepart' AND status = 'diajukan';

-- 4) Riwayat pergerakan stok & riwayat unggah dokumen serah terima
CREATE TABLE stock_movements (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sparepart_id INT UNSIGNED NOT NULL,
  type         ENUM('masuk','keluar','koreksi') NOT NULL,
  qty          INT          NOT NULL COMMENT 'positif = masuk, negatif = keluar; koreksi = selisih',
  stok_after   INT          NOT NULL,
  ref_type     VARCHAR(20)  NULL,
  ref_id       INT UNSIGNED NULL,
  note         VARCHAR(255) NULL,
  user_id      INT UNSIGNED NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mv_part (sparepart_id, created_at),
  FOREIGN KEY (sparepart_id) REFERENCES spareparts(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)      REFERENCES users(id)      ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE stock_receipts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  filename     VARCHAR(255) NOT NULL,
  rows_new     INT UNSIGNED NOT NULL DEFAULT 0,
  rows_updated INT UNSIGNED NOT NULL DEFAULT 0,
  created_by   INT UNSIGNED NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;