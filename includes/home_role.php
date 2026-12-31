<?php
/** Beranda per role (desain: kartu sapaan + "Menu <Role>"). Di-include oleh home.php. */
require_once __DIR__ . '/partmen.php';

$pdo  = db();
$uid  = current_user()['id'];
$role = active_role();

ensure_all_pkb_handovers($pdo);
$one = function (string $sql, array $p = []) use ($pdo): int {
    $st = $pdo->prepare($sql); $st->execute($p); return (int)$st->fetchColumn();
};

$cfg = [
  'sa' => [
    'menu' => [
      ['Daftar Antrian',      'Buat PKB saat pelanggan siap dilayani',            'bi-list-ul',         'sa/queue.php'],
      ['Antrian Selesai',     'Pantau progres PKB hingga selesai inspeksi',       'bi-card-checklist',  'sa/done.php'],
      ['Pengajuan Mekanik',   'Tambahan pekerjaan yang diajukan mekanik',         'bi-inbox',           'sa/additions.php'],
      ['Promo & Biaya Jasa',  'Atur promo dan biaya jasa servis',                 'bi-tag',             'sa/master.php'],
    ],
    'count' => fn() => $one("SELECT COUNT(*) FROM service_queue WHERE status = 'waiting'"),
  ],
  'mechanic' => [
    'menu' => [
      ['Daftar Antrian Tugas', 'Antrian menunggu service',                         'bi-list-ul', 'mechanic/jobs.php'],
      ['Tugas Selesai',        'Riwayat pekerjaan servis yang sudah diselesaikan', 'bi-list-ul', 'mechanic/done.php'],
      ['Clock in',             'Presensi harian mekanik',                          'bi-tag',     'mechanic/checkin.php'],
      ['Suku Cadang',          'Cek daftar stok suku cadang',                      'bi-boxes',   'mechanic/stock.php'],
    ],
    'count' => fn() => $one("SELECT COUNT(*) FROM service_queue WHERE status = 'mechanic_in_progress' AND (mechanic_user_id IS NULL OR mechanic_user_id = ?)", [$uid]),
  ],
  'final_inspector' => [
    'menu' => [
      ['Antrian Inspeksi', 'Antrian menunggu inspeksi',                       'bi-list-ul', 'fi/jobs.php'],
      ['Tugas Selesai',    'Riwayat, status, dan perubahan tugas inspeksi',   'bi-list-ul', 'fi/done.php'],
    ],
    'count' => fn() => $one("SELECT COUNT(*) FROM service_queue WHERE status = 'mechanic_done' OR (status = 'final_inspector_in_progress' AND fi_user_id = ?)", [$uid]),
  ],
  'partmen' => [
    'menu' => [
      ['Kelola Sparepart',       'Input kiriman baru sparepart & scan barcode sparepart', 'bi-list-ul', 'partmen/manage.php'],
      ['Serah Terima Sparepart', 'Serah terima sparepart dengan customer atau mekanik',   'bi-tag',     'partmen/queue.php'],
      ['Suku Cadang',            'Cek stok sparepart',                                    'bi-boxes',   'partmen/stock.php'],
    ],
    'count' => fn() => $one("SELECT COUNT(*) FROM parts_handover WHERE status = 'menunggu'"),
  ],
][$role];

$waiting = ($cfg['count'])();
$label   = role_label($role);

$pageTitle = 'Beranda';
require __DIR__ . '/header.php';
?>
<div class="row g-4 align-items-stretch">
  <div class="col-12 col-lg-5">
    <div class="role-hero h-100">
      <div class="hero-avatar"><i class="bi bi-person-fill"></i></div>
      <div class="hero-line"></div>
      <h1 class="role-title">Hello, <?= e(current_user()['full_name']) ?></h1>
      <div class="opacity-75"><?= e($label) ?> • <?= e(workshop_name()) ?></div>
      <div class="card p-3 mt-auto hero-queue">
        <div class="fw-semibold">Antrian menunggu</div>
        <div class="d-flex align-items-baseline gap-2">
          <span class="display-4 fw-bold" style="color:var(--brand)"><?= $waiting ?></span><span class="text-secondary">pelanggan</span>
        </div>
        <div class="small text-secondary"><?= $waiting === 0 ? 'Belum ada pelanggan dalam antrian.' : "Ada $waiting antrian yang menunggu dikerjakan." ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-7 d-flex flex-column justify-content-center">
    <h2 class="page-title mb-1" style="font-size:1.9rem">Menu <?= e($label) ?></h2>
    <p class="text-secondary mb-3">Pilih menu untuk memulai layanan pelanggan.</p>
    <?php foreach ($cfg['menu'] as [$title, $desc, $icon, $href]): ?>
      <a class="menu-row card" href="<?= e(url($href)) ?>">
        <span class="menu-icon"><i class="bi <?= e($icon) ?>"></i></span>
        <span class="flex-grow-1"><span class="d-block fw-bold"><?= e($title) ?></span><span class="small text-secondary"><?= e($desc) ?></span></span>
        <span class="arrow-circle"><i class="bi bi-arrow-right"></i></span>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
