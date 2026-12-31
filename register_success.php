<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT queue_number, queue_date, plat_nomor, nama, created_at FROM service_queue WHERE id = ?');
$stmt->execute([$id]);
$q = $stmt->fetch();
if (!$q) {
    flash('danger', 'Data pendaftaran tidak ditemukan.');
    redirect('home.php');
}

$pageTitle = 'Pendaftaran Berhasil';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-12 col-md-8 col-lg-5">
    <div class="card p-4 text-center">
      <i class="bi bi-check-circle-fill text-success" style="font-size:4rem"></i>
      <h1 class="h4 fw-bold mt-2">Pendaftaran Berhasil!</h1>
      <p class="text-secondary mb-3">Nomor antrian Anda</p>
      <div class="queue-code mb-3"><?= e(queue_code($q['queue_number'])) ?></div>
      <div><span class="plate fs-5"><?= e(format_plat($q['plat_nomor'])) ?></span></div>
      <div class="mt-2 fw-semibold"><?= e($q['nama']) ?></div>
      <div class="small text-secondary mb-4"><?= e(date('d M Y, H:i', strtotime($q['created_at']))) ?></div>
      <div class="d-grid gap-2">
        <a class="btn btn-primary" href="<?= url('register.php') ?>">Daftar Motor Lain</a>
        <a class="btn btn-outline-primary" href="<?= url(active_role() === 'sa' ? 'sa/queue.php' : 'home.php') ?>">
          <?= active_role() === 'sa' ? 'Lihat Daftar Antrian' : 'Kembali ke Beranda' ?>
        </a>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
