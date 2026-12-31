<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';
require_once __DIR__ . '/../includes/lcr.php';
require_once __DIR__ . '/../includes/form.php';   // text_len()
require_once __DIR__ . '/../includes/partmen.php';
require_role('mechanic');

const AFTER_MECHANIC = ['mechanic_done', 'final_inspector_in_progress', 'final_inspector_done', 'billing_done'];

$pdo = db();
$uid = current_user()['id'];
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT s.*, c.tipe_motor, c.tahun_motor, COALESCE(c.nama, s.nama) AS pelanggan
                       FROM service_queue s LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor WHERE s.id = ?');
$st->execute([$id]);
$q = $st->fetch();

$mine    = $q && $q['mechanic_user_id'] !== null && (int)$q['mechanic_user_id'] === $uid;
$visible = $q && (
    ($q['status'] === 'mechanic_in_progress' && ($q['mechanic_user_id'] === null || $mine))
    || ($mine && in_array($q['status'], AFTER_MECHANIC, true))
);
if (!$visible) {
    flash('danger', 'Pekerjaan tidak ditemukan atau tidak tersedia untuk Anda.');
    redirect('mechanic/jobs.php');
}
$active = $q['status'] === 'mechanic_in_progress';
$code   = queue_code($q['queue_number']);
if ($active) { ensure_job_tasks($pdo, $id); ensure_pkb_handover($pdo, $id); }

// ================= Aksi (semua dicek ulang di server) =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $goTo   = 'mechanic/job.php?id=' . $id;
    try {
        $pdo->beginTransaction();

        // kunci baris pekerjaan: dua permintaan bersamaan tidak saling menimpa
        $lk = $pdo->prepare('SELECT status, mechanic_user_id FROM service_queue WHERE id = ? FOR UPDATE');
        $lk->execute([$id]);
        $row = $lk->fetch();
        if (!$row || $row['status'] !== 'mechanic_in_progress'
            || ($row['mechanic_user_id'] !== null && (int)$row['mechanic_user_id'] !== $uid)) {
            throw new RuntimeException('Pekerjaan ini sudah tidak tersedia untuk Anda.');
        }

        $timer  = job_timer($pdo, $id);
        $state  = $timer['state'];
        $needClockIn = fn() => attendance_state($pdo, $uid)['clocked_in']
            ?: throw new RuntimeException('Anda belum clock in. Silakan clock in dulu.');
        $str = fn(string $k): string => trim((string)($_POST[$k] ?? ''));

        if ($action === 'start') {
            if ($state !== 'idle') throw new RuntimeException('Pekerjaan ini sudah dimulai.');
            $needClockIn();
            if ($other = running_job($pdo, $uid, $id)) {
                throw new RuntimeException('Masih ada pekerjaan berjalan (' . queue_code($other['queue_number']) . ' '
                    . format_plat($other['plat_nomor']) . '). Jeda atau selesaikan dulu.');
            }
            $pdo->prepare('UPDATE service_queue SET mechanic_user_id = ?, mechanic_started_at = NOW() WHERE id = ?')->execute([$uid, $id]);
            flash('success', "Service $code dimulai.");

        } elseif ($action === 'pause') {
            if ($state !== 'running') throw new RuntimeException('Service tidak sedang berjalan.');
            $alasan = (string)($_POST['alasan'] ?? '');
            $ket    = $str('keterangan');
            if (!in_array($alasan, PAUSE_REASONS, true)) throw new RuntimeException('Pilih alasan penundaan.');
            if (text_len($ket) > 255) throw new RuntimeException('Keterangan maksimal 255 karakter.');
            $pdo->prepare('INSERT INTO job_pauses (queue_id, user_id, alasan, keterangan) VALUES (?, ?, ?, ?)')
                ->execute([$id, $uid, $alasan, $ket === '' ? null : $ket]);
            flash('info', "Service $code dijeda ($alasan).");

        } elseif ($action === 'resume') {
            if ($state !== 'paused') throw new RuntimeException('Service tidak sedang dijeda.');
            $needClockIn();
            if ($other = running_job($pdo, $uid, $id)) {
                throw new RuntimeException('Masih ada pekerjaan berjalan (' . queue_code($other['queue_number']) . '). Jeda atau selesaikan dulu.');
            }
            $pdo->prepare('UPDATE job_pauses SET resumed_at = NOW() WHERE queue_id = ? AND resumed_at IS NULL')->execute([$id]);
            flash('success', "Service $code dilanjutkan.");

        } elseif ($action === 'task_toggle') {
            if ($state !== 'running') throw new RuntimeException('Mulai atau lanjutkan service dulu untuk mengisi checklist.');
            $done = ($_POST['done'] ?? '0') === '1';
            $t = $pdo->prepare('SELECT id, kind, done FROM job_tasks WHERE id = ? AND queue_id = ? FOR UPDATE');
            $t->execute([(int)($_POST['task_id'] ?? 0), $id]);
            $task = $t->fetch();
            if (!$task) throw new RuntimeException('Pekerjaan tidak ditemukan.');
            if ($done && !(int)$task['done']) {
                if (in_array($task['kind'], ['pkb', 'tambahan'], true) && parts_missing($pdo, $id) > 0) {
                    throw new RuntimeException('Sparepart belum diterima. Centang penerimaan sparepart dulu.');
                }
                if ($task['kind'] === 'akhir') {
                    $o = $pdo->prepare("SELECT COUNT(*) FROM job_tasks WHERE queue_id = ? AND kind <> 'akhir' AND done = 0");
                    $o->execute([$id]);
                    if ((int)$o->fetchColumn() > 0) throw new RuntimeException('Selesaikan pekerjaan lainnya dulu sebelum pemeriksaan akhir.');
                }
            }
            $pdo->prepare('UPDATE job_tasks SET done = ?, done_at = IF(?, NOW(), NULL), done_by = IF(?, ?, NULL) WHERE id = ?')
                ->execute([$done ? 1 : 0, $done ? 1 : 0, $done ? 1 : 0, $uid, $task['id']]);

        } elseif ($action === 'part_toggle') {
            if (!in_array($state, ['running', 'paused'], true)) throw new RuntimeException('Mulai service dulu sebelum mengonfirmasi sparepart.');
            $rec = ($_POST['received'] ?? '0') === '1';
            $l = $pdo->prepare("SELECT id, qty, qty_issued FROM queue_spareparts WHERE id = ? AND queue_id = ? AND line_status = 'aktif' FOR UPDATE");
            $l->execute([(int)($_POST['part_id'] ?? 0), $id]);
            $line = $l->fetch();
            if (!$line) throw new RuntimeException('Sparepart tidak ditemukan.');
            if ($rec && (int)$line['qty_issued'] < (int)$line['qty']) {
                throw new RuntimeException('Sparepart ini belum diserahkan Partmen. Tunggu serah terima di antrian Partmen, lalu centang.');
            }
            if (!$rec) {
                $d = $pdo->prepare("SELECT COUNT(*) FROM job_tasks WHERE queue_id = ? AND kind IN ('pkb','tambahan') AND done = 1");
                $d->execute([$id]);
                if ((int)$d->fetchColumn() > 0) throw new RuntimeException('Batalkan centang pekerjaan yang sudah selesai dulu sebelum membatalkan penerimaan sparepart.');
            }
            $pdo->prepare('UPDATE queue_spareparts SET qty_received = IF(?, qty, 0), received_at = IF(?, NOW(), NULL), received_by = IF(?, ?, NULL) WHERE id = ?')
                ->execute([$rec ? 1 : 0, $rec ? 1 : 0, $rec ? 1 : 0, $uid, (int)$_POST['part_id']]);

        } elseif ($action === 'add_pekerjaan') {
            if (!in_array($state, ['running', 'paused'], true)) throw new RuntimeException('Mulai service dulu sebelum mengajukan tambahan.');
            $title = $str('title'); $desc = $str('description');
            if ($title === '') throw new RuntimeException('Judul pekerjaan tambahan wajib diisi.');
            if (text_len($title) > 150 || text_len($desc) > 255) throw new RuntimeException('Teks terlalu panjang.');
            $pdo->prepare("INSERT INTO job_additions (queue_id, type, title, description, requested_by) VALUES (?, 'pekerjaan', ?, ?, ?)")
                ->execute([$id, $title, $desc === '' ? null : $desc, $uid]);
            flash('success', 'Pengajuan pekerjaan tambahan dikirim ke SA. Menunggu konfirmasi pelanggan.');

        } elseif ($action === 'add_sparepart') {
            if (!in_array($state, ['running', 'paused'], true)) throw new RuntimeException('Mulai service dulu sebelum mengajukan tambahan.');
            $spId = (int)($_POST['sparepart_id'] ?? 0);
            $qty  = filter_var($_POST['qty'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
            $desc = $str('description');
            $sp = $pdo->prepare('SELECT id, nama, harga FROM spareparts WHERE id = ? AND aktif = 1');
            $sp->execute([$spId]);
            $part = $sp->fetch();
            if (!$part) throw new RuntimeException('Pilih sparepart yang valid.');
            if ($qty === false) throw new RuntimeException('Jumlah harus 1–99.');
            if (text_len($desc) > 255) throw new RuntimeException('Catatan maksimal 255 karakter.');
            // masuk antrian serah terima Partmen; sparepart langsung tampil di daftar penerimaan (belum diterima)
            $hid = create_handover($pdo, $id, 'tambahan', $uid, $desc === '' ? null : $desc);
            $pdo->prepare("INSERT INTO queue_spareparts (queue_id, sparepart_id, nama, harga, qty, source, handover_id) VALUES (?, ?, ?, ?, ?, 'tambahan', ?)")
                ->execute([$id, $part['id'], $part['nama'], (int)$part['harga'], $qty, $hid]);
            $hn = $pdo->prepare('SELECT handover_no FROM parts_handover WHERE id = ?'); $hn->execute([$hid]);
            flash('success', 'Permintaan sparepart tambahan masuk antrian Partmen (' . handover_code((int)$hn->fetchColumn()) . ').');

        } elseif ($action === 'cancel_addition') {
            $u = $pdo->prepare("UPDATE job_additions SET status = 'dibatalkan', decided_by = ?, decided_at = NOW()
                                 WHERE id = ? AND queue_id = ? AND status = 'diajukan' AND requested_by = ?");
            $u->execute([$uid, (int)($_POST['addition_id'] ?? 0), $id, $uid]);
            if (!$u->rowCount()) throw new RuntimeException('Pengajuan sudah diputuskan atau tidak ditemukan.');
            flash('info', 'Pengajuan dibatalkan.');

        } elseif ($action === 'cancel_part_request') {
            $c = $pdo->prepare("SELECT id FROM parts_handover WHERE id = ? AND queue_id = ? AND kind = 'tambahan' AND status = 'menunggu' AND requested_by = ? FOR UPDATE");
            $c->execute([(int)($_POST['handover_id'] ?? 0), $id, $uid]);
            $hid = $c->fetchColumn();
            if (!$hid) throw new RuntimeException('Permintaan sudah diproses Partmen atau tidak ditemukan.');
            $pdo->prepare("DELETE FROM queue_spareparts WHERE handover_id = ? AND source = 'tambahan'")->execute([$hid]);
            $pdo->prepare("UPDATE parts_handover SET status = 'dibatalkan', done_at = NOW() WHERE id = ?")->execute([$hid]);
            flash('info', 'Permintaan sparepart dibatalkan.');

        } elseif ($action === 'finish') {
            if ($state === 'idle') throw new RuntimeException('Mulai service dulu sebelum menyelesaikan pekerjaan.');
            $u = $pdo->prepare('SELECT COUNT(*) FROM job_tasks WHERE queue_id = ? AND done = 0'); $u->execute([$id]); $undone = (int)$u->fetchColumn();
            $missing = parts_missing($pdo, $id);
            $p = $pdo->prepare("SELECT COUNT(*) FROM job_additions WHERE queue_id = ? AND status = 'diajukan'"); $p->execute([$id]); $pending = (int)$p->fetchColumn();
            if ($undone || $missing || $pending) {
                $m = [];
                if ($undone)  $m[] = "$undone pekerjaan belum selesai";
                if ($missing) $m[] = "$missing sparepart belum diterima";
                if ($pending) $m[] = "$pending pengajuan tambahan menunggu keputusan";
                throw new RuntimeException('Belum bisa diselesaikan: ' . implode(', ', $m) . '.');
            }
            // jika sedang dijeda, jeda ditutup supaya tidak ikut terhitung
            $pdo->prepare('UPDATE job_pauses SET resumed_at = NOW() WHERE queue_id = ? AND resumed_at IS NULL')->execute([$id]);
            $final = job_timer($pdo, $id)['elapsed'];
            $total = (int)($q['waktu_pengerjaan'] ?? 0) + $final;   // + sesi sebelumnya bila pernah dikembalikan Final Inspector
            $pdo->prepare("UPDATE service_queue SET status = 'mechanic_done', mechanic_done_at = NOW(), waktu_pengerjaan = ? WHERE id = ?")
                ->execute([$total, $id]);
            $goTo = 'mechanic/done.php';
            flash('success', "Pekerjaan $code selesai. Waktu pengerjaan " . format_hms($total) . '. Menunggu Final Inspector.');

        } else {
            throw new RuntimeException('Aksi tidak dikenal.');
        }
        $pdo->commit();
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
    }
    redirect($goTo);
}

// ================= Data tampilan =================
$target = JOB_TARGET_MINUTES * 60;
$timer  = $active ? job_timer($pdo, $id) : ['state' => 'done', 'elapsed' => (int)($q['waktu_pengerjaan'] ?? 0), 'pause' => null];
$state  = $timer['state'];
$att    = attendance_state($pdo, $uid);

$st = $pdo->prepare('SELECT * FROM job_tasks WHERE queue_id = ? ORDER BY sort_order, id');
$st->execute([$id]);
$tasks = $st->fetchAll();

$st = $pdo->prepare("SELECT q.id, q.nama, q.qty, q.qty_received, q.qty_issued, q.source, q.issued_at, ui.full_name AS issued_name, COALESCE(sp.satuan, 'pcs') AS satuan
                       FROM queue_spareparts q LEFT JOIN spareparts sp ON sp.id = q.sparepart_id
                       LEFT JOIN users ui ON ui.id = q.issued_by WHERE q.queue_id = ? AND q.line_status = 'aktif' ORDER BY q.id");
$st->execute([$id]);
$parts = $st->fetchAll();

$st = $pdo->prepare("SELECT a.*, sp.nama AS part_nama, COALESCE(sp.satuan, 'pcs') AS satuan
                       FROM job_additions a LEFT JOIN spareparts sp ON sp.id = a.sparepart_id WHERE a.queue_id = ? ORDER BY a.id DESC");
$st->execute([$id]);
$adds = $st->fetchAll();

$st = $pdo->prepare("SELECT h.id, h.handover_no, h.status, h.note, h.decision_note, h.requested_by, q.nama AS part_nama, q.qty, COALESCE(sp.satuan, 'pcs') AS satuan
                       FROM parts_handover h JOIN queue_spareparts q ON q.handover_id = h.id AND q.source = 'tambahan'
                       LEFT JOIN spareparts sp ON sp.id = q.sparepart_id
                      WHERE h.queue_id = ? AND h.kind = 'tambahan' AND h.status <> 'dibatalkan' ORDER BY h.id DESC");
$st->execute([$id]);
$reqs = $st->fetchAll();

$catalog = $active ? $pdo->query("SELECT id, nama, COALESCE(satuan, 'pcs') AS satuan FROM spareparts WHERE aktif = 1 ORDER BY nama")->fetchAll() : [];

$st = $pdo->prepare('SELECT alasan, keterangan, paused_at, resumed_at, TIMESTAMPDIFF(SECOND, paused_at, COALESCE(resumed_at, NOW())) AS dur
                       FROM job_pauses WHERE queue_id = ? ORDER BY id');
$st->execute([$id]);
$pauses = $st->fetchAll();

$tasksDone   = count(array_filter($tasks, fn($t) => (int)$t['done'] === 1));
$partsDone   = count(array_filter($parts, fn($p) => (int)$p['qty_received'] >= (int)$p['qty']));
$partsBlock  = count($parts) - $partsDone > 0;
$undoneOther = count(array_filter($tasks, fn($t) => $t['kind'] !== 'akhir' && (int)$t['done'] === 0));
$pendingAdds = count(array_filter($adds, fn($a) => $a['status'] === 'diajukan'));

$elapsed = (int)$timer['elapsed'];
$over    = $elapsed >= $target;
$pct     = $target > 0 ? min(100, round($elapsed / $target * 100)) : 0;
$canWork = $active && $state === 'running';

$stateText = ['idle' => 'Belum dimulai', 'running' => 'Timer aktif', 'paused' => 'Timer dijeda', 'done' => 'Selesai'][$state] ?? '';
$pillText  = $active ? (JOB_STATE_LABELS[$state][0] ?? '') : (STATUS_LABELS[$q['status']][0] ?? '');

$pageTitle = 'Tugas Service ' . $code;
require __DIR__ . '/../includes/header.php';
?>
<?php page_top('Kembali ke Daftar Antrian Tugas', $active ? 'mechanic/jobs.php' : 'mechanic/done.php'); ?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="page-title mb-1">Tugas Service</h1>
    <p class="text-secondary mb-0">Kerjakan sesuai PKB, cek penerimaan sparepart, dan catat temuan tambahan.</p>
  </div>
  <span class="status-pill"><?= e($pillText) ?></span>
</div>

<!-- ===== Kendaraan ===== -->
<div class="card px-3 py-3 mb-3">
  <div class="d-flex flex-wrap align-items-center gap-3">
    <span class="queue-chip fs-5 px-3 py-2"><?= e($code) ?></span>
    <span class="fw-bold fs-5"><?= e(format_plat($q['plat_nomor'])) ?></span>
    <span class="vr d-none d-md-block"></span>
    <span><span class="fw-semibold"><?= e($q['tipe_motor'] ?: '-') ?></span>
      <span class="text-secondary small ms-1"><?= number_format((int)$q['km'], 0, ',', '.') ?> km</span></span>
    <?php if ($q['lcr_status'] === 'belum_dilakukan'): ?><span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle me-1"></i>LCR belum dilakukan</span><?php endif; ?>
    <span class="ms-md-auto text-secondary">Pelanggan: <span class="text-body"><?= e($q['pelanggan']) ?></span></span>
  </div>
</div>

<!-- ===== Timer ===== -->
<div class="timer-banner mb-3 <?= $over ? 'is-over' : '' ?>" id="jobTimer"
     data-state="<?= e($state) ?>" data-elapsed="<?= $elapsed ?>" data-target="<?= $target ?>">
  <div class="row g-3 align-items-center">
    <div class="col-12 col-md-3">
      <div class="small opacity-75"><i class="bi bi-clock me-1"></i><span id="timerLabel"><?= $active ? ($over ? 'Melewati target' : 'Sisa waktu service') : 'Waktu pengerjaan' ?></span></div>
      <div class="timer-remain" id="timerRemain"><?= e($active ? ($over ? '+' . format_hms($elapsed - $target) : format_hms($state === 'idle' ? $target : $target - $elapsed)) : format_hms($elapsed)) ?></div>
    </div>
    <div class="col-12 col-md-6">
      <div class="d-flex justify-content-between small fw-semibold mb-1">
        <span>Waktu berjalan: <span id="timerElapsed"><?= e(format_hms($elapsed)) ?></span></span>
        <span class="opacity-75">Target total: <?= e(format_hms($target)) ?></span>
      </div>
      <div class="timer-track"><div class="timer-fill" id="timerBar" style="width: <?= $pct ?>%"></div></div>
      <div class="small opacity-75 mt-1" id="timerCaption"><?= (int)floor($elapsed / 60) ?> dari <?= JOB_TARGET_MINUTES ?> menit telah berjalan • <?= e($stateText) ?></div>
    </div>
    <div class="col-12 col-md-3 text-md-end">
      <?php if ($active && $state === 'idle'): ?>
        <form method="post" data-once class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="start">
          <button class="btn btn-light fw-semibold px-3" <?= $att['clocked_in'] ? '' : 'disabled' ?>><i class="bi bi-play-fill me-1"></i>Mulai Service</button></form>
      <?php elseif ($active && $state === 'running'): ?>
        <button type="button" class="btn btn-light fw-semibold px-3" data-bs-toggle="modal" data-bs-target="#pauseModal"><i class="bi bi-pause-fill me-1"></i>Jeda Service</button>
      <?php elseif ($active && $state === 'paused'): ?>
        <form method="post" data-once class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="resume">
          <button class="btn btn-light fw-semibold px-3" <?= $att['clocked_in'] ? '' : 'disabled' ?>><i class="bi bi-play-fill me-1"></i>Lanjutkan Service</button></form>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($active): ?><div id="overtimeAlert" class="small fw-semibold mt-2 <?= ($over && $state === 'running') ? '' : 'd-none' ?>"><i class="bi bi-exclamation-triangle-fill me-1"></i>Durasi pengerjaan melebihi target!</div><?php endif; ?>
</div>

<?php if ($active && $state === 'paused' && $timer['pause']): ?>
  <div class="alert alert-warning py-2"><i class="bi bi-pause-circle-fill me-1"></i><strong>Dijeda: <?= e($timer['pause']['alasan']) ?></strong>
    <?php if ($timer['pause']['keterangan']): ?> — <?= e($timer['pause']['keterangan']) ?><?php endif; ?></div>
<?php endif; ?>
<?php if ($active && !$att['clocked_in'] && $state !== 'running'): ?>
  <div class="alert alert-warning py-2"><i class="bi bi-clock me-1"></i>Anda belum clock in. <a href="<?= url('mechanic/checkin.php') ?>">Clock in dulu</a> untuk mulai mengerjakan.</div>
<?php endif; ?>
<?php if ($active && $q['catatan_inspeksi'] && $q['fi_rejected_at']): ?>
  <div class="alert alert-danger"><i class="bi bi-arrow-return-left me-1"></i><strong>Dikembalikan oleh Final Inspector:</strong> <?= e($q['catatan_inspeksi']) ?></div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <!-- ===== Ringkasan pekerjaan ===== -->
  <div class="col-12 col-lg-7">
    <div class="card p-3 p-md-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0">Ringkasan pekerjaan</h2>
        <span class="status-pill"><?= $tasksDone ?> dari <?= count($tasks) ?> selesai</span>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-12 col-md-6"><div class="info-tile h-100"><div class="tile-label">Keluhan pelanggan</div><?= $q['keluhan'] ? nl2br(e($q['keluhan'])) : '<span class="text-secondary">-</span>' ?></div></div>
        <div class="col-12 col-md-6"><div class="info-tile h-100"><div class="tile-label">Saran Service Advisor (SA)</div><?= $q['analisa_sa'] ? nl2br(e($q['analisa_sa'])) : '<span class="text-secondary">-</span>' ?></div></div>
      </div>

      <?php if ($active && !$canWork): ?>
        <div class="small text-secondary mb-2"><i class="bi bi-info-circle me-1"></i><?= $state === 'idle' ? 'Mulai service untuk mengisi checklist.' : 'Service sedang dijeda. Lanjutkan untuk mengisi checklist.' ?></div>
      <?php endif; ?>

      <div>
        <?php foreach ($tasks as $t):
          $isDone   = (int)$t['done'] === 1;
          $needParts = in_array($t['kind'], ['pkb', 'tambahan'], true) && $partsBlock;
          $blocked  = !$isDone && ($needParts || ($t['kind'] === 'akhir' && $undoneOther > 0));
          $disabled = !$canWork || $blocked;
          if ($isDone)        { $label = 'Selesai';             $cls = 'text-success fw-semibold'; }
          elseif ($needParts) { $label = 'Menunggu sparepart';  $cls = 'text-warning-emphasis'; }
          else                { $label = 'Belum dikerjakan';    $cls = 'text-secondary'; }
        ?>
          <div class="task-row">
            <?php if ($active): ?>
              <form method="post" class="m-0"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="task_toggle">
                <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="done" value="<?= $isDone ? '0' : '1' ?>">
                <input type="checkbox" class="form-check-input task-check" data-autosubmit <?= $isDone ? 'checked' : '' ?> <?= $disabled ? 'disabled' : '' ?> aria-label="<?= e($t['title']) ?>">
              </form>
            <?php else: ?>
              <input type="checkbox" class="form-check-input task-check" disabled <?= $isDone ? 'checked' : '' ?> aria-label="<?= e($t['title']) ?>">
            <?php endif; ?>
            <div class="flex-grow-1 min-w-0">
              <div class="fw-semibold"><?= e($t['title']) ?> <?php if ($t['kind'] === 'tambahan'): ?><span class="badge text-bg-info ms-1">Tambahan</span><?php endif; ?></div>
              <?php if ($t['description']): ?><div class="small text-secondary"><?= e($t['description']) ?></div><?php endif; ?>
            </div>
            <div class="small <?= $cls ?> text-end flex-none"><?= e($label) ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($active): ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
          <span class="small text-secondary">Menemukan masalah lain saat pemeriksaan?</span>
          <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addPekerjaanModal" <?= $state === 'idle' ? 'disabled' : '' ?>>
            <i class="bi bi-plus-circle me-1"></i>Tambah Pekerjaan Service</button>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ===== Penerimaan sparepart ===== -->
  <div class="col-12 col-lg-5">
    <div class="card p-3 p-md-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 fw-bold mb-0">Penerimaan sparepart</h2>
        <?php if ($parts): ?><span class="status-pill <?= $partsDone < count($parts) ? 'pill-warn' : '' ?>"><?= $partsDone ?> dari <?= count($parts) ?> diterima</span><?php endif; ?>
      </div>
      <p class="small text-secondary">Centang hanya setelah sparepart diterima dari Partmen dan jumlahnya sudah sesuai.</p>

      <?php if (!$parts): ?>
        <div class="text-secondary small mb-3">Tidak ada sparepart untuk pekerjaan ini.</div>
      <?php endif; ?>
      <?php foreach ($parts as $p):
        $got = (int)$p['qty_received'] >= (int)$p['qty'];
        $partDisabled = !$active || !in_array($state, ['running', 'paused'], true) || (int)$p['qty_issued'] < (int)$p['qty'];
      ?>
        <div class="part-card mb-2">
          <?php if ($active): ?>
            <form method="post" class="m-0"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="part_toggle">
              <input type="hidden" name="part_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="received" value="<?= $got ? '0' : '1' ?>">
              <input type="checkbox" class="form-check-input task-check" data-autosubmit <?= $got ? 'checked' : '' ?> <?= $partDisabled ? 'disabled' : '' ?> aria-label="Diterima: <?= e($p['nama']) ?>">
            </form>
          <?php else: ?>
            <input type="checkbox" class="form-check-input task-check" disabled <?= $got ? 'checked' : '' ?>>
          <?php endif; ?>
          <div class="part-thumb"><i class="bi bi-box-seam"></i></div>
          <div class="flex-grow-1 min-w-0">
            <div class="fw-bold"><?= e($p['nama']) ?> <?php if ($p['source'] === 'tambahan'): ?><span class="badge text-bg-info">Tambahan</span><?php endif; ?></div>
            <div class="small text-secondary">Kebutuhan: <?= (int)$p['qty'] ?> <?= e($p['satuan']) ?> • Diterima: <?= (int)$p['qty_received'] ?> <?= e($p['satuan']) ?></div>
            <?php if ($p['issued_name']): ?><div class="small text-secondary">Diserahkan Partmen: <?= e($p['issued_name']) ?> · <?= e(date('H:i', strtotime($p['issued_at']))) ?></div><?php endif; ?>
            <?php if ((int)$p['qty_issued'] < (int)$p['qty']): ?><div class="small text-secondary"><i class="bi bi-hourglass-split me-1"></i>Menunggu serah terima dari Partmen</div><?php endif; ?>
            <span class="badge <?= $got ? 'text-bg-success' : 'badge-soft-warn' ?> mt-1"><?= $got ? 'Sudah diterima' : 'Belum diterima' ?></span>
          </div>
        </div>
      <?php endforeach; ?>

      <?php if ($active): ?>
        <button type="button" class="btn btn-outline-primary btn-sm fw-semibold mt-2 align-self-start" data-bs-toggle="modal" data-bs-target="#addSparepartModal" <?= $state === 'idle' ? 'disabled' : '' ?>>
          <i class="bi bi-plus-circle me-1"></i>Minta Sparepart Tambahan</button>
      <?php endif; ?>

      <div class="notice-box mt-3">
        <div class="fw-semibold"><i class="bi bi-info-circle me-1"></i>Konfirmasi sebelum dikerjakan</div>
        <div class="small">Tambahan pekerjaan, sparepart, dan biaya harus dikonfirmasi melalui SA kepada pelanggan. Pengajuan bukan persetujuan untuk langsung dikerjakan.</div>
      </div>
    </div>
  </div>
</div>

<?php if ($adds || $reqs): ?>
  <div class="card p-3 p-md-4 mb-3">
    <h2 class="h5 fw-bold">Pengajuan tambahan</h2>
    <?php foreach ($reqs as $r):
      [$bl, $bc] = ['menunggu' => ['Menunggu Partmen', 'warning'], 'selesai' => ['Diserahkan', 'success'], 'ditolak' => ['Ditolak', 'danger']][$r['status']]; ?>
      <div class="task-row align-items-center">
        <i class="bi bi-box-seam fs-5 text-secondary"></i>
        <div class="flex-grow-1 min-w-0">
          <div class="fw-semibold"><?= e($r['part_nama']) ?> × <?= (int)$r['qty'] ?> <?= e($r['satuan']) ?> <span class="small text-secondary fw-normal">· antrian <?= e(handover_code((int)$r['handover_no'])) ?></span></div>
          <?php if ($r['note']): ?><div class="small text-secondary"><?= e($r['note']) ?></div><?php endif; ?>
          <?php if ($r['status'] === 'ditolak' && $r['decision_note']): ?><div class="small text-danger">Catatan Partmen: <?= e($r['decision_note']) ?></div><?php endif; ?>
        </div>
        <span class="badge text-bg-<?= e($bc) ?>"><?= e($bl) ?></span>
        <?php if ($active && $r['status'] === 'menunggu' && (int)$r['requested_by'] === $uid): ?>
          <form method="post" class="m-0" data-confirm="Batalkan permintaan sparepart ini?"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel_part_request"><input type="hidden" name="handover_id" value="<?= (int)$r['id'] ?>">
            <button class="btn btn-sm btn-outline-secondary" aria-label="Batalkan permintaan"><i class="bi bi-x-lg"></i></button></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php foreach ($adds as $a):
      $who = $a['type'] === 'sparepart' ? 'Partmen' : 'SA';
      [$bl, $bc] = ['diajukan' => ["Menunggu $who", 'warning'], 'disetujui' => [$a['type'] === 'sparepart' ? 'Diserahkan' : 'Disetujui', 'success'],
                    'ditolak' => ['Ditolak', 'danger'], 'dibatalkan' => ['Dibatalkan', 'secondary']][$a['status']]; ?>
      <div class="task-row align-items-center">
        <i class="bi <?= $a['type'] === 'pekerjaan' ? 'bi-tools' : 'bi-box-seam' ?> fs-5 text-secondary"></i>
        <div class="flex-grow-1 min-w-0">
          <div class="fw-semibold"><?= $a['type'] === 'pekerjaan' ? e($a['title']) : e($a['part_nama'] ?? 'Sparepart') . ' × ' . (int)$a['qty'] . ' ' . e($a['satuan']) ?></div>
          <?php if ($a['description']): ?><div class="small text-secondary"><?= e($a['description']) ?></div><?php endif; ?>
          <?php if ($a['decision_note']): ?><div class="small text-danger">Catatan <?= e($who) ?>: <?= e($a['decision_note']) ?></div><?php endif; ?>
        </div>
        <span class="badge text-bg-<?= e($bc) ?>"><?= e($bl) ?></span>
        <?php if ($active && $a['status'] === 'diajukan' && (int)$a['requested_by'] === $uid): ?>
          <form method="post" class="m-0" data-confirm="Batalkan pengajuan ini?"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel_addition"><input type="hidden" name="addition_id" value="<?= (int)$a['id'] ?>">
            <button class="btn btn-sm btn-outline-secondary" aria-label="Batalkan pengajuan"><i class="bi bi-x-lg"></i></button></form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($pauses): ?>
  <div class="card p-3 p-md-4 mb-3">
    <h2 class="h5 fw-bold">Riwayat jeda</h2>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Alasan</th><th>Mulai</th><th>Lanjut</th><th class="text-end">Durasi</th></tr></thead>
        <tbody>
        <?php foreach ($pauses as $p): ?>
          <tr>
            <td><strong><?= e($p['alasan']) ?></strong><?php if ($p['keterangan']): ?><div class="small text-secondary"><?= e($p['keterangan']) ?></div><?php endif; ?></td>
            <td><?= e(date('H:i', strtotime($p['paused_at']))) ?></td>
            <td><?= $p['resumed_at'] ? e(date('H:i', strtotime($p['resumed_at']))) : '<span class="badge text-bg-warning">berjalan</span>' ?></td>
            <td class="text-end"><?= e(format_hms((int)$p['dur'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php if ($active): ?>
<!-- ===== Bar penyelesaian ===== -->
<div class="action-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
  <div>
    <div class="fw-semibold">Periksa kembali sebelum menyelesaikan pekerjaan</div>
    <div class="small text-secondary">Pastikan seluruh pekerjaan selesai, sparepart tercatat, dan hasil pemeriksaan sudah sesuai.</div>
  </div>
  <form method="post" data-confirm="Tandai <?= e($code) ?> (<?= e(format_plat($q['plat_nomor'])) ?>) sebagai selesai dikerjakan?"><?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="finish">
    <button class="btn btn-primary fw-semibold px-4" <?= $state === 'idle' ? 'disabled' : '' ?>><i class="bi bi-check2 me-1"></i>Selesaikan Pekerjaan</button></form>
</div>

<!-- ===== Modal: jeda ===== -->
<div class="modal fade" id="pauseModal" tabindex="-1" aria-labelledby="pauseTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" id="pauseForm" data-once>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="pause">
      <div class="modal-body p-4">
        <div class="d-flex align-items-center gap-3 mb-2">
          <span class="menu-icon" style="width:54px;height:54px"><i class="bi bi-pause-fill"></i></span>
          <h5 class="fw-bold mb-0 flex-grow-1" id="pauseTitle" style="font-size:1.4rem">Jeda Service?</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
        <p class="text-secondary">Akan beristirahat? Timer service akan berhenti sementara setelah Anda memilih Jeda Waktu.</p>
        <div class="notice-box d-flex justify-content-between align-items-center mb-3">
          <div><div class="fw-bold"><?= e($code) ?> • <?= e(format_plat($q['plat_nomor'])) ?></div><div class="small text-primary">Timer masih berjalan</div></div>
          <div class="text-end"><div class="small text-secondary">Sisa waktu</div><div class="fs-3 fw-bold" style="color:var(--brand)"><?= e(format_hms(max(0, $target - $elapsed))) ?></div></div>
        </div>
        <div class="fw-bold mb-2">Alasan jeda</div>
        <div class="row g-2 mb-3">
          <?php foreach (PAUSE_REASONS as $i => $reason): ?>
            <div class="col-6"><label class="radio-card"><input type="radio" name="alasan" id="pr<?= $i ?>" value="<?= e($reason) ?>"><span><?= e($reason) ?></span></label></div>
          <?php endforeach; ?>
        </div>
        <label class="fw-bold mb-1" for="pauseKet">Keterangan untuk Lainnya (opsional)</label>
        <textarea class="form-control" id="pauseKet" name="keterangan" rows="3" maxlength="255" placeholder="Tuliskan alasan jeda lainnya…"></textarea>
        <hr>
        <div class="d-flex justify-content-between">
          <button type="button" class="btn btn-outline-secondary fw-bold px-4" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary fw-bold px-4" id="pauseSubmit" disabled><i class="bi bi-pause-fill me-1"></i>Jeda Waktu</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ===== Modal: tambah pekerjaan ===== -->
<div class="modal fade" id="addPekerjaanModal" tabindex="-1" aria-labelledby="addPekerjaanTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" data-once>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="add_pekerjaan">
      <div class="modal-header"><h5 class="modal-title fs-6 fw-bold" id="addPekerjaanTitle">Tambah Pekerjaan Service</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
      <div class="modal-body">
        <label class="form-label fw-semibold" for="apTitle">Temuan / pekerjaan tambahan <span class="text-danger">*</span></label>
        <input class="form-control mb-3" id="apTitle" name="title" maxlength="150" required placeholder="mis. Ganti kampas rem belakang">
        <label class="form-label fw-semibold" for="apDesc">Keterangan</label>
        <textarea class="form-control" id="apDesc" name="description" rows="3" maxlength="255" placeholder="Jelaskan temuan di kendaraan (opsional)"></textarea>
        <div class="notice-box mt-3 small">Pengajuan dikirim ke SA untuk dikonfirmasi kepada pelanggan. Jangan dikerjakan sebelum disetujui.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Ajukan ke SA</button></div>
    </form>
  </div>
</div>

<!-- ===== Modal: minta sparepart ===== -->
<div class="modal fade" id="addSparepartModal" tabindex="-1" aria-labelledby="addSparepartTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" data-once>
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="add_sparepart">
      <div class="modal-header"><h5 class="modal-title fs-6 fw-bold" id="addSparepartTitle">Minta Sparepart Tambahan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
      <div class="modal-body">
        <label class="form-label fw-semibold" for="asPart">Sparepart <span class="text-danger">*</span></label>
        <select class="form-select mb-3" id="asPart" name="sparepart_id" required>
          <option value="">Pilih sparepart...</option>
          <?php foreach ($catalog as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['nama']) ?> (<?= e($c['satuan']) ?>)</option><?php endforeach; ?>
        </select>
        <label class="form-label fw-semibold" for="asQty">Jumlah <span class="text-danger">*</span></label>
        <input class="form-control mb-3" id="asQty" name="qty" type="number" min="1" max="99" value="1" required>
        <label class="form-label fw-semibold" for="asDesc">Catatan</label>
        <textarea class="form-control" id="asDesc" name="description" rows="2" maxlength="255" placeholder="Alasan / untuk pekerjaan apa (opsional)"></textarea>
        <div class="notice-box mt-3 small">Permintaan dikirim ke Partmen. Sparepart baru bisa diambil setelah Partmen menyerahkannya, lalu centang penerimaan di halaman ini.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Kirim ke Partmen</button></div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
