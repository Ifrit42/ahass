<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';
require_once __DIR__ . '/../includes/queue_list.php';
require_role('final_inspector');

$uid = current_user()['id'];
$st = db()->prepare(
    "SELECT s.id, s.queue_number, s.plat_nomor, s.status, s.created_at, s.fi_rejected_at, c.tipe_motor, COALESCE(c.nama, s.nama) AS cust
       FROM service_queue s LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
      WHERE s.status = 'mechanic_done' OR (s.status = 'final_inspector_in_progress' AND s.fi_user_id = ?)
      ORDER BY (s.status = 'final_inspector_in_progress') DESC, s.queue_date, s.queue_number");
$st->execute([$uid]);
$list = [];
foreach ($st->fetchAll() as $r) {
    $mine = $r['status'] === 'final_inspector_in_progress';
    $list[] = [
        'code' => queue_code($r['queue_number']), 'title' => format_plat($r['plat_nomor']), 'sub' => $r['tipe_motor'] ?? '',
        'note' => $r['fi_rejected_at'] && !$mine ? 'Pernah dikembalikan ke mekanik' : '',
        'cust' => $r['cust'], 'time' => date('H:i', strtotime($r['created_at'])), 'badge' => $mine ? ['Diperiksa', 'st-work'] : ['Menunggu', 'st-wait'],
        'btn' => $mine ? ['label' => 'Lanjutkan', 'href' => 'fi/inspect.php?id=' . (int)$r['id']]
                       : ['label' => 'Kerjakan', 'post' => ['action' => 'fi/inspect.php', 'fields' => ['id' => (int)$r['id'], 'action' => 'start']]],
        'search' => $r['plat_nomor'] . ' ' . format_plat($r['plat_nomor']) . ' ' . $r['cust'] . ' ' . ($r['tipe_motor'] ?? ''),
    ];
}
render_queue_page([
    'pageTitle' => 'Daftar Antrian Inspeksi', 'backText' => 'Kembali ke beranda', 'backHref' => 'home.php',
    'title' => 'Daftar Antrian Inspeksi', 'subtitle' => 'Kelola antrian inspeksi motor',
    'search' => 'Cari plat nomor atau pelanggan', 'empty' => 'Belum ada motor yang menunggu inspeksi.', 'rows' => $list,
    'actions' => [['label' => 'Tugas Selesai', 'href' => 'fi/done.php', 'class' => 'btn-outline-primary', 'icon' => 'bi-card-checklist']],
]);
