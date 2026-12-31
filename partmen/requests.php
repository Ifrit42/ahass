<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/form.php';
require_role('partmen');

$pdo = db();
$uid = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aid      = (int)($_POST['addition_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $note     = trim((string)($_POST['note'] ?? ''));
    try {
        if (!in_array($decision, ['serahkan', 'tolak'], true)) throw new RuntimeException('Aksi tidak dikenal.');
        if (text_len($note) > 255) throw new RuntimeException('Catatan maksimal 255 karakter.');
        if ($decision === 'tolak' && $note === '') throw new RuntimeException('Tulis alasan penolakan (mis. stok habis) agar mekanik tahu.');

        $pdo->beginTransaction();
        // kunci pengajuan + PKB-nya: dua Partmen menekan bersamaan -> hanya satu yang berlaku
        $st = $pdo->prepare('SELECT a.*, s.status AS qstatus FROM job_additions a JOIN service_queue s ON s.id = a.queue_id WHERE a.id = ? FOR UPDATE');
        $st->execute([$aid]);
        $a = $st->fetch();
        if (!$a || $a['type'] !== 'sparepart') throw new RuntimeException('Permintaan sparepart tidak ditemukan.');
        if ($a['status'] !== 'diajukan') throw new RuntimeException('Permintaan ini sudah diputuskan.');

        if ($decision === 'serahkan') {
            if ($a['qstatus'] !== 'mechanic_in_progress') throw new RuntimeException('PKB ini sudah tidak aktif di mekanik, permintaan tidak bisa diserahkan.');
            $sp = $pdo->prepare('SELECT id, nama, harga FROM spareparts WHERE id = ?');
            $sp->execute([$a['sparepart_id']]);
            $part = $sp->fetch();
            if (!$part) throw new RuntimeException('Sparepart sudah tidak ada di katalog.');
            $pdo->prepare("INSERT INTO queue_spareparts (queue_id, sparepart_id, nama, harga, qty, source, issued_at, issued_by) VALUES (?, ?, ?, ?, ?, 'tambahan', NOW(), ?)")
                ->execute([$a['queue_id'], $part['id'], $part['nama'], (int)$part['harga'], (int)$a['qty'], $uid]);
        }
        $pdo->prepare('UPDATE job_additions SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?')
            ->execute([$decision === 'serahkan' ? 'disetujui' : 'ditolak', $uid, $note === '' ? null : $note, $aid]);
        $pdo->commit();
        flash('success', $decision === 'serahkan' ? 'Sparepart diserahkan. Mekanik tinggal mengonfirmasi penerimaan.' : 'Permintaan ditolak.');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
    }
    redirect('partmen/requests.php');
}

$base = "SELECT a.*, s.queue_number, s.plat_nomor, u.full_name AS mekanik, sp.nama AS part_nama,
                COALESCE(sp.satuan, 'pcs') AS satuan, sp.stok, d.full_name AS decider
           FROM job_additions a
           JOIN service_queue s ON s.id = a.queue_id
           JOIN users u ON u.id = a.requested_by
           LEFT JOIN users d ON d.id = a.decided_by
           LEFT JOIN spareparts sp ON sp.id = a.sparepart_id";
$pending = $pdo->query("$base WHERE a.type = 'sparepart' AND a.status = 'diajukan' ORDER BY a.requested_at")->fetchAll();
$history = $pdo->query("$base WHERE a.type = 'sparepart' AND a.status IN ('disetujui','ditolak') ORDER BY a.decided_at DESC LIMIT 15")->fetchAll();

$pageTitle = 'Permintaan Sparepart';
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h4 page-title">Permintaan Sparepart</h1>
<p class="text-secondary">Sparepart tambahan yang diminta mekanik saat mengerjakan service. Serahkan ke mekanik, atau tolak dengan alasan.</p>

<?php if (!$pending): ?>
  <div class="card p-5 text-center text-secondary mb-4"><i class="bi bi-inbox display-3"></i><p class="mt-2 mb-0 fw-semibold">Tidak ada permintaan yang menunggu.</p></div>
<?php else: ?>
  <div class="row g-3 mb-4">
  <?php foreach ($pending as $a): $low = $a['stok'] !== null && (int)$a['stok'] < (int)$a['qty']; ?>
    <div class="col-12 col-lg-6">
      <div class="card p-3 h-100">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <span class="queue-chip"><?= e(queue_code($a['queue_number'])) ?></span>
          <span class="plate"><?= e(format_plat($a['plat_nomor'])) ?></span>
        </div>
        <div class="fw-semibold"><i class="bi bi-box-seam me-1"></i><?= e($a['part_nama'] ?? 'Sparepart') ?> × <?= (int)$a['qty'] ?> <?= e($a['satuan']) ?></div>
        <div class="small <?= $low ? 'text-danger fw-semibold' : 'text-secondary' ?>">Stok saat ini: <?= $a['stok'] === null ? '-' : (int)$a['stok'] . ' ' . e($a['satuan']) ?><?= $low ? ' — tidak cukup' : '' ?></div>
        <?php if ($a['description']): ?><div class="small text-secondary mt-1">Catatan mekanik: <?= e($a['description']) ?></div><?php endif; ?>
        <div class="small text-secondary mt-1">Diminta <?= e($a['mekanik']) ?> · <?= e(date('H:i', strtotime($a['requested_at']))) ?></div>
        <form method="post" class="mt-3" data-once><?= csrf_field() ?>
          <input type="hidden" name="addition_id" value="<?= (int)$a['id'] ?>">
          <input class="form-control form-control-sm mb-2" name="note" maxlength="255" placeholder="Catatan (wajib jika menolak, mis. stok habis)">
          <div class="d-flex gap-2">
            <button name="decision" value="serahkan" class="btn btn-success btn-sm flex-fill"><i class="bi bi-box-arrow-right me-1"></i>Setujui &amp; Serahkan</button>
            <button name="decision" value="tolak" class="btn btn-outline-danger btn-sm flex-fill"><i class="bi bi-x-lg me-1"></i>Tolak</button>
          </div>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($history): ?>
  <h2 class="h6 fw-bold text-secondary">Keputusan terakhir</h2>
  <div class="card p-3">
    <?php foreach ($history as $h): ?>
      <div class="d-flex flex-wrap align-items-center gap-2 border-top py-2">
        <span class="badge text-bg-<?= $h['status'] === 'disetujui' ? 'success' : 'danger' ?>"><?= $h['status'] === 'disetujui' ? 'Diserahkan' : 'Ditolak' ?></span>
        <span class="plate"><?= e(format_plat($h['plat_nomor'])) ?></span>
        <span><?= e($h['part_nama'] ?? 'Sparepart') ?> × <?= (int)$h['qty'] ?></span>
        <?php if ($h['decision_note']): ?><span class="small text-secondary">— <?= e($h['decision_note']) ?></span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>