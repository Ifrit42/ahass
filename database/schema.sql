-- =====================================================================
-- AHASS Assist — skema database (MySQL / MariaDB, XAMPP-compatible)
-- Import lewat phpMyAdmin (tab Import) atau: mysql -u root < schema.sql
-- =====================================================================
CREATE DATABASE IF NOT EXISTS ahass_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ahass_app;
SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_log, stock_receipts, stock_movements, parts_handover, handover_counters, job_additions, job_tasks, lcr_list, job_pauses, fi_checklist_results, attendance_log,
  sparepart_request_items, sparepart_requests, queue_spareparts,
  queue_jenis_pekerjaan, queue_alasan, service_queue, queue_counters,
  customers, spareparts, promos, jenis_pekerjaan, user_roles, users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------- Pengguna & role ----------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(100) NOT NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE user_roles (
  user_id INT UNSIGNED NOT NULL,
  role    ENUM('sa','mechanic','final_inspector','partmen') NOT NULL,
  PRIMARY KEY (user_id, role),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Master data ----------
CREATE TABLE promos (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama          VARCHAR(100) NOT NULL,
  diskon_persen DECIMAL(5,2) NOT NULL DEFAULT 0,
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE spareparts (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode       VARCHAR(30)  NULL UNIQUE,
  nama       VARCHAR(150) NOT NULL,
  keterangan VARCHAR(150) NULL,
  harga      INT UNSIGNED NOT NULL DEFAULT 0,
  satuan     VARCHAR(20)  NOT NULL DEFAULT 'pcs',
  stok       INT          NOT NULL DEFAULT 0,
  stok_minimum INT        NOT NULL DEFAULT 5,
  aktif      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE jenis_pekerjaan (
  id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama  VARCHAR(100) NOT NULL UNIQUE,
  biaya_jasa INT UNSIGNED NOT NULL DEFAULT 0,
  aktif TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------- Customer (kunci: plat nomor) ----------
CREATE TABLE customers (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plat_nomor     VARCHAR(15)  NOT NULL UNIQUE,
  nama           VARCHAR(100) NOT NULL,
  no_hp          VARCHAR(20)  NULL,
  agama          ENUM('Islam','Kristen','Katolik','Hindu','Buddha','Konghucu') NULL,
  jenis_kelamin  ENUM('Laki-laki','Perempuan') NULL,
  tempat_lahir   VARCHAR(100) NULL,
  tanggal_lahir  DATE         NULL,
  email          VARCHAR(150) NULL,
  alamat         VARCHAR(255) NULL,
  provinsi       VARCHAR(100) NULL,
  kota           VARCHAR(100) NULL,
  kecamatan      VARCHAR(100) NULL,
  kelurahan      VARCHAR(100) NULL,
  kode_pos       VARCHAR(10)  NULL,
  rt             VARCHAR(5)   NULL,
  rw             VARCHAR(5)   NULL,
  tipe_coming    ENUM('Pemilik','Pembawa','Pemakai') NULL,
  -- Data Pemakai (langkah 7 algoritma; belum ada di versi Flutter)
  pemakai_nama   VARCHAR(100) NULL,
  pemakai_no_hp  VARCHAR(20)  NULL,
  pemakai_alamat VARCHAR(255) NULL,
  -- Data NPWP & pembayar
  no_npwp        VARCHAR(30)  NULL,
  nama_npwp      VARCHAR(100) NULL,
  no_konsumen    VARCHAR(30)  NULL,
  nama_konsumen  VARCHAR(100) NULL,
  -- Data motor
  nosin          VARCHAR(30)  NULL,
  no_rangka      VARCHAR(30)  NULL,
  tipe_motor     VARCHAR(100) NULL,
  tahun_motor    SMALLINT UNSIGNED NULL,
  tanggal_beli   DATE         NULL,
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------- Nomor antrian harian (atomik, anti-duplikat) ----------
CREATE TABLE queue_counters (
  queue_date  DATE         NOT NULL PRIMARY KEY,
  last_number INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- ---------- Daftar LCR (kampanye recall per nomor rangka) ----------
CREATE TABLE lcr_list (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  no_rangka     VARCHAR(30)  NOT NULL,
  kampanye      VARCHAR(150) NOT NULL,
  status        ENUM('pending','done') NOT NULL DEFAULT 'pending',
  done_at       DATETIME     NULL,
  done_queue_id INT UNSIGNED NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rangka_kampanye (no_rangka, kampanye),
  KEY idx_lcr_rangka (no_rangka)
) ENGINE=InnoDB;

-- ---------- Antrian / PKB ----------
CREATE TABLE service_queue (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_date        DATE         NOT NULL,
  queue_number      INT UNSIGNED NOT NULL,
  plat_nomor        VARCHAR(15)  NOT NULL,
  tipe_plat         ENUM('Pribadi','Dinas') NOT NULL DEFAULT 'Pribadi',
  nama              VARCHAR(100) NOT NULL,
  pembawa_hubungan  VARCHAR(100) NULL,
  pembawa_status    ENUM('Pemilik','Pemakai','Lainnya') NOT NULL DEFAULT 'Pemilik',
  km                INT UNSIGNED NOT NULL,
  keluhan           TEXT         NULL,
  status            ENUM('waiting','mechanic_in_progress','mechanic_done',
                         'final_inspector_in_progress','final_inspector_done',
                         'billing_done','cancelled') NOT NULL DEFAULT 'waiting',
  -- diisi SA saat memproses PKB
  bensin            TINYINT UNSIGNED NULL,
  lcr_status        ENUM('belum_dicek','tidak_ada_list','sudah_dilakukan','belum_dilakukan') NOT NULL DEFAULT 'belum_dicek',
  lcr_checked_at    DATETIME     NULL,
  analisa_sa        TEXT         NULL,
  promo_id          INT UNSIGNED NULL,
  nama_promo        VARCHAR(100) NULL,
  -- siapa mengerjakan (atribusi)
  registered_by     INT UNSIGNED NULL,
  sa_user_id        INT UNSIGNED NULL,
  mechanic_user_id  INT UNSIGNED NULL,
  fi_user_id        INT UNSIGNED NULL,
  -- jejak waktu
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at      DATETIME     NULL,
  mechanic_started_at DATETIME   NULL,
  mechanic_done_at  DATETIME     NULL,
  waktu_pengerjaan  INT UNSIGNED NULL COMMENT 'detik',
  fi_started_at     DATETIME     NULL,
  fi_done_at        DATETIME     NULL,
  fi_rejected_at    DATETIME     NULL,
  catatan_inspeksi  TEXT         NULL,
  fi_nama           VARCHAR(100) NULL,
  fi_paraf          VARCHAR(255) NULL,
  cancelled_at      DATETIME     NULL,
  cancel_reason     VARCHAR(255) NULL,
  -- billing
  biaya_jasa         INT UNSIGNED NULL,
  subtotal_sparepart INT UNSIGNED NULL,
  diskon_persen      DECIMAL(5,2) NULL,
  diskon_amount      INT UNSIGNED NULL,
  grand_total        INT UNSIGNED NULL,
  billing_at         DATETIME     NULL,
  billing_user_id    INT UNSIGNED NULL,
  UNIQUE KEY uq_queue_per_day (queue_date, queue_number),
  KEY idx_status (status),
  KEY idx_plat (plat_nomor),
  FOREIGN KEY (promo_id)         REFERENCES promos(id) ON DELETE SET NULL,
  FOREIGN KEY (registered_by)    REFERENCES users(id)  ON DELETE SET NULL,
  FOREIGN KEY (sa_user_id)       REFERENCES users(id)  ON DELETE SET NULL,
  FOREIGN KEY (mechanic_user_id) REFERENCES users(id)  ON DELETE SET NULL,
  FOREIGN KEY (fi_user_id)       REFERENCES users(id)  ON DELETE SET NULL,
  FOREIGN KEY (billing_user_id)  REFERENCES users(id)  ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE queue_alasan (
  queue_id INT UNSIGNED NOT NULL,
  alasan   VARCHAR(50)  NOT NULL,
  PRIMARY KEY (queue_id, alasan),
  FOREIGN KEY (queue_id) REFERENCES service_queue(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE queue_jenis_pekerjaan (
  queue_id           INT UNSIGNED NOT NULL,
  jenis_pekerjaan_id INT UNSIGNED NOT NULL,
  biaya_jasa         INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (queue_id, jenis_pekerjaan_id),
  FOREIGN KEY (queue_id) REFERENCES service_queue(id) ON DELETE CASCADE,
  FOREIGN KEY (jenis_pekerjaan_id) REFERENCES jenis_pekerjaan(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Sparepart yang dibutuhkan (snapshot nama & harga saat dipilih)
CREATE TABLE queue_spareparts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_id     INT UNSIGNED NOT NULL,
  sparepart_id INT UNSIGNED NULL,
  nama         VARCHAR(150) NOT NULL,
  harga        INT UNSIGNED NOT NULL,
  qty          INT UNSIGNED NOT NULL,
  source       ENUM('pkb','tambahan') NOT NULL DEFAULT 'pkb',
  qty_received INT UNSIGNED NOT NULL DEFAULT 0,
  received_at  DATETIME NULL,
  received_by  INT UNSIGNED NULL,
  issued_at    DATETIME NULL,
  issued_by    INT UNSIGNED NULL,
  qty_issued   INT UNSIGNED NOT NULL DEFAULT 0,
  handover_id  INT UNSIGNED NULL,
  line_status  ENUM('aktif','ditolak') NOT NULL DEFAULT 'aktif',
  FOREIGN KEY (queue_id)     REFERENCES service_queue(id) ON DELETE CASCADE,
  FOREIGN KEY (sparepart_id) REFERENCES spareparts(id)    ON DELETE SET NULL,
  FOREIGN KEY (received_by)  REFERENCES users(id)         ON DELETE SET NULL,
  FOREIGN KEY (issued_by)    REFERENCES users(id)         ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Permintaan sparepart: diminta -> diserahkan -> diterima ----------
CREATE TABLE sparepart_requests (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_id         INT UNSIGNED NOT NULL,
  mechanic_user_id INT UNSIGNED NOT NULL,
  status           ENUM('diminta','diserahkan','diterima') NOT NULL DEFAULT 'diminta',
  requested_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  issued_by        INT UNSIGNED NULL,
  issued_at        DATETIME NULL,
  received_at      DATETIME NULL,
  KEY idx_req_status (status),
  FOREIGN KEY (queue_id)         REFERENCES service_queue(id) ON DELETE CASCADE,
  FOREIGN KEY (mechanic_user_id) REFERENCES users(id),
  FOREIGN KEY (issued_by)        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE sparepart_request_items (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id   INT UNSIGNED NOT NULL,
  sparepart_id INT UNSIGNED NULL,
  nama         VARCHAR(150) NOT NULL,
  harga        INT UNSIGNED NOT NULL,
  qty          INT UNSIGNED NOT NULL,
  FOREIGN KEY (request_id)   REFERENCES sparepart_requests(id) ON DELETE CASCADE,
  FOREIGN KEY (sparepart_id) REFERENCES spareparts(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Mekanik: absensi & jeda pekerjaan ----------
CREATE TABLE attendance_log (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id   INT UNSIGNED NOT NULL,
  action    ENUM('in','out') NOT NULL,
  logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_att_user (user_id, logged_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE job_pauses (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_id   INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  alasan     VARCHAR(50)  NOT NULL,
  keterangan VARCHAR(255) NULL,
  paused_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resumed_at DATETIME NULL,
  FOREIGN KEY (queue_id) REFERENCES service_queue(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)  REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------- Final Inspector ----------
CREATE TABLE fi_checklist_results (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_id INT UNSIGNED NOT NULL,
  item     VARCHAR(100) NOT NULL,
  passed   TINYINT(1)   NOT NULL DEFAULT 0,
  UNIQUE KEY uq_fi_item (queue_id, item),
  FOREIGN KEY (queue_id) REFERENCES service_queue(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- lcr_list menunjuk ke service_queue, jadi FK ditambahkan setelah service_queue ada
ALTER TABLE lcr_list
  ADD CONSTRAINT fk_lcr_queue FOREIGN KEY (done_queue_id) REFERENCES service_queue(id) ON DELETE SET NULL;

-- ---------- Tugas Service (checklist mekanik) ----------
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

-- ---------- Pengajuan tambahan dari mekanik (menunggu persetujuan SA) ----------
CREATE TABLE job_additions (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  queue_id      INT UNSIGNED NOT NULL,
  type          ENUM('pekerjaan','sparepart') NOT NULL,
  title         VARCHAR(150) NULL,
  description   VARCHAR(255) NULL,
  sparepart_id  INT UNSIGNED NULL,
  qty           INT UNSIGNED NULL,
  biaya_jasa    INT UNSIGNED NOT NULL DEFAULT 0,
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

-- ---------- Antrian serah terima sparepart (Partmen) ----------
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

ALTER TABLE queue_spareparts
  ADD CONSTRAINT fk_qs_handover FOREIGN KEY (handover_id) REFERENCES parts_handover(id) ON DELETE SET NULL;

-- ---------- Riwayat pergerakan stok ----------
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

-- ---------- Catatan tindakan penting (mis. hapus PKB) ----------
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
