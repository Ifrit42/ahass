<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/form.php';
require_role('sa');

const SUMBER_OPTIONS = ['SMS Reminder', 'Motorku X', 'Ingat Sendiri', 'Lainnya'];
const AGAMA_OPTIONS  = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu'];

$pdo = db();
$errors = [];
$v = ['plat' => '', 'tipe_plat' => 'Pribadi', 'nama' => '', 'no_hp' => '', 'alamat' => '', 'email' => '', 'agama' => '',
      'km' => '', 'nosin' => '', 'no_rangka' => '', 'sumber' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $s = fn(string $k): string => trim((string)($_POST[$k] ?? ''));
    foreach (['nama', 'alamat', 'email', 'agama', 'km', 'sumber'] as $k) $v[$k] = $s($k);
    $v['plat']      = normalize_plat($s('plat'));
    $v['tipe_plat'] = $s('tipe_plat') === 'Dinas' ? 'Dinas' : 'Pribadi';
    $v['no_hp']     = preg_replace('/[\s\-().]/', '', $s('no_hp'));
    $v['nosin']     = preg_replace('/\s/', '', strtoupper($s('nosin')));
    $v['no_rangka'] = preg_replace('/\s/', '', strtoupper($s('no_rangka')));

    $cust = null;
    if (!valid_plat($v['plat'])) {
        $errors['plat'] = 'Nomor polisi tidak valid (contoh: DK 1945 AG).';
    } else {
        $st = $pdo->prepare('SELECT id FROM customers WHERE plat_nomor = ?'); $st->execute([$v['plat']]);
        $cust = $st->fetch() ?: null;
        $act = $pdo->prepare("SELECT queue_number FROM service_queue WHERE plat_nomor = ? AND status NOT IN ('billing_done','cancelled') LIMIT 1");
        $act->execute([$v['plat']]);
        if ($n = $act->fetchColumn()) $errors['plat'] = 'Motor ini sudah ada di antrian (' . queue_code($n) . ').';
    }
    if ($v['nama'] === '' || text_len($v['nama']) > 100) $errors['nama'] = 'Nama lengkap wajib diisi (maks. 100 karakter).';
    if (!preg_match('/^\+?[0-9]{8,15}$/', $v['no_hp'])) $errors['no_hp'] = 'Nomor WhatsApp/HP tidak valid.';
    if ($v['alamat'] === '' || text_len($v['alamat']) > 255) $errors['alamat'] = 'Alamat tinggal wajib diisi (maks. 255 karakter).';
    if ($v['email'] !== '' && (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || text_len($v['email']) > 150)) $errors['email'] = 'Format email tidak valid.';
    if ($v['agama'] !== '' && !in_array($v['agama'], AGAMA_OPTIONS, true)) $errors['agama'] = 'Pilihan tidak valid.';
    if (!ctype_digit($v['km']) || (int)$v['km'] < 1 || (int)$v['km'] > 999999) $errors['km'] = 'Odometer tidak valid (1–999999 km).';
    if (!in_array($v['sumber'], SUMBER_OPTIONS, true)) $errors['sumber'] = 'Pilih sumber pengingat kunjungan.';
    if (!$cust) {   // pelanggan baru: nomor mesin & rangka wajib
        if (!preg_match('/^[A-Z0-9\-]{5,30}$/', $v['nosin']))     $errors['nosin'] = 'Nomor mesin wajib diisi (5–30 huruf/angka).';
        if (!preg_match('/^[A-Z0-9\-]{5,30}$/', $v['no_rangka'])) $errors['no_rangka'] = 'Nomor rangka wajib diisi (5–30 huruf/angka).';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $today = date('Y-m-d');
            // nomor antrian atomik: dua pendaftaran bersamaan tidak akan kembar
            $pdo->prepare('INSERT INTO queue_counters (queue_date, last_number) VALUES (?, LAST_INSERT_ID(1))
                           ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)')->execute([$today]);
            $no = (int)$pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();

            if ($cust) {
                $pdo->prepare('UPDATE customers SET nama = ?, no_hp = ?, alamat = ?, email = ?, agama = ? WHERE plat_nomor = ?')
                    ->execute([$v['nama'], $v['no_hp'], $v['alamat'], $v['email'] ?: null, $v['agama'] ?: null, $v['plat']]);
            } else {
                $pdo->prepare('INSERT INTO customers (plat_nomor, nama, no_hp, alamat, email, agama, nosin, no_rangka) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$v['plat'], $v['nama'], $v['no_hp'], $v['alamat'], $v['email'] ?: null, $v['agama'] ?: null, $v['nosin'], $v['no_rangka']]);
            }
            $pdo->prepare("INSERT INTO service_queue (queue_date, queue_number, plat_nomor, tipe_plat, nama, km, status, registered_by)
                           VALUES (?, ?, ?, ?, ?, ?, 'waiting', ?)")
                ->execute([$today, $no, $v['plat'], $v['tipe_plat'], $v['nama'], (int)$v['km'], current_user()['id']]);
            $qid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO queue_alasan (queue_id, alasan) VALUES (?, ?)')->execute([$qid, $v['sumber']]);
            $pdo->commit();
            flash('success', 'Antrian ' . queue_code($no) . ' dibuat untuk ' . format_plat($v['plat']) . '. Pilih Buat PKB saat pelanggan siap dilayani.');
            redirect('sa/queue.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors['_'] = 'Gagal membuat antrian.' . (APP_DEBUG ? ' ' . $ex->getMessage() : '');
        }
    }
}

$err = fn(string $k) => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : '';
$pageTitle = 'Buat Antrian';
require __DIR__ . '/includes/header.php';
page_top('Kembali ke Daftar Antrian', 'sa/queue.php');
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
  <div><h1 class="page-title mb-1">Buat Antrian</h1><p class="page-sub mb-0">Cek nomor polisi, konfirmasi data pelanggan, lalu daftarkan ke antrian.</p></div>
  <span class="eyebrow-pill"><i class="bi bi-plus-circle"></i>Antrian baru • Belum disimpan</span>
</div>
<?php if (!empty($errors['_'])): ?><div class="alert alert-danger mt-3"><?= e($errors['_']) ?></div><?php endif; ?>

<form method="post" id="registerForm" data-once novalidate class="mt-3">
  <?= csrf_field() ?>
  <div class="card p-3 p-md-4 mb-3">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><h2 class="h5 fw-bold mb-0">Cek kendaraan pelanggan</h2><span class="small text-secondary"><b class="text-primary">*</b> Wajib diisi</span></div>
    <div class="row g-3 align-items-end">
      <div class="col-12 col-md-5">
        <label class="form-label fw-semibold" for="plat">Nomor Polisi <span class="text-danger">*</span></label>
        <div class="d-flex gap-2">
          <input class="form-control form-control-lg fw-bold <?= isset($errors['plat']) ? 'is-invalid' : '' ?>" id="plat" name="plat" value="<?= e($v['plat'] ? format_plat($v['plat']) : '') ?>" placeholder="DK 1945 AG" autocomplete="off" style="text-transform:uppercase" autofocus>
          <button type="button" class="btn btn-primary fw-semibold text-nowrap" id="checkPlateBtn"><i class="bi bi-search me-1"></i>Cek Nomor Polisi</button>
        </div>
        <?= $err('plat') ?>
      </div>
      <div class="col-12 col-md-3">
        <div class="form-label fw-semibold">Jenis plat <span class="text-danger">*</span></div>
        <?php foreach (['Pribadi' => 'No. Polisi Pribadi', 'Dinas' => 'No. Polisi Dinas'] as $val => $lbl): ?>
          <label class="radio-card mb-2"><input type="radio" name="tipe_plat" value="<?= e($val) ?>" <?= $v['tipe_plat'] === $val ? 'checked' : '' ?>><span><?= e($lbl) ?></span></label>
        <?php endforeach; ?>
      </div>
      <div class="col-12 col-md-4"><div id="plateResult" class="notice-box d-none"></div></div>
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-xl-9">
      <div class="card p-3 p-md-4 mb-3">
        <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">01</span><div><h2 class="h5 fw-bold mb-0">Data pelanggan &amp; kendaraan</h2>
          <div class="small text-secondary">Konfirmasi data terbaru dengan pelanggan. Semua kolom dapat ditinjau dan diperbarui.</div></div></div>
        <div class="row g-3">
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="nama">Nama lengkap <span class="text-danger">*</span></label><input class="form-control <?= isset($errors['nama']) ? 'is-invalid' : '' ?>" id="nama" name="nama" value="<?= e($v['nama']) ?>" maxlength="100"><?= $err('nama') ?></div>
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="no_hp">Nomor WhatsApp/HP aktif <span class="text-danger">*</span></label><input class="form-control <?= isset($errors['no_hp']) ? 'is-invalid' : '' ?>" id="no_hp" name="no_hp" value="<?= e($v['no_hp']) ?>" inputmode="tel"><?= $err('no_hp') ?></div>
          <div class="col-12"><label class="form-label fw-semibold" for="alamat">Alamat tinggal <span class="text-danger">*</span></label><input class="form-control <?= isset($errors['alamat']) ? 'is-invalid' : '' ?>" id="alamat" name="alamat" value="<?= e($v['alamat']) ?>" maxlength="255"><?= $err('alamat') ?></div>
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="email">Alamat email <span class="text-secondary fw-normal">(opsional)</span></label><input class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" id="email" name="email" type="email" value="<?= e($v['email']) ?>" maxlength="150"><?= $err('email') ?></div>
          <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="agama">Agama <span class="text-secondary fw-normal">(opsional)</span></label>
            <select class="form-select" id="agama" name="agama"><option value="">Pilih agama</option><?php foreach (AGAMA_OPTIONS as $a): ?><option <?= $v['agama'] === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select><?= $err('agama') ?></div>
          <div class="col-12" id="newCustFields">
            <div class="row g-3 new-cust-box mx-0 py-3">
              <div class="col-12"><div class="small fw-bold text-primary"><i class="bi bi-info-circle me-1"></i>Pelanggan baru: lengkapi identitas kendaraan</div></div>
              <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="nosin">Nomor mesin <span class="text-danger">*</span></label><input class="form-control <?= isset($errors['nosin']) ? 'is-invalid' : '' ?>" id="nosin" name="nosin" value="<?= e($v['nosin']) ?>" style="text-transform:uppercase"><?= $err('nosin') ?></div>
              <div class="col-12 col-md-6"><label class="form-label fw-semibold" for="no_rangka">Nomor rangka <span class="text-danger">*</span></label><input class="form-control <?= isset($errors['no_rangka']) ? 'is-invalid' : '' ?>" id="no_rangka" name="no_rangka" value="<?= e($v['no_rangka']) ?>" style="text-transform:uppercase"><?= $err('no_rangka') ?></div>
            </div>
          </div>
          <div class="col-12"><hr class="my-1"><label class="form-label fw-semibold mt-3" for="km">Odometer saat kunjungan (KM) <span class="text-danger">*</span></label>
            <div class="input-group"><input class="form-control <?= isset($errors['km']) ? 'is-invalid' : '' ?>" id="km" name="km" value="<?= e($v['km']) ?>" inputmode="numeric" placeholder="Masukkan angka odometer saat kunjungan"><span class="input-group-text bg-white fw-semibold">km</span></div>
            <?= $err('km') ?><div class="form-text">Cocokkan nomor mesin dan nomor rangka dengan STNK serta nomor yang tertera pada kendaraan.</div></div>
        </div>
      </div>

      <div class="card p-3 p-md-4 mb-3">
        <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">02</span><div><h2 class="h5 fw-bold mb-0">Sumber pengingat kunjungan</h2>
          <div class="small text-secondary">Apa yang mengingatkan pelanggan untuk datang servis kali ini? <span class="text-danger">*</span></div></div></div>
        <div class="row g-2"><?php foreach (SUMBER_OPTIONS as $o): ?>
          <div class="col-6 col-md-3"><label class="radio-card"><input type="radio" name="sumber" value="<?= e($o) ?>" <?= $v['sumber'] === $o ? 'checked' : '' ?>><span><?= e($o) ?></span></label></div>
        <?php endforeach; ?></div>
        <?= $err('sumber') ?>
      </div>
    </div>

    <div class="col-12 col-xl-3">
      <div class="card p-3 mb-3">
        <div class="fw-bold mb-2">Plat belum terdaftar?</div>
        <p class="small text-secondary">Jika nomor polisi tidak ditemukan, isi data pelanggan baru pada formulir yang sama.</p>
        <div class="notice-box mb-2"><div class="fw-bold small mb-1">Wajib untuk pelanggan baru</div>
          <ul class="small mb-0 ps-3"><li>Nama lengkap</li><li>Nomor mesin</li><li>Nomor rangka</li></ul></div>
        <p class="small text-secondary mb-2">Lengkapi juga kolom bertanda *. Email dan agama tetap opsional.</p>
        <hr class="my-2"><p class="small mb-0">Pilih Buat Antrian untuk mendaftarkan pelanggan baru beserta kendaraannya ke antrian.</p>
      </div>
      <div class="notice-box"><div class="fw-bold mb-1">Setelah antrian dibuat</div>
        <p class="small mb-2">Kembali ke Daftar Antrian, lalu pilih Buat PKB saat pelanggan siap dilayani.</p>
        <p class="small text-secondary mb-0">Keluhan, pekerjaan servis, dan estimasi biaya dicatat di PKB, bukan di tahap pendaftaran ini.</p></div>
    </div>
  </div>

  <div class="action-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div><div class="fw-semibold">Periksa kembali sebelum membuat antrian</div><div class="small text-secondary">Pelanggan akan masuk ke Daftar Antrian. PKB dibuat pada tahap berikutnya.</div></div>
    <div class="d-flex gap-2"><a class="btn btn-outline-secondary fw-semibold" href="<?= url('sa/queue.php') ?>">Batal / Kembali</a>
      <button type="submit" class="btn btn-primary fw-semibold px-4"><i class="bi bi-plus-circle me-1"></i>Buat Antrian</button></div>
  </div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
