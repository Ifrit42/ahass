<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';   // tanggal_id()
require_once __DIR__ . '/../includes/partmen.php';
require_once __DIR__ . '/../includes/form.php';       // text_len()
require_role('partmen');

$pdo = db();
$uid = current_user()['id'];
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare("SELECT h.*, s.plat_nomor, s.status AS qstatus, s.mechanic_user_id, c.tipe_motor, COALESCE(c.nama, s.nama) AS pelanggan,
                            u.full_name AS peminta, ru.full_name AS penerima
                       FROM parts_handover h JOIN service_queue s ON s.id = h.queue_id
                       LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
                       LEFT JOIN users u ON u.id = h.requested_by
                       LEFT JOIN users ru ON ru.id = h.recipient_user_id
                      WHERE h.id = ?");
$st->execute([$id]);
$h = $st->fetch();
if (!$h) { flash('danger', 'Antrian serah terima tidak ditemukan.'); redirect('partmen/queue.php'); }

$mechanics = $pdo->query("SELECT u.id, u.full_name FROM users u JOIN user_roles r ON r.user_id = u.id AND r.role = 'mechanic' WHERE u.is_active = 1 ORDER BY u.full_name")->fetchAll();
$mechIds   = array_map(fn($m) => (int)$m['id'], $mechanics);
$code      = handover_code((int)$h['handover_no']);
$errors    = [];

// ============ Aksi ============
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $note   = trim((string)($_POST['note'] ?? ''));
    $rcpt   = (int)($_POST['recipient'] ?? 0);
    try {
        if (text_len($note) > 255) throw new RuntimeException('Catatan maksimal 255 karakter.');
        if ($action === 'serahkan' && !in_array($rcpt, $mechIds, true)) {
            $errors['recipient'] = 'Pilih mekanik penerima sparepart.';
        } elseif ($action === 'tolak' && ($h['kind'] !== 'tambahan' || $note === '')) {
            if ($h['kind'] !== 'tambahan') throw new RuntimeException('Sparepart dari PKB tidak bisa ditolak. Minta SA mengubah PKB bila perlu.');
            $errors['note'] = 'Tulis alasan penolakan (mis. stok habis) agar mekanik tahu.';
        } elseif (!in_array($action, ['serahkan', 'tolak'], true)) {
            throw new RuntimeException('Aksi tidak dikenal.');
        }

        if (!$errors) {
            $pdo->beginTransaction();
            // kunci antrian: dua Partmen menekan "Serahkan" bersamaan -> hanya satu yang jalan, stok tidak berkurang dua kali
            $lk = $pdo->prepare("SELECT h.status, s.status AS qstatus FROM parts_handover h JOIN service_queue s ON s.id = h.queue_id WHERE h.id = ? FOR UPDATE");
            $lk->execute([$id]);
            $row = $lk->fetch();
            if (!$row || $row['status'] !== 'menunggu') throw new RuntimeException('Antrian ini sudah diselesaikan atau dibatalkan.');
            if ($row['qstatus'] !== 'mechanic_in_progress') throw new RuntimeException('PKB ini sudah tidak aktif di mekanik.');

            $ln = $pdo->prepare("SELECT id, sparepart_id, nama, qty, qty_issued FROM queue_spareparts WHERE handover_id = ? AND line_status = 'aktif' ORDER BY id FOR UPDATE");
            $ln->execute([$id]);
            $lines = $ln->fetchAll();

            if ($action === 'serahkan') {
                if (!$lines) throw new RuntimeException('Tidak ada sparepart di antrian ini.');
                $done = 0;
                foreach ($lines as $l) {
                    $delta = (int)$l['qty'] - (int)$l['qty_issued'];
                    if ($delta <= 0) continue;
                    if (!$l['sparepart_id']) throw new RuntimeException($l['nama'] . ' sudah tidak ada di katalog.');
                    stock_move($pdo, (int)$l['sparepart_id'], 'keluar', -$delta, 'handover', $id, "Serah terima $code · PKB " . $h['plat_nomor'], $uid);
                    $pdo->prepare('UPDATE queue_spareparts SET qty_issued = qty, issued_at = NOW(), issued_by = ? WHERE id = ?')->execute([$uid, $l['id']]);
                    $done++;
                }
                $name = '';
                foreach ($mechanics as $m) if ((int)$m['id'] === $rcpt) $name = $m['full_name'];
                $pdo->prepare("UPDATE parts_handover SET status = 'selesai', done_at = NOW(), done_by = ?, recipient_user_id = ?, recipient_name = ?, decision_note = ? WHERE id = ?")
                    ->execute([$uid, $rcpt, $name, $note === '' ? null : $note, $id]);
                $pdo->commit();
                flash('success', "$code diserahkan ke $name. Mekanik tinggal mengonfirmasi penerimaan.");
            } else {
                $pdo->prepare("UPDATE queue_spareparts SET line_status = 'ditolak' WHERE handover_id = ?")->execute([$id]);
                $pdo->prepare("UPDATE parts_handover SET status = 'ditolak', done_at = NOW(), done_by = ?, decision_note = ? WHERE id = ?")->execute([$uid, $note, $id]);
                $pdo->commit();
                flash('warning', "$code ditolak. Alasan dikirim ke mekanik.");
            }
            redirect('partmen/queue.php');
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
        redirect('partmen/handover.php?id=' . $id);
    }
}

// ============ Tampilan ============
$open = $h['status'] === 'menunggu';
$st = $pdo->prepare("SELECT q.*, sp.kode, sp.stok, COALESCE(sp.satuan, 'pcs') AS satuan
                       FROM queue_spareparts q LEFT JOIN spareparts sp ON sp.id = q.sparepart_id
                      WHERE q.handover_id = ? " . ($open ? "AND q.line_status = 'aktif'" : '') . ' ORDER BY q.id');
$st->execute([$id]);
$lines = $st->fetchAll();
$short = false;
foreach ($lines as $l) if ($open && (int)$l['sparepart_id'] && (int)$l['stok'] < (int)$l['qty'] - (int)$l['qty_issued']) $short = true;
$defaultRcpt = (int)($_POST['recipient'] ?? ($h['mechanic_user_id'] ?? ($h['kind'] === 'tambahan' ? $h['requested_by'] : 0)));

$pageTitle = 'Serah Terima ' . $code;
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <a class="text-decoration-none fw-semibold" href="<?= url('partmen/queue.php') ?>"><i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Antrian</a>
  <span class="text-secondary small">Partmen • <?= e(tanggal_id()) ?></span>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div><h1 class="page-title mb-1">Serah Terima Sparepart</h1>
    <p class="text-secondary mb-0"><?= $open ? 'Periksa sparepart, lalu serahkan ke mekanik.' : 'Riwayat serah terima.' ?></p></div>
  <?php [$sl, $sc] = ['menunggu' => ['Menunggu', 'st-wait'], 'selesai' => ['Selesai', 'st-ok'], 'ditolak' => ['Ditolak', 'st-out'], 'dibatalkan' => ['Dibatalkan', 'st-wait']][$h['status']]; ?>
  <span class="st-pill <?= e($sc) ?>"><i class="dot"></i><?= e($sl) ?></span>
</div>

<div class="card px-3 py-3 mb-3">
  <div class="d-flex flex-wrap align-items-center gap-3">
    <span class="queue-chip fs-5 px-3 py-2"><?= e($code) ?></span>
    <span class="fw-bold fs-5"><?= e(format_plat($h['plat_nomor'])) ?></span>
    <span class="text-secondary"><?= e($h['tipe_motor'] ?: '') ?></span>
    <span class="ms-md-auto text-secondary">Pelanggan: <span class="text-body"><?= e($h['pelanggan']) ?></span></span>
  </div>
  <?php if ($h['kind'] === 'tambahan'): ?>
    <div class="small mt-2 text-warning-emphasis"><i class="bi bi-plus-circle me-1"></i>Permintaan tambahan dari mekanik <strong><?= e($h['peminta'] ?? '-') ?></strong><?php if ($h['note']): ?> — “<?= e($h['note']) ?>”<?php endif; ?></div>
  <?php endif; ?>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="card p-3 p-md-4 mb-3">
  <h2 class="h5 fw-bold">Sparepart</h2>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Sparepart</th><th class="text-end">Stok</th><th class="text-end"><?= $open ? 'Diserahkan' : 'Jumlah' ?></th><?php if ($open): ?><th></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($lines as $l): $delta = (int)$l['qty'] - (int)$l['qty_issued']; $enough = !$l['sparepart_id'] ? false : (int)$l['stok'] >= $delta; ?>
        <tr class="<?= $l['line_status'] === 'ditolak' ? 'text-decoration-line-through text-secondary' : '' ?>">
          <td><div class="fw-semibold"><?= e($l['nama']) ?></div><div class="small text-secondary"><?= e($l['kode'] ?? '-') ?></div></td>
          <td class="text-end"><?= $l['sparepart_id'] ? (int)$l['stok'] . ' ' . e($l['satuan']) : '-' ?></td>
          <td class="text-end fw-bold"><?= $open ? $delta : (int)$l['qty'] ?> <?= e($l['satuan']) ?><?php if ($open && (int)$l['qty_issued'] > 0): ?><div class="small text-secondary fw-normal">dari <?= (int)$l['qty'] ?> (sebelumnya <?= (int)$l['qty_issued'] ?>)</div><?php endif; ?></td>
          <?php if ($open): ?><td><?= $enough ? '<span class="st-pill st-ok"><i class="dot"></i>Stok cukup</span>' : '<span class="st-pill st-out"><i class="dot"></i>Stok tidak cukup</span>' ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($open): ?>
<form method="post" class="card p-3 p-md-4 mb-3" data-once>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <h2 class="h5 fw-bold">Diserahkan kepada</h2>
  <div class="row g-3">
    <div class="col-12 col-md-6">
      <label class="form-label fw-semibold" for="recipient">Mekanik penerima <span class="text-danger">*</span></label>
      <select class="form-select <?= isset($errors['recipient']) ? 'is-invalid' : '' ?>" id="recipient" name="recipient">
        <option value="">Pilih mekanik...</option>
        <?php foreach ($mechanics as $m): ?><option value="<?= (int)$m['id'] ?>" <?= $defaultRcpt === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['full_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-6">
      <label class="form-label fw-semibold" for="note">Catatan <span class="text-secondary fw-normal">(wajib bila menolak)</span></label>
      <input class="form-control <?= isset($errors['note']) ? 'is-invalid' : '' ?>" id="note" name="note" maxlength="255" value="<?= e($_POST['note'] ?? '') ?>" placeholder="mis. stok habis">
    </div>
  </div>
  <?php if ($short): ?><div class="alert alert-warning py-2 mt-3 mb-0 small"><i class="bi bi-exclamation-triangle me-1"></i>Stok tidak cukup. Tambah stok lewat <a href="<?= url('partmen/receive.php') ?>">Serah Terima Sparepart</a> atau <a href="<?= url('partmen/manage.php') ?>">Kelola Sparepart</a> terlebih dahulu.</div><?php endif; ?>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <button name="action" value="serahkan" class="btn btn-primary fw-semibold px-4" <?= $short ? 'disabled' : '' ?>><i class="bi bi-box-arrow-right me-1"></i>Serahkan Sparepart</button>
    <?php if ($h['kind'] === 'tambahan'): ?>
      <button name="action" value="tolak" class="btn btn-outline-danger fw-semibold" data-confirm-click="Tolak permintaan <?= e($code) ?>?"><i class="bi bi-x-lg me-1"></i>Tolak Permintaan</button>
    <?php endif; ?>
  </div>
</form>
<?php else: ?>
  <div class="card p-3 p-md-4 mb-3">
    <?php if ($h['status'] === 'selesai'): ?>
      <div><i class="bi bi-check-circle-fill text-success me-1"></i>Diserahkan kepada <strong><?= e($h['penerima'] ?? $h['recipient_name'] ?? '-') ?></strong> pada <?= e(date('d/m/Y H:i', strtotime($h['done_at']))) ?>.</div>
    <?php elseif ($h['status'] === 'ditolak'): ?>
      <div class="text-danger"><i class="bi bi-x-circle-fill me-1"></i>Ditolak: <?= e($h['decision_note'] ?? '-') ?></div>
    <?php else: ?>
      <div class="text-secondary">Antrian ini dibatalkan.</div>
    <?php endif; ?>
    <?php if ($h['status'] === 'selesai' && $h['decision_note']): ?><div class="small text-secondary mt-1">Catatan: <?= e($h['decision_note']) ?></div><?php endif; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
