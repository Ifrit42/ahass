<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/form.php';
require_role('sa');

$pdo = db();
$uid = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $aid      = (int)($_POST['addition_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $note     = trim((string)($_POST['note'] ?? ''));
    $feeRaw   = trim((string)($_POST['biaya_jasa'] ?? ''));
    try {
        if (!in_array($decision, ['setuju', 'tolak'], true)) throw new RuntimeException('Aksi tidak dikenal.');
        if (text_len($note) > 255) throw new RuntimeException('Catatan maksimal 255 karakter.');
        if ($feeRaw !== '' && (!ctype_digit($feeRaw) || (int)$feeRaw > 99999999)) throw new RuntimeException('Biaya jasa harus berupa angka rupiah.');
        $fee = $decision === 'setuju' && $feeRaw !== '' ? (int)$feeRaw : 0;

        $pdo->beginTransaction();
        // kunci pengajuan + PKB-nya: dua SA menekan tombol bersamaan -> hanya satu yang berlaku
        $st = $pdo->prepare('SELECT a.*, s.status AS qstatus FROM job_additions a JOIN service_queue s ON s.id = a.queue_id WHERE a.id = ? FOR UPDATE');
        $st->execute([$aid]);
        $a = $st->fetch();
        if (!$a || $a['type'] !== 'pekerjaan') throw new RuntimeException('Pengajuan tidak ditemukan. (Permintaan sparepart diputuskan oleh Partmen.)');
        if ($a['status'] !== 'diajukan') throw new RuntimeException('Pengajuan ini sudah diputuskan.');

        if ($decision === 'setuju') {
            if ($a['qstatus'] !== 'mechanic_in_progress') throw new RuntimeException('PKB ini sudah tidak aktif di mekanik, pengajuan tidak bisa disetujui.');
            if ($a['type'] === 'pekerjaan') {
                $n = $pdo->prepare("SELECT COUNT(*) FROM job_tasks WHERE queue_id = ? AND kind = 'tambahan'");
                $n->execute([$a['queue_id']]);
                $pdo->prepare("INSERT INTO job_tasks (queue_id, kind, title, description, sort_order) VALUES (?, 'tambahan', ?, ?, ?)")
                    ->execute([$a['queue_id'], $a['title'], $a['description'], 100 + (int)$n->fetchColumn()]);
            } else {
                $sp = $pdo->prepare('SELECT id, nama, harga FROM spareparts WHERE id = ?');
                $sp->execute([$a['sparepart_id']]);
                $part = $sp->fetch();
                if (!$part) throw new RuntimeException('Sparepart sudah tidak ada di katalog.');
                $pdo->prepare("INSERT INTO queue_spareparts (queue_id, sparepart_id, nama, harga, qty, source) VALUES (?, ?, ?, ?, ?, 'tambahan')")
                    ->execute([$a['queue_id'], $part['id'], $part['nama'], (int)$part['harga'], (int)$a['qty']]);
            }
        }
        $pdo->prepare('UPDATE job_additions SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ?, biaya_jasa = ? WHERE id = ?')
            ->execute([$decision === 'setuju' ? 'disetujui' : 'ditolak', $uid, $note === '' ? null : $note, $fee, $aid]);
        $pdo->commit();
        flash('success', $decision === 'setuju' ? 'Pengajuan disetujui dan ditambahkan ke tugas mekanik.' : 'Pengajuan ditolak.');
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
    }
    redirect('sa/additions.php');
}

$base = "SELECT a.*, s.queue_number, s.plat_nomor, s.nama AS pelanggan, u.full_name AS mekanik,
                sp.nama AS part_nama, COALESCE(sp.satuan, 'pcs') AS satuan
           FROM job_additions a
           JOIN service_queue s ON s.id = a.queue_id
           JOIN users u ON u.id = a.requested_by
           LEFT JOIN spareparts sp ON sp.id = a.sparepart_id";
$pending = $pdo->query("$base WHERE a.type = 'pekerjaan' AND a.status = 'diajukan' ORDER BY a.requested_at")->fetchAll();
$history = $pdo->query("$base WHERE a.type = 'pekerjaan' AND a.status IN ('disetujui','ditolak') ORDER BY a.decided_at DESC LIMIT 15")->fetchAll();

$pageTitle = 'Pengajuan Mekanik';
require __DIR__ . '/../includes/header.php';
?>
<?php page_top('Kembali ke Daftar Antrian', 'sa/queue.php'); ?>
<h1 class="page-title">Pengajuan Mekanik</h1>
<p class="text-secondary">Tambahan pekerjaan yang diajukan mekanik. Konfirmasi dulu ke pelanggan (termasuk biaya) sebelum menyetujui. Permintaan sparepart tambahan diputuskan oleh Partmen.</p>

<?php if (!$pending): ?>
  <div class="card p-5 text-center text-secondary mb-4"><i class="bi bi-inbox display-3"></i><p class="mt-2 mb-0 fw-semibold">Tidak ada pengajuan yang menunggu.</p></div>
<?php else: ?>
  <div class="row g-3 mb-4">
  <?php foreach ($pending as $a): ?>
    <div class="col-12 col-lg-6">
      <div class="card p-3 h-100">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
          <span class="queue-chip"><?= e(queue_code($a['queue_number'])) ?></span>
          <span class="plate"><?= e(format_plat($a['plat_nomor'])) ?></span>
          <span class="small text-secondary"><?= e($a['pelanggan']) ?></span>
        </div>
        <div class="fw-semibold">
          <i class="bi <?= $a['type'] === 'pekerjaan' ? 'bi-tools' : 'bi-box-seam' ?> me-1"></i>
          <?= $a['type'] === 'pekerjaan' ? 'Pekerjaan: ' . e($a['title']) : 'Sparepart: ' . e($a['part_nama'] ?? '-') . ' × ' . (int)$a['qty'] . ' ' . e($a['satuan']) ?>
        </div>
        <?php if ($a['description']): ?><div class="small text-secondary"><?= e($a['description']) ?></div><?php endif; ?>
        <div class="small text-secondary mt-1">Diajukan <?= e($a['mekanik']) ?> · <?= e(date('H:i', strtotime($a['requested_at']))) ?></div>
        <form method="post" class="mt-3" data-once><?= csrf_field() ?>
          <input type="hidden" name="addition_id" value="<?= (int)$a['id'] ?>">
          <div class="input-group input-group-sm mb-2"><span class="input-group-text">Biaya jasa Rp</span><input class="form-control" name="biaya_jasa" inputmode="numeric" placeholder="0 (diisi bila disetujui)" aria-label="Biaya jasa tambahan"></div>
          <input class="form-control form-control-sm mb-2" name="note" maxlength="255" placeholder="Catatan untuk mekanik (opsional, mis. alasan penolakan)">
          <div class="d-flex gap-2">
            <button name="decision" value="setuju" class="btn btn-success btn-sm flex-fill"><i class="bi bi-check2 me-1"></i>Setujui</button>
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
      <div class="d-flex flex-wrap align-items-center gap-2 border-top py-2 first-no-border">
        <span class="badge text-bg-<?= $h['status'] === 'disetujui' ? 'success' : 'danger' ?>"><?= $h['status'] === 'disetujui' ? 'Disetujui' : 'Ditolak' ?></span>
        <span class="plate"><?= e(format_plat($h['plat_nomor'])) ?></span>
        <span><?= $h['type'] === 'pekerjaan' ? e($h['title']) : e($h['part_nama'] ?? 'Sparepart') . ' × ' . (int)$h['qty'] ?></span>
        <?php if ($h['decision_note']): ?><span class="small text-secondary">— <?= e($h['decision_note']) ?></span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
