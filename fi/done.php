<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/progress.php';
require_once __DIR__ . '/../includes/monitor.php';
require_role('final_inspector');

$rows = progress_rows(db(), 'fi');
$n = fn($g) => count(array_filter($rows, fn($r) => $r['group'] === $g));

render_monitor([
    'pageTitle' => 'Tugas Selesai', 'backText' => 'Kembali ke Daftar Antrian', 'backHref' => 'fi/jobs.php',
    'title' => 'Tugas Selesai', 'subtitle' => 'Pantau status inspeksi akhir PKB, dari belum inspeksi hingga selesai inspeksi. Tidak semua kendaraan di daftar ini sudah selesai diinspeksi.',
    'search' => 'Cari PKB, plat nomor, atau pelanggan',
    'tabs' => progress_tabs($rows, ['selesai' => 'Selesai Inspeksi', 'sedang' => 'Sedang Inspeksi', 'belum' => 'Belum Inspeksi']),
    'cols' => ['Antrian', 'PKB / durasi servis', 'Kendaraan', 'Pelanggan', 'Ringkasan servis', 'Mekanik / penugasan', 'Status inspeksi', 'Tindakan'],
    'rows' => $rows,
    'foot' => ['Status inspeksi hari ini', $n('selesai') . ' selesai inspeksi • ' . $n('sedang') . ' sedang inspeksi • ' . $n('belum') . ' belum inspeksi'],
    'guide' => ['title' => 'Panduan status PKB', 'note' => 'Pembuatan billing dilakukan terpisah setelah pekerjaan dan inspeksi selesai.', 'items' => [
        ['Selesai Inspeksi', '#17794a', 'Inspeksi akhir telah selesai dan kendaraan dinyatakan lulus pemeriksaan.'],
        ['Sedang Inspeksi', '#0b5a9c', 'Inspektor sedang memeriksa hasil servis. Inspeksi akhir belum selesai.'],
        ['Belum Inspeksi', '#9a6200', 'Inspeksi akhir belum dimulai. Kendaraan belum dinyatakan lulus pemeriksaan.'],
    ]],
]);
