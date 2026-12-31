<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';
require_role('mechanic');

$pdo = db();
$uid = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    try {
        $pdo->beginTransaction();
        // kunci baris user: klik ganda / dua tab tidak membuat catatan ganda
        $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$uid]);
        $state = attendance_state($pdo, $uid);

        if ($action === 'in') {
            if ($state['clocked_in']) {
                flash('info', 'Anda sudah clock in hari ini.');
            } else {
                $pdo->prepare("INSERT INTO attendance_log (user_id, action) VALUES (?, 'in')")->execute([$uid]);
                flash('success', 'Clock in berhasil. Selamat bekerja!');
            }
        } elseif ($action === 'out') {
            if (!$state['clocked_in']) {
                flash('info', 'Anda belum clock in.');
            } elseif ($run = running_job($pdo, $uid)) {
                throw new RuntimeException('Masih ada pekerjaan berjalan (' . queue_code($run['queue_number']) . ' ' . format_plat($run['plat_nomor'])
                    . '). Tunda atau selesaikan dulu sebelum clock out.');
            } else {
                $pdo->prepare("INSERT INTO attendance_log (user_id, action) VALUES (?, 'out')")->execute([$uid]);
                flash('success', 'Clock out berhasil. Sampai jumpa!');
            }
        }
        $pdo->commit();
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
    }
    redirect('mechanic/checkin.php');
}

$att = attendance_state($pdo, $uid);
$st = $pdo->prepare("SELECT action, logged_at FROM attendance_log WHERE user_id = ? AND DATE(logged_at) = CURDATE() ORDER BY id DESC");
$st->execute([$uid]);
$logs = $st->fetchAll();

$pageTitle = 'Check In';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-12 col-md-8 col-lg-5">
    <div class="card p-4 text-center">
      <i class="bi <?= $att['clocked_in'] ? 'bi-check-circle-fill text-success' : 'bi-clock text-secondary' ?>" style="font-size:5rem"></i>
      <h1 class="h4 fw-bold mt-2 <?= $att['clocked_in'] ? 'text-success' : 'text-secondary' ?>">
        <?= $att['clocked_in'] ? 'Sudah Check In' : 'Belum Check In' ?>
      </h1>
      <div class="text-secondary"><?= e(current_user()['full_name']) ?></div>

      <?php if ($att['clocked_in']): ?>
        <div class="mt-2">Check in pukul <strong><?= e(date('H:i', strtotime($att['since']))) ?></strong></div>
        <div class="text-secondary small">Sudah bekerja
          <span class="fw-semibold" data-live-elapsed="<?= (int)$att['elapsed'] ?>"><?= e(format_hms($att['elapsed'])) ?></span>
        </div>
      <?php elseif ($att['forgot_out']): ?>
        <div class="alert alert-warning py-2 mt-3 mb-0 small">Catatan terakhir Anda adalah clock in hari sebelumnya tanpa clock out. Silakan clock in untuk hari ini.</div>
      <?php endif; ?>

      <form method="post" class="mt-4" data-once>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $att['clocked_in'] ? 'out' : 'in' ?>">
        <button class="btn btn-lg w-100 fw-semibold <?= $att['clocked_in'] ? 'btn-secondary' : 'btn-danger' ?>">
          <i class="bi <?= $att['clocked_in'] ? 'bi-box-arrow-right' : 'bi-box-arrow-in-right' ?> me-1"></i>
          <?= $att['clocked_in'] ? 'Check Out' : 'Check In' ?>
        </button>
      </form>
    </div>

    <?php if ($logs): ?>
      <div class="card p-3 mt-3">
        <div class="fw-semibold mb-2">Catatan hari ini</div>
        <ul class="list-unstyled mb-0">
          <?php foreach ($logs as $l): ?>
            <li class="d-flex justify-content-between border-top py-1">
              <span><?= $l['action'] === 'in' ? '<i class="bi bi-box-arrow-in-right text-success"></i> Clock in' : '<i class="bi bi-box-arrow-right text-secondary"></i> Clock out' ?></span>
              <span class="text-secondary"><?= e(date('H:i:s', strtotime($l['logged_at']))) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>