<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/progress.php';
require_once __DIR__ . '/../includes/monitor.php';
require_role('sa');

$rows = progress_rows(db(), 'sa');
$cnt = fn($g) => count(array_filter($rows, fn($r) => $r['group'] === $g));

render_monitor([
    'pageTitle' => 'Antrian Selesai', 'backText' => 'Kembali ke Daftar Antrian', 'backHref' => 'sa/queue.php',
    'title' => 'Antrian Selesai', 'subtitle' => 'Pantau progres PKB setelah penerimaan, dari pengerjaan hingga selesai inspeksi. Tidak semua kendaraan di daftar ini sudah selesai.',
    'search' => 'Cari PKB, plat nomor, atau pelanggan',
    'tabs' => progress_tabs($rows, ['dikerjakan' => 'Dikerjakan', 'final' => 'Final Inspection', 'delayed' => 'Delayed', 'selesai' => 'Selesai']),
    'cols' => ['Antrian', 'PKB / durasi servis', 'Kendaraan', 'Pelanggan', 'Ringkasan servis', 'Mekanik / penugasan', 'Status pekerjaan', 'Tindakan'],
    'rows' => $rows,
    'foot' => ['Data progres pekerjaan', 'Prioritas tinjauan: Delayed ditampilkan lebih dahulu'],
    'guide' => ['title' => 'Panduan status PKB', 'note' => 'Pembuatan billing dilakukan terpisah setelah pekerjaan dan inspeksi selesai.', 'items' => [
        ['Dikerjakan', '#0b5a9c', 'Pekerjaan sedang ditangani mekanik.'],
        ['Final Inspection', '#9a6200', 'Menunggu atau menjalani inspeksi akhir; belum selesai.'],
        ['Delayed', '#b42318', 'Sisa timer servis 00:00, pekerjaan belum tuntas. Bukan jeda istirahat.'],
        ['Selesai', '#17794a', 'Seluruh pekerjaan dan inspeksi akhir telah selesai.'],
    ]],
]);
