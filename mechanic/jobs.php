<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';
require_once __DIR__ . '/../includes/queue_list.php';
require_role('mechanic');

$pdo = db();
$uid = current_user()['id'];
$att = attendance_state($pdo, $uid);

$st = $pdo->prepare(
    "SELECT s.id, s.queue_number, s.plat_nomor, s.nama, s.created_at, s.lcr_status, s.catatan_inspeksi, s.fi_rejected_at, s.mechanic_user_id,
            c.tipe_motor, COALESCE(c.nama, s.nama) AS cust, (s.mechanic_started_at IS NOT NULL) AS started,
            EXISTS(SELECT 1 FROM job_pauses p WHERE p.queue_id = s.id AND p.resumed_at IS NULL) AS paused
       FROM service_queue s LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
      WHERE s.status = 'mechanic_in_progress' AND (s.mechanic_user_id IS NULL OR s.mechanic_user_id = ?)
      ORDER BY (s.mechanic_user_id IS NULL), s.queue_date, s.queue_number");
$st->execute([$uid]);

$list = [];
foreach ($st->fetchAll() as $r) {
    $note = '';
    if ($r['catatan_inspeksi'] && $r['fi_rejected_at']) $note = 'Dikembalikan inspector: ' . $r['catatan_inspeksi'];
    elseif (($r['lcr_status'] ?? '') === 'belum_dilakukan') $note = 'LCR belum dilakukan';
    $badge = !$r['started'] ? ['Menunggu', 'st-wait'] : ($r['paused'] ? ['Ditunda', 'st-final'] : ['Dikerjakan', 'st-work']);
    $list[] = [
        'code' => queue_code($r['queue_number']), 'title' => format_plat($r['plat_nomor']), 'sub' => $r['tipe_motor'] ?? '', 'note' => $note,
        'cust' => $r['cust'], 'time' => date('H:i', strtotime($r['created_at'])), 'badge' => $badge,
        'btn' => ['label' => $r['started'] ? 'Lanjutkan' : 'Kerjakan', 'href' => 'mechanic/job.php?id=' . (int)$r['id']],
        'search' => $r['plat_nomor'] . ' ' . format_plat($r['plat_nomor']) . ' ' . $r['cust'] . ' ' . ($r['tipe_motor'] ?? ''),
    ];
}
$notice = $att['clocked_in'] ? '' : '<div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 mb-0"><span><i class="bi bi-exclamation-triangle-fill me-1"></i>Anda belum clock in. Clock in dulu untuk mulai mengerjakan antrian.</span><a class="btn btn-sm btn-warning" href="' . e(url('mechanic/checkin.php')) . '">Clock In sekarang</a></div>';

render_queue_page([
    'pageTitle' => 'Daftar Antrian Service', 'backText' => 'Kembali ke beranda', 'backHref' => 'home.php',
    'title' => 'Daftar Antrian Service', 'subtitle' => 'Kelola antrian servis motor',
    'search' => 'Cari plat nomor atau pelanggan', 'empty' => 'Belum ada antrian service.', 'rows' => $list, 'notice' => $notice,
]);
