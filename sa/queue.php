<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/queue_list.php';
require_role('sa');

$pdo = db();
$rows = $pdo->query("SELECT s.id, s.queue_number, s.plat_nomor, s.created_at, COALESCE(c.nama, s.nama) AS cust, c.tipe_motor
                       FROM service_queue s LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
                      WHERE s.status = 'waiting' ORDER BY s.queue_date, s.queue_number")->fetchAll();
$pending = (int)$pdo->query("SELECT COUNT(*) FROM job_additions WHERE type = 'pekerjaan' AND status = 'diajukan'")->fetchColumn();

$list = [];
foreach ($rows as $r) {
    $list[] = [
        'code' => queue_code($r['queue_number']), 'title' => format_plat($r['plat_nomor']), 'sub' => $r['tipe_motor'] ?? '',
        'cust' => $r['cust'], 'time' => date('H:i', strtotime($r['created_at'])), 'badge' => ['Menunggu', 'st-wait'],
        'btn' => ['label' => 'Buat PKB', 'href' => 'sa/process.php?id=' . (int)$r['id']],
        'search' => $r['plat_nomor'] . ' ' . format_plat($r['plat_nomor']) . ' ' . $r['cust'] . ' ' . ($r['tipe_motor'] ?? ''),
    ];
}

render_queue_page([
    'pageTitle' => 'Daftar Antrian', 'backText' => 'Kembali ke beranda', 'backHref' => 'home.php',
    'title' => 'Daftar Antrian', 'subtitle' => 'Kelola antrian pelanggan dan buat PKB saat pelanggan siap dilayani',
    'search' => 'Cari plat nomor atau pelanggan', 'empty' => 'Belum ada antrian pelanggan.', 'rows' => $list,
    'actions' => [
        ['label' => 'Antrian Selesai', 'href' => 'sa/done.php', 'class' => 'btn-outline-primary', 'icon' => 'bi-card-checklist'],
        ['label' => 'Pengajuan Mekanik', 'href' => 'sa/additions.php', 'class' => 'btn-outline-primary', 'icon' => 'bi-inbox', 'badge' => $pending],
        ['label' => 'Buat Antrian', 'href' => 'register.php', 'class' => 'btn-primary', 'icon' => 'bi-plus-lg'],
    ],
]);
