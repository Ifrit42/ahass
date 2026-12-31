-- Data awal untuk development. Jalankan SETELAH schema.sql.
USE ahass_app;
SET NAMES utf8mb4;

-- Semua akun demo berpassword: 1234  (WAJIB diganti sebelum dipakai sungguhan)
INSERT INTO users (username, password_hash, full_name) VALUES
 ('sa01',       '$2y$10$Sut3g9l3xzN9IuZGTmYrueceRsrpsoi8pn3Gh0ssxkKOqoPKTCiWG', 'Ketut Budi Darsana'),
 ('mechanic01', '$2y$10$Sut3g9l3xzN9IuZGTmYrueceRsrpsoi8pn3Gh0ssxkKOqoPKTCiWG', 'Wayan Mekanik'),
 ('fi01',       '$2y$10$Sut3g9l3xzN9IuZGTmYrueceRsrpsoi8pn3Gh0ssxkKOqoPKTCiWG', 'Made Inspector'),
 ('partmen01',  '$2y$10$Sut3g9l3xzN9IuZGTmYrueceRsrpsoi8pn3Gh0ssxkKOqoPKTCiWG', 'Nyoman Partmen'),
 ('demo01',     '$2y$10$Sut3g9l3xzN9IuZGTmYrueceRsrpsoi8pn3Gh0ssxkKOqoPKTCiWG', 'Demo Semua Role');

INSERT INTO user_roles (user_id, role)
SELECT id, 'sa'              FROM users WHERE username IN ('sa01','demo01')
UNION ALL SELECT id, 'mechanic'        FROM users WHERE username IN ('mechanic01','demo01')
UNION ALL SELECT id, 'final_inspector' FROM users WHERE username IN ('fi01','demo01')
UNION ALL SELECT id, 'partmen'         FROM users WHERE username IN ('partmen01','demo01');

INSERT INTO promos (nama, diskon_persen, aktif) VALUES
 ('AHASS Merdeka', 0, 1),
 ('Diskon Lebaran', 10, 1),
 ('Cuci Motor Gratis', 0, 0);

INSERT INTO spareparts (kode, nama, keterangan, harga, satuan, stok) VALUES
 ('08232-M99-K1JN1', 'Oli Mesin AHM MPX2 0,8L', 'Matic • SAE 10W-30',     56000,  'botol', 48),
 ('06455-K59-A70',   'Kampas Rem Depan',        'Honda Vario 125 / 150',  68000,  'set',   24),
 ('31916-K44-V01',   'Busi NGK CPR9EA-9',       'Honda BeAT / Scoopy',    22000,  'pcs',   32),
 ('17210-K81-N00',   'Filter Udara',            'Honda BeAT eSP',         52000,  'pcs',   18),
 ('23100-K59-A12',   'V-Belt',                  'Honda Vario 125 / 150',  145000, 'pcs',   4),
 ('22123-K44-V00',   'Roller Set',              'Honda BeAT / Scoopy',    58000,  'set',   12),
 ('08234-M99-K8LN1', 'Oli Gardan AHM 120ml',    'Honda matic',            23000,  'botol', 3),
 ('31500-KZR-601',   'Aki GTZ6V',               'Honda Vario 125 / 150',  285000, 'pcs',   0);

INSERT INTO jenis_pekerjaan (nama, biaya_jasa) VALUES
 ('Service Berkala', 50000), ('Ganti Oli', 18000), ('Tune Up', 75000), ('Perbaikan', 40000),
 ('Klaim Garansi', 0), ('Cuci Motor', 15000), ('Ganti Sparepart', 25000), ('Lainnya', 0);

-- Contoh daftar LCR (data fiktif untuk uji coba). Hapus/ganti dengan data kampanye asli.
INSERT INTO lcr_list (no_rangka, kampanye, status, done_at) VALUES
 ('MH1JM9115NK000001', 'Contoh: Recall pompa bensin Vario 125', 'pending', NULL),
 ('MH1JM9115NK000002', 'Contoh: Recall pompa bensin Vario 125', 'done', '2026-09-15 10:30:00');
