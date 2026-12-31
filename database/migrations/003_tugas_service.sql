-- =====================================================================
-- Migrasi 003 — Halaman Tugas Service mekanik (checklist, penerimaan
-- sparepart, pengajuan tambahan ke SA)
-- JALANKAN SEKALI SAJA, SETELAH migrasi 001. Data lama tidak dihapus.
-- phpMyAdmin: klik database ahass_app -> tab Import -> pilih file ini.
-- =====================================================================
USE ahass_app;

-- 1) Satuan sparepart (botol, set, pcs, ...)
ALTER TABLE spareparts ADD COLUMN satuan VARCHAR(20) NOT NULL DEFAULT 'pcs' AFTER harga;
UPDATE spareparts SET satuan = 'botol' WHERE nama LIKE 'Oli%';
UPDATE spareparts SET satuan = 'set'   WHERE nama LIKE 'Kampas%';

-- 2) Sparepart per PKB: asal (SA / tambahan mekanik) + status penerimaan
ALTER TABLE queue_spareparts
  ADD COLUMN source ENUM('pkb','tambahan') NOT NULL DEFAULT 'pkb' AFTER qty,
  ADD COLUMN qty_received INT UNSIGNED NOT NULL DEFAULT 0 AFTER source,
  ADD COLUMN received_at DATETIME NULL AFTER qty_received,
  ADD COLUMN received_by INT UNSIGNED NULL AFTER received_at,
  ADD CONSTRAINT fk_qs_received_by FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL;

-- 3) Checklist pekerjaan mekanik
CREATE TABLE job_tasks (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_id           INT UNSIGNED NOT NULL,
  kind               ENUM('awal','pkb','tambahan','akhir') NOT NULL,
  jenis_pekerjaan_id INT UNSIGNED NULL,
  title              VARCHAR(150) NOT NULL,
  description        VARCHAR(255) NULL,
  sort_order         SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  done               TINYINT(1)   NOT NULL DEFAULT 0,
  done_at            DATETIME     NULL,
  done_by            INT UNSIGNED NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_task_queue (queue_id, sort_order),
  FOREIGN KEY (queue_id)           REFERENCES service_queue(id)   ON DELETE CASCADE,
  FOREIGN KEY (jenis_pekerjaan_id) REFERENCES jenis_pekerjaan(id) ON DELETE SET NULL,
  FOREIGN KEY (done_by)            REFERENCES users(id)           ON DELETE SET NULL
) ENGINE=InnoDB;

-- 4) Pengajuan tambahan pekerjaan / sparepart dari mekanik (menunggu SA)
CREATE TABLE job_additions (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_id      INT UNSIGNED NOT NULL,
  type          ENUM('pekerjaan','sparepart') NOT NULL,
  title         VARCHAR(150) NULL,
  description   VARCHAR(255) NULL,
  sparepart_id  INT UNSIGNED NULL,
  qty           INT UNSIGNED NULL,
  status        ENUM('diajukan','disetujui','ditolak','dibatalkan') NOT NULL DEFAULT 'diajukan',
  requested_by  INT UNSIGNED NOT NULL,
  requested_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_by    INT UNSIGNED NULL,
  decided_at    DATETIME     NULL,
  decision_note VARCHAR(255) NULL,
  KEY idx_add_status (status),
  FOREIGN KEY (queue_id)     REFERENCES service_queue(id) ON DELETE CASCADE,
  FOREIGN KEY (sparepart_id) REFERENCES spareparts(id)    ON DELETE SET NULL,
  FOREIGN KEY (requested_by) REFERENCES users(id),
  FOREIGN KEY (decided_by)   REFERENCES users(id)         ON DELETE SET NULL
) ENGINE=InnoDB;