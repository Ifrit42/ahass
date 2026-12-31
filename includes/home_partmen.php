<?php
/** Beranda Partmen (desain: kartu sapaan + Menu Partmen). Di-include oleh home.php. */
require_once __DIR__ . '/partmen.php';

$pdo = db();
ensure_all_pkb_handovers($pdo);
$waiting = (int)$pdo->query("SELECT COUNT(*) FROM parts_handover WHERE status = 'menunggu'")->fetchColumn();

$menu = [
    ['Kelola Sparepart',       'Input kiriman baru sparepart & scan barcode sparepart', 'bi-list-ul',  'partmen/manage.php'],
    ['Serah Terima Sparepart', 'Serah terima sparepart dengan customer atau mekanik',   'bi-tag',      'partmen/queue.php'],
    ['Suku Cadang',            'Cek stok sparepart',                                    'bi-boxes',    'partmen/stock.php'],
];

$pageTitle = 'Beranda';
require __DIR__ . '/header.php';
?>
<div class="row g-4 align-items-stretch">
  <div class="col-12 col-lg-5">
    <div class="partmen-hero h-100 d-flex flex-column">
      <div class="hero-avatar"><i class="bi bi-person-fill"></i></div>
      <div class="hero-line"></div>
      <h1 class="hero-title">Hello, <?= e(current_user()['full_name']) ?></h1>
      <div class="opacity-75">Partmen • <?= e(workshop_name()) ?></div>

      <div class="card p-3 mt-auto hero-queue">
        <div class="fw-semibold">Antrian menunggu</div>
        <div class="d-flex align-items-baseline gap-2">
          <span class="display-4 fw-bold" style="color:var(--brand)"><?= $waiting ?></span>
          <span class="text-secondary">pelanggan</span>
        </div>
        <div class="small text-secondary"><?= $waiting === 0 ? 'Belum ada pelanggan dalam antrian.' : "Ada $waiting antrian serah terima yang menunggu dikerjakan." ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-7 d-flex flex-column justify-content-center">
    <h2 class="h2 fw-bold page-title mb-1">Menu Partmen</h2>
    <p class="text-secondary mb-3">Pilih menu untuk memulai layanan pelanggan.</p>
    <?php foreach ($menu as [$title, $desc, $icon, $href]): ?>
      <a class="menu-row card mb-3" href="<?= e(url($href)) ?>">
        <span class="menu-icon"><i class="bi <?= e($icon) ?>"></i></span>
        <span class="flex-grow-1"><span class="d-block fw-bold"><?= e($title) ?></span><span class="small text-secondary"><?= e($desc) ?></span></span>
        <span class="arrow-circle"><i class="bi bi-arrow-right"></i></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>