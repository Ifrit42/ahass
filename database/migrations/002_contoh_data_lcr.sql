-- OPSIONAL — data CONTOH (fiktif) untuk mencoba tombol "Cek Nomor Rangka (LCR)".
-- Jalankan setelah 001. Ganti/hapus dengan data kampanye asli saat dipakai sungguhan.
USE ahass_app;
INSERT INTO lcr_list (no_rangka, kampanye, status, done_at) VALUES
 ('MH1JM9115NK000001', 'Contoh: Recall pompa bensin Vario 125', 'pending', NULL),
 ('MH1JM9115NK000002', 'Contoh: Recall pompa bensin Vario 125', 'done', '2026-09-15 10:30:00');