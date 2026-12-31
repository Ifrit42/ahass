<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';   // tanggal_id()
require_once __DIR__ . '/../includes/partmen.php';
require_role('partmen');

$pdo = db();
ensure_all_pkb_handovers($pdo);   // PKB lama yang belum punya antrian

$base = "SELECT h.id, h.handover_no, h.kind, h.created_at, h.done_at, h.recipient_name, s.plat_nomor,
                COALESCE(c.nama, s.nama) AS pelanggan, u.full_name AS peminta,
                (SELECT q.nama FROM queue_spareparts q WHERE q.handover_id = h.id AND q.line_status = 'aktif' ORDER BY q.id LIMIT 1) AS part_first,
                (SELECT COUNT(*) FROM queue_spareparts q WHERE q.handover_id = h.id AND q.line_status = 'aktif') AS n_lines
           FROM parts_handover h
           JOIN service_queue s ON s.id = h.queue_id
           LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
           LEFT JOIN users u ON u.id = h.requested_by AND h.kind = 'tambahan'";
$rows = $pdo->query("$base WHERE h.status = 'menunggu' ORDER BY h.created_at, h.id")->fetchAll();
$done = $pdo->query("$base WHERE h.status = 'selesai' AND DATE(h.done_at) = CURDATE() ORDER BY h.done_at DESC LIMIT 20")->fetchAll();
$next = $rows[0] ?? null;

$pageTitle = 'Daftar Antrian Serah Terima Sparepart';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <a class="text-decoration-none fw-semibold" href="<?= url('home.php') ?>"><i class="bi bi-arrow-left me-1"></i>Kembali ke beranda</a>
  <span class="text-secondary small">Partmen • <?= e(tanggal_id()) ?></span>
</div>
<h1 class="page-title mb-1">Daftar Antrian Serah Terima Sparepart</h1>
<p class="text-secondary">Kelola antrian sparepart</p>

<div class="row g-3">
  <div class="col-12 col-xl-9">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h2 class="h5 fw-bold mb-0">Antrian menunggu <span class="status-pill ms-1" id="queueCount"><?= count($rows) ?></span></h2>
      <div class="input-group search-box">
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="queueSearch" placeholder="Cari nama pelanggan" autocomplete="off">
      </div>
    </div>

    <?php if (!$rows): ?>
      <div class="card p-5 text-center text-secondary"><i class="bi bi-inbox display-3"></i><p class="mt-2 mb-0 fw-semibold">Belum ada antrian serah terima.</p></div>
    <?php endif; ?>

    <div id="queueList">
    <?php foreach ($rows as $i => $r): $first = $i === 0; ?>
      <div class="hq-row <?= $first ? 'is-next' : '' ?>" data-search="<?= e(strtolower($r['pelanggan'] . ' ' . $r['plat_nomor'] . ' ' . ($r['peminta'] ?? '') . ' ' . $r['part_first'])) ?>">
        <div class="hq-chip <?= $first ? 'on' : '' ?>"><small>ANTRIAN</small><b><?= e(handover_code((int)$r['handover_no'])) ?></b></div>
        <div class="hq-main">
          <div class="hq-title"><?= e($r['part_first'] ?? 'Sparepart') ?><?php if ((int)$r['n_lines'] > 1): ?> <span class="text-secondary fw-normal fs-6">+<?= (int)$r['n_lines'] - 1 ?> lainnya</span><?php endif; ?></div>
          <div class="hq-sub"><?= e(format_plat($r['plat_nomor'])) ?><?php if ($r['kind'] === 'tambahan'): ?> · <span class="text-warning-emphasis">tambahan dari <?= e($r['peminta'] ?? 'mekanik') ?></span><?php endif; ?></div>
        </div>
        <div class="hq-col"><small>Pelanggan</small><b><?= e($r['pelanggan']) ?></b></div>
        <div class="hq-col"><small>Waktu daftar</small><b><i class="bi bi-clock me-1"></i><?= e(date('H:i', strtotime($r['created_at']))) ?></b></div>
        <span class="st-pill st-wait"><i class="dot"></i>Menunggu</span>
        <a class="btn btn-sm hq-btn <?= $first ? 'btn-primary' : '' ?>" href="<?= url('partmen/handover.php?id=' . (int)$r['id']) ?>">Kerjakan <i class="bi bi-chevron-right ms-1"></i></a>
      </div>
    <?php endforeach; ?>
    </div>
    <div class="small text-secondary mt-2" id="queueFooter">Menampilkan <?= count($rows) ?> dari <?= count($rows) ?> antrian</div>

    <?php if ($done): ?>
      <h2 class="h6 fw-bold text-secondary mt-4">Selesai hari ini</h2>
      <div class="card p-3">
        <?php foreach ($done as $d): ?>
          <a class="d-flex flex-wrap align-items-center gap-2 border-top py-2 text-decoration-none text-body" href="<?= url('partmen/handover.php?id=' . (int)$d['id']) ?>">
            <span class="queue-chip"><?= e(handover_code((int)$d['handover_no'])) ?></span>
            <span class="fw-semibold"><?= e($d['part_first'] ?? 'Sparepart') ?></span>
            <span class="small text-secondary"><?= e(format_plat($d['plat_nomor'])) ?> · diserahkan ke <?= e($d['recipient_name'] ?? '-') ?> · <?= e(date('H:i', strtotime($d['done_at']))) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="col-12 col-xl-3">
    <div class="queue-side">
      <i class="bi bi-list-ul fs-3"></i>
      <div class="fw-bold fs-5 mt-2">Antrian hari ini</div>
      <div class="d-flex align-items-baseline gap-2"><span class="display-3 fw-bold"><?= count($rows) ?></span><span>pelanggan menunggu</span></div>
      <hr class="border-light opacity-25">
      <div class="small opacity-75">Antrian berikutnya</div>
      <?php if ($next): ?>
        <div class="d-flex justify-content-between align-items-baseline gap-2"><span class="fw-bold fs-5"><?= e($next['part_first'] ?? 'Sparepart') ?></span><span class="fw-bold">#<?= e(handover_code((int)$next['handover_no'])) ?></span></div>
        <div class="small opacity-75 mt-1">Terdaftar pukul <?= e(date('H:i', strtotime($next['created_at']))) ?></div>
      <?php else: ?>
        <div class="fw-semibold">Tidak ada antrian</div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>