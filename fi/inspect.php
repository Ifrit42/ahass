<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';     // tanggal_id(), format_hms()
require_once __DIR__ . '/../includes/inspection.php';
require_once __DIR__ . '/../includes/form.php';         // text_len()
require_role('final_inspector');

const FI_AFTER = ['final_inspector_done', 'billing_done'];

$pdo = db();
$uid = current_user()['id'];
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT s.*, c.tipe_motor, COALESCE(c.nama, s.nama) AS pelanggan
                       FROM service_queue s LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor WHERE s.id = ?');
$st->execute([$id]);
$q = $st->fetch();
if (!$q) { flash('danger', 'Data inspeksi tidak ditemukan.'); redirect('fi/jobs.php'); }

$mine     = $q['fi_user_id'] !== null && (int)$q['fi_user_id'] === $uid;
$code     = queue_code($q['queue_number']);
$mode     = null;   // start | edit | view
if ($q['status'] === 'mechanic_done')                                   $mode = 'start';
elseif ($q['status'] === 'final_inspector_in_progress' && $mine)        $mode = 'edit';
elseif (in_array($q['status'], FI_AFTER, true) && $mine)                $mode = 'view';
if ($mode === null) {
    flash('danger', 'Inspeksi ini tidak tersedia untuk Anda.');
    redirect('fi/jobs.php');
}
$allCodes = fi_all_codes();
$total    = count($allCodes);
$errors   = [];

// ================= Aksi =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    try {
        // ---- Mulai inspeksi: motor diambil, tidak bisa diambil Final Inspector lain ----
        if ($action === 'start') {
            $pdo->beginTransaction();
            $lk = $pdo->prepare('SELECT status FROM service_queue WHERE id = ? FOR UPDATE');
            $lk->execute([$id]);
            if ($lk->fetchColumn() !== 'mechanic_done') throw new RuntimeException('Motor ini sudah diambil Final Inspector lain atau statusnya berubah.');
            $pdo->prepare("UPDATE service_queue SET status = 'final_inspector_in_progress', fi_user_id = ?, fi_started_at = NOW() WHERE id = ?")->execute([$uid, $id]);
            $pdo->commit();
            redirect('fi/inspect.php?id=' . $id);
        }

        if ($mode !== 'edit') throw new RuntimeException('Inspeksi ini sudah tidak bisa diubah.');

        $items   = array_values(array_intersect($allCodes, array_map('strval', (array)($_POST['item'] ?? []))));
        $catatan = trim((string)($_POST['catatan'] ?? ''));
        $nama    = trim((string)($_POST['fi_nama'] ?? ''));
        $paraf   = trim((string)($_POST['fi_paraf'] ?? ''));
        $n       = count($items);

        if (text_len($catatan) > 2000) $errors['catatan'] = 'Catatan maksimal 2000 karakter.';
        if (text_len($nama) > 100)     $errors['fi_nama'] = 'Nama maksimal 100 karakter.';
        if (text_len($paraf) > 255)    $errors['fi_paraf'] = 'Paraf maksimal 255 karakter.';

        if ($action === 'return' && $catatan === '' && !$errors) {
            $errors['catatan'] = 'Tulis catatan temuan sebelum mengembalikan unit ke mekanik.';
        }
        if ($action === 'finish' && !$errors) {
            if ($n < 1)                           $errors['items']   = 'Konfirmasi item pemeriksaan terlebih dahulu.';
            elseif ($n < $total && $catatan === '') $errors['catatan'] = 'Ada item yang belum dicentang: jelaskan pengecualiannya pada catatan.';
            if ($nama === '')  $errors['fi_nama']  = 'Nama Final Inspector wajib diisi.';
            if ($paraf === '') $errors['fi_paraf'] = 'Paraf wajib diisi.';
        }

        if (!$errors) {
            $pdo->beginTransaction();
            $lk = $pdo->prepare('SELECT status, fi_user_id FROM service_queue WHERE id = ? FOR UPDATE');
            $lk->execute([$id]);
            $row = $lk->fetch();
            if (!$row || $row['status'] !== 'final_inspector_in_progress' || (int)$row['fi_user_id'] !== $uid) {
                throw new RuntimeException('Status inspeksi berubah. Muat ulang halaman.');
            }

            if ($action === 'return') {
                // Hasil inspeksi dibuang: setelah perbaikan, unit diperiksa ULANG dari awal.
                $pdo->prepare('DELETE FROM fi_checklist_results WHERE queue_id = ?')->execute([$id]);
                $pdo->prepare("UPDATE service_queue SET status = 'mechanic_in_progress', catatan_inspeksi = ?, fi_rejected_at = NOW(),
                                      fi_user_id = NULL, fi_started_at = NULL, fi_nama = NULL, fi_paraf = NULL, mechanic_started_at = NULL
                                WHERE id = ?")->execute([$catatan, $id]);
                // Mekanik wajib mengerjakan perbaikan & memeriksa akhir lagi
                $pdo->prepare("UPDATE job_tasks SET done = 0, done_at = NULL, done_by = NULL WHERE queue_id = ? AND kind = 'akhir'")->execute([$id]);
                $cnt = $pdo->prepare("SELECT COUNT(*) FROM job_tasks WHERE queue_id = ? AND kind = 'tambahan'");
                $cnt->execute([$id]);
                $pdo->prepare("INSERT INTO job_tasks (queue_id, kind, title, description, sort_order) VALUES (?, 'tambahan', 'Perbaikan sesuai catatan Final Inspector', ?, ?)")
                    ->execute([$id, mb_strimwidth_safe($catatan, 255), 100 + (int)$cnt->fetchColumn()]);
                $pdo->commit();
                flash('warning', "$code dikembalikan ke mekanik untuk diperbaiki.");
                redirect('fi/jobs.php');
            }

            // simpan hasil centang (draf maupun selesai)
            $pdo->prepare('DELETE FROM fi_checklist_results WHERE queue_id = ?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO fi_checklist_results (queue_id, item, passed) VALUES (?, ?, 1)');
            foreach ($items as $c) $ins->execute([$id, $c]);

            if ($action === 'finish') {
                $pdo->prepare("UPDATE service_queue SET status = 'final_inspector_done', fi_done_at = NOW(), catatan_inspeksi = ?, fi_nama = ?, fi_paraf = ? WHERE id = ?")
                    ->execute([$catatan === '' ? null : $catatan, $nama, $paraf, $id]);
                $pdo->commit();
                flash('success', "Inspeksi $code selesai. Unit lolos dan siap diserahkan ke kasir / SA.");
                redirect('fi/done.php');
            }
            if ($action === 'draft') {
                $pdo->prepare('UPDATE service_queue SET catatan_inspeksi = ?, fi_nama = ?, fi_paraf = ? WHERE id = ?')
                    ->execute([$catatan === '' ? null : $catatan, $nama === '' ? null : $nama, $paraf === '' ? null : $paraf, $id]);
                $pdo->commit();
                flash('success', 'Draf inspeksi disimpan.');
                redirect('fi/inspect.php?id=' . $id);
            }
            throw new RuntimeException('Aksi tidak dikenal.');
        }
        // ada galat isian -> tampilkan ulang form dengan isian yang sudah diketik
        $posted = ['items' => $items, 'catatan' => $catatan, 'nama' => $nama, 'paraf' => $paraf];
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
        redirect('fi/inspect.php?id=' . $id);
    }
}

/** Potong teks panjang tanpa bergantung pada ekstensi mbstring. */
function mb_strimwidth_safe(string $s, int $max): string
{
    if (function_exists('mb_strimwidth')) return mb_strimwidth($s, 0, $max, '…', 'UTF-8');
    return strlen($s) > $max ? substr($s, 0, $max - 3) . '...' : $s;
}

// ================= Data tampilan =================
$st = $pdo->prepare('SELECT item FROM fi_checklist_results WHERE queue_id = ? AND passed = 1');
$st->execute([$id]);
$saved   = $st->fetchAll(PDO::FETCH_COLUMN);
$checked = $posted['items'] ?? $saved;
$catatan = $posted['catatan'] ?? (string)($q['catatan_inspeksi'] ?? '');
$nama    = $posted['nama']    ?? (string)($q['fi_nama'] ?: current_user()['full_name']);
$paraf   = $posted['paraf']   ?? (string)($q['fi_paraf'] ?? '');
$nChecked = count($checked);
$readOnly = $mode !== 'edit';

$pillText = $mode === 'view' ? 'Final Inspection • Selesai' : 'Final Inspection • Belum selesai';
$pageTitle = 'Form Inspeksi ' . $code;
require __DIR__ . '/../includes/header.php';
?>
<?php page_top('Kembali ke Daftar Antrian Inspeksi', $mode === 'view' ? 'fi/done.php' : 'fi/jobs.php'); ?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="page-title mb-1">Form Inspeksi</h1>
    <p class="text-secondary mb-0">Verifikasi hasil pekerjaan sesuai PKB sebelum unit diserahkan ke kasir / SA.</p>
  </div>
  <span class="status-pill"><i class="bi bi-file-earmark-check me-1"></i><?= e($pillText) ?></span>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i><strong>Belum bisa disimpan.</strong>
    <ul class="mb-0 ps-3"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<?php if ($mode === 'start'): ?>
  <div class="card p-4 text-center" style="max-width:560px">
    <i class="bi bi-clipboard-check display-4 text-secondary"></i>
    <h2 class="h5 fw-bold mt-2"><?= e($code) ?> · <?= e(format_plat($q['plat_nomor'])) ?></h2>
    <p class="text-secondary">Motor ini sudah selesai dikerjakan mekanik dan menunggu inspeksi final. Setelah dimulai, motor ini menjadi tanggung jawab Anda.</p>
    <form method="post" data-once><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="start">
      <button class="btn btn-warning btn-lg fw-semibold px-4">Mulai Inspeksi</button></form>
  </div>
<?php else: ?>
<form method="post" id="inspectForm" data-once novalidate>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="row g-3">
    <!-- ===== Ringkasan unit (di atas pada layar kecil, di kanan pada layar lebar) ===== -->
    <div class="col-12 col-lg-4 order-lg-2">
      <div class="fi-side">
        <div class="unit-card mb-3">
          <div class="d-flex justify-content-between align-items-center small fw-semibold mb-2">
            <span>Unit yang diperiksa</span><i class="bi bi-list-check"></i>
          </div>
          <div class="d-flex justify-content-between align-items-center border-bottom border-light border-opacity-25 pb-2 mb-2">
            <span class="display-6 fw-bold"><?= e($code) ?></span>
            <span class="badge rounded-pill bg-light text-primary">Inspeksi</span>
          </div>
          <div class="fw-bold fs-5"><?= e(format_plat($q['plat_nomor'])) ?></div>
          <div class="small opacity-75"><?= e($q['tipe_motor'] ?: '-') ?></div>
          <div class="small opacity-75 mt-2">Pelanggan</div>
          <div class="fw-semibold"><?= e($q['pelanggan']) ?></div>
          <div class="small opacity-75">Terdaftar pukul <?= e(date('H:i', strtotime($q['created_at']))) ?></div>
        </div>
        <div class="card p-3">
          <div class="fw-bold mb-1">Progres inspeksi</div>
          <div class="display-6 fw-bold" id="progressNow"><?= $nChecked ?> / <?= $total ?></div>
          <p class="small text-secondary mb-2" id="progressMsg">
            <?= $nChecked === 0 ? 'Belum ada item dikonfirmasi.' : ($nChecked === $total ? 'Semua item sudah dikonfirmasi.' : "$nChecked dari $total item dikonfirmasi.") ?>
            <?php if (!$readOnly): ?>Centang setelah pemeriksaan aktual; jangan centang jika ditemukan masalah.<?php endif; ?></p>
          <p class="small text-secondary mb-0">Untuk komponen yang tidak ada pada tipe motor ini atau kondisi yang tidak berlaku, jelaskan pada catatan inspeksi.</p>
        </div>
      </div>
    </div>

    <!-- ===== Form ===== -->
    <div class="col-12 col-lg-8 order-lg-1">
      <?php if (!$readOnly): ?>
        <div class="card p-3 mb-3 d-flex flex-row flex-wrap align-items-center justify-content-between gap-2">
          <span class="small">Centang semua hanya setelah seluruh item yang berlaku diperiksa dan dinyatakan sesuai.</span>
          <button type="button" class="btn btn-primary btn-sm fw-semibold" id="checkAll">Centang Semua</button>
        </div>
      <?php endif; ?>
      <?php if (!empty($q['fi_rejected_at']) && !$readOnly): ?>
        <div class="alert alert-warning py-2 small"><i class="bi bi-arrow-repeat me-1"></i>Inspeksi ulang: unit ini pernah dikembalikan ke mekanik pada <?= e(date('d/m/Y H:i', strtotime($q['fi_rejected_at']))) ?>.</div>
      <?php endif; ?>

      <?php foreach (FI_SECTIONS as $sec):
        $secCodes = array_map(fn($i) => $i[0], $sec['items']);
        $secN = count(array_intersect($secCodes, $checked));
        $secText = $secN === 0 ? 'Belum dikonfirmasi' : ($secN === count($secCodes) ? 'Semua dikonfirmasi' : "$secN dari " . count($secCodes) . ' dikonfirmasi'); ?>
        <section class="card p-3 p-md-4 mb-3" data-section>
          <div class="d-flex align-items-start gap-2 mb-3">
            <span class="sec-no"><?= e($sec['no']) ?></span>
            <div>
              <h2 class="h6 fw-bold mb-0"><?= e($sec['title']) ?></h2>
              <div class="small text-secondary"><?= count($sec['items']) ?> item pemeriksaan • <span class="sec-status"><?= e($secText) ?></span></div>
            </div>
          </div>
          <?php if ($sec['intro']): ?><p class="small mb-2"><?= e($sec['intro']) ?></p><?php endif; ?>
          <?php foreach ($sec['items'] as [$icode, $ititle, $idesc]): ?>
            <label class="fi-item" for="it<?= e(str_replace('.', '_', $icode)) ?>">
              <input class="form-check-input task-check" type="checkbox" name="item[]" value="<?= e($icode) ?>" id="it<?= e(str_replace('.', '_', $icode)) ?>"
                     <?= in_array($icode, $checked, true) ? 'checked' : '' ?> <?= $readOnly ? 'disabled' : '' ?>>
              <span><span class="d-block fw-semibold"><?= e($ititle) ?></span><span class="d-block small text-secondary"><?= e($idesc) ?></span></span>
            </label>
          <?php endforeach; ?>
        </section>
      <?php endforeach; ?>

      <section class="card p-3 p-md-4 mb-3">
        <div class="d-flex align-items-start gap-2 mb-3">
          <span class="sec-no">06</span>
          <div><h2 class="h6 fw-bold mb-0">Catatan &amp; Validasi Final Inspector</h2>
            <div class="small text-secondary">Catat hasil pemeriksaan dan lengkapi identitas pemeriksa sebelum menyelesaikan inspeksi.</div></div>
        </div>
        <label class="form-label fw-semibold" for="f_catatan">Catatan temuan / komponen tidak berlaku</label>
        <textarea class="form-control mb-3 <?= isset($errors['catatan']) ? 'is-invalid' : '' ?>" id="f_catatan" name="catatan" rows="4" maxlength="2000" <?= $readOnly ? 'disabled' : '' ?>
          placeholder="Tuliskan temuan, perbaikan yang diperlukan, dan alasan jika komponen tidak tersedia atau pemeriksaan tidak berlaku pada tipe motor ini."><?= e($catatan) ?></textarea>
        <div class="row g-3 mb-3">
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold" for="f_fi_nama">Nama Final Inspector <span class="text-danger">*</span></label>
            <input class="form-control <?= isset($errors['fi_nama']) ? 'is-invalid' : '' ?>" id="f_fi_nama" name="fi_nama" maxlength="100" value="<?= e($nama) ?>" placeholder="Masukkan nama pemeriksa" <?= $readOnly ? 'disabled' : '' ?>>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-semibold" for="f_waktu">Tanggal &amp; waktu inspeksi</label>
            <input class="form-control" id="f_waktu" disabled value="<?= $q['fi_done_at'] ? e(date('d/m/Y H:i', strtotime($q['fi_done_at']))) : '' ?>" placeholder="Diisi saat inspeksi selesai">
          </div>
        </div>
        <label class="form-label fw-semibold" for="f_fi_paraf">Paraf / tanda tangan Final Inspector <span class="text-danger">*</span></label>
        <textarea class="form-control <?= isset($errors['fi_paraf']) ? 'is-invalid' : '' ?>" id="f_fi_paraf" name="fi_paraf" rows="3" maxlength="255" <?= $readOnly ? 'disabled' : '' ?>
          placeholder="Paraf setelah seluruh pemeriksaan dinyatakan sesuai."><?= e($paraf) ?></textarea>

        <?php if (!$readOnly): ?>
          <p class="small text-secondary mt-3 mb-2">Jika ditemukan masalah, jangan tandai unit lolos. Catat temuan lalu kembalikan ke mekanik untuk diperbaiki dan diperiksa ulang.</p>
          <div class="d-flex flex-wrap gap-2">
            <button type="submit" name="action" value="draft" class="btn btn-primary fw-semibold">Simpan Draf</button>
            <button type="submit" name="action" value="return" class="btn btn-outline-danger fw-semibold"
                    data-confirm-click="Kembalikan <?= e($code) ?> ke mekanik? Hasil centang inspeksi akan dihapus dan unit diperiksa ulang setelah diperbaiki.">Kembalikan ke Mekanik</button>
            <button type="submit" name="action" value="finish" class="btn btn-success fw-semibold" id="finishBtn" <?= ($nChecked >= 1 && ($nChecked === $total || trim($catatan) !== '') && trim($nama) !== '' && trim($paraf) !== '') ? '' : 'disabled' ?>
                    data-confirm-click="Selesaikan inspeksi <?= e($code) ?> dan nyatakan unit LOLOS?">Selesaikan Inspeksi</button>
          </div>
          <p class="small text-secondary mt-2 mb-0" id="finishHint">Selesaikan Inspeksi belum tersedia: konfirmasi seluruh item yang berlaku, catat pengecualian, dan lengkapi paraf terlebih dahulu. Unit baru siap diserahkan setelah inspeksi lolos.</p>
        <?php endif; ?>
      </section>
    </div>
  </div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
