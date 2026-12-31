<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';
require_once __DIR__ . '/../includes/queue_list.php';
require_role('mechanic');

$uid = current_user()['id'];
$st = db()->prepare(
    "SELECT s.id, s.queue_number, s.plat_nomor, s.status, s.waktu_pengerjaan, s.mechanic_done_at, c.tipe_motor, COALESCE(c.nama, s.nama) AS cust
       FROM service_queue s LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
      WHERE s.mechanic_user_id = ? AND s.status IN ('mechanic_done','final_inspector_in_progress','final_inspector_done','billing_done')
      ORDER BY s.mechanic_done_at DESC LIMIT 50");
$st->execute([$uid]);
$list = [];
foreach ($st->fetchAll() as $r) {
    $label = ['mechanic_done' => ['Menunggu FI', 'st-final'], 'final_inspector_in_progress' => ['Final Inspection', 'st-final']][$r['status']] ?? ['Selesai', 'st-done'];
    $list[] = [
        'code' => queue_code($r['queue_number']), 'title' => format_plat($r['plat_nomor']), 'sub' => $r['tipe_motor'] ?? '',
        'note' => $r['waktu_pengerjaan'] !== null ? 'Waktu ' . format_hms((int)$r['waktu_pengerjaan']) : '',
        'cust' => $r['cust'], 'time' => $r['mechanic_done_at'] ? date('H:i', strtotime($r['mechanic_done_at'])) : '-', 'badge' => $label,
        'btn' => ['label' => 'Lihat', 'href' => 'mechanic/job.php?id=' . (int)$r['id']],
        'search' => $r['plat_nomor'] . ' ' . format_plat($r['plat_nomor']) . ' ' . $r['cust'],
    ];
}
render_queue_page([
    'pageTitle' => 'Tugas Selesai', 'backText' => 'Kembali ke beranda', 'backHref' => 'home.php',
    'title' => 'Tugas Selesai', 'subtitle' => 'Riwayat pekerjaan servis yang sudah diselesaikan',
    'listTitle' => 'Pekerjaan selesai', 'search' => 'Cari plat nomor atau pelanggan', 'empty' => 'Belum ada pekerjaan yang selesai.',
    'timeLabel' => 'Waktu selesai', 'rows' => $list,
    'side' => ['title' => 'Riwayat Anda', 'unit' => 'pekerjaan selesai', 'next' => 'Terakhir selesai', 'at' => 'Selesai pukul'],
]);
