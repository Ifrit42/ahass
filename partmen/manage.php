<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';   // tanggal_id()
require_once __DIR__ . '/../includes/form.php';       // fld(), sel(), text_len()
require_once __DIR__ . '/../includes/partmen.php';
require_role('partmen');

$pdo = db();
$uid = current_user()['id'];
$q   = trim((string)($_GET['q'] ?? ''));
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$new = isset($_GET['new']) || ($_POST['action'] ?? '') === 'create';
$errors = [];

/** Validasi isian info sparepart. Mengembalikan [nilai, galat]. */
function part_input(PDO $pdo, int $selfId): array
{
    $s = fn(string $k): string => trim((string)($_POST[$k] ?? ''));
    $v = ['kode' => $s('kode'), 'nama' => $s('nama'),
          'keterangan' => $s('keterangan'), 'harga' => $s('harga'), 'satuan' => $s('satuan') ?: 'pcs', 'stok_minimum' => $s('stok_minimum') === '' ? '5' : $s('stok_minimum')];
    $err = [];
    if ($v['kode'] === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9\-._\/]{0,29}$/', $v['kode'])) $err['kode'] = 'Kode wajib diisi (huruf/angka, maks. 30 karakter).';
    if ($v['nama'] === '' || text_len($v['nama']) > 150) $err['nama'] = 'Nama wajib diisi (maks. 150 karakter).';
    if (text_len($v['keterangan']) > 150) $err['keterangan'] = 'Maks. 150 karakter.';
    if (text_len($v['satuan']) > 20) $err['satuan'] = 'Maks. 20 karakter.';
    if (!ctype_digit($v['harga']) || (int)$v['harga'] > 100000000) $err['harga'] = 'Harga harus berupa angka.';
    if (!ctype_digit($v['stok_minimum']) || (int)$v['stok_minimum'] > 100000) $err['stok_minimum'] = 'Harus berupa angka.';
    if (!isset($err['kode'])) {
        $d = $pdo->prepare('SELECT id FROM spareparts WHERE kode = ? AND id <> ?');
        $d->execute([$v['kode'], $selfId]);
        if ($d->fetchColumn()) $err['kode'] = 'Kode ini sudah dipakai sparepart lain.';
    }
    return [$v, $err];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            [$v, $errors] = part_input($pdo, 0);
            $stok = trim((string)($_POST['stok'] ?? '0'));
            if (!ctype_digit($stok) || (int)$stok > 1000000) $errors['stok'] = 'Stok awal harus berupa angka.';
            if (!$errors) {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO spareparts (kode, nama, keterangan, harga, satuan, stok_minimum) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$v['kode'], $v['nama'], $v['keterangan'] ?: null, (int)$v['harga'], $v['satuan'], (int)$v['stok_minimum']]);
                $pid = (int)$pdo->lastInsertId();
                if ((int)$stok > 0) stock_move($pdo, $pid, 'masuk', (int)$stok, 'manual', null, 'Stok awal', $uid);
                $pdo->commit();
                flash('success', 'Sparepart baru disimpan.');
                redirect('partmen/manage.php?id=' . $pid);
            }
            $form = $v + ['stok' => $stok];
        } else {
            $st = $pdo->prepare('SELECT * FROM spareparts WHERE id = ?'); $st->execute([$id]);
            if (!$st->fetch()) throw new RuntimeException('Sparepart tidak ditemukan.');

            if ($action === 'add_stock') {
                $n = filter_var($_POST['jumlah'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
                if ($n === false) throw new RuntimeException('Jumlah stok masuk harus angka 1–100.000.');
                $note = trim((string)($_POST['catatan'] ?? ''));
                if (text_len($note) > 200) throw new RuntimeException('Catatan maksimal 200 karakter.');
                $pdo->beginTransaction();
                $now = stock_move($pdo, $id, 'masuk', $n, 'manual', null, $note === '' ? 'Kiriman baru' : $note, $uid);
                $pdo->commit();
                flash('success', "Stok bertambah $n. Stok sekarang $now.");
            } elseif ($action === 'correct_stock') {
                $to = filter_var($_POST['stok_baru'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
                $why = trim((string)($_POST['alasan'] ?? ''));
                if ($to === false) throw new RuntimeException('Stok baru harus angka 0 atau lebih.');
                if ($why === '' || text_len($why) > 200) throw new RuntimeException('Tulis alasan koreksi stok (maks. 200 karakter).');
                $pdo->beginTransaction();
                $cur = $pdo->prepare('SELECT stok FROM spareparts WHERE id = ? FOR UPDATE'); $cur->execute([$id]);
                $delta = $to - (int)$cur->fetchColumn();
                if ($delta === 0) { $pdo->rollBack(); throw new RuntimeException('Stok baru sama dengan stok sekarang.'); }
                stock_move($pdo, $id, 'koreksi', $delta, 'manual', null, $why, $uid);
                $pdo->commit();
                flash('success', "Stok dikoreksi menjadi $to.");
            } elseif ($action === 'save_info') {
                [$v, $errors] = part_input($pdo, $id);
                if (!$errors) {
                    $pdo->prepare('UPDATE spareparts SET kode = ?, nama = ?, keterangan = ?, harga = ?, satuan = ?, stok_minimum = ?, aktif = ? WHERE id = ?')
                        ->execute([$v['kode'], $v['nama'], $v['keterangan'] ?: null, (int)$v['harga'], $v['satuan'], (int)$v['stok_minimum'], isset($_POST['aktif']) ? 1 : 0, $id]);
                    flash('success', 'Info sparepart disimpan.');
                } else {
                    $form = $v;
                }
            } else {
                throw new RuntimeException('Aksi tidak dikenal.');
            }
            if (!$errors) redirect('partmen/manage.php?id=' . $id);
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
        redirect($id ? 'partmen/manage.php?id=' . $id : 'partmen/manage.php');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', 'Gagal menyimpan.' . (APP_DEBUG ? ' ' . $ex->getMessage() : ''));
        redirect($id ? 'partmen/manage.php?id=' . $id : 'partmen/manage.php');
    }
}

// pemindai barcode mengetik kode lalu Enter -> kode persis cocok langsung membuka sparepart
$matches = [];
if ($q !== '' && !$id && !$new) {
    $ex = $pdo->prepare('SELECT id FROM spareparts WHERE kode = ? LIMIT 1');
    $ex->execute([$q]);
    if ($hit = $ex->fetchColumn()) redirect('partmen/manage.php?id=' . (int)$hit);
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $m = $pdo->prepare('SELECT id, kode, nama, stok, satuan, stok_minimum FROM spareparts WHERE nama LIKE ? OR kode LIKE ? ORDER BY nama LIMIT 20');
    $m->execute([$like, $like]);
    $matches = $m->fetchAll();
}

$part = null; $moves = [];
if ($id && !$new) {
    $st = $pdo->prepare('SELECT * FROM spareparts WHERE id = ?'); $st->execute([$id]);
    $part = $st->fetch();
    if (!$part) { flash('danger', 'Sparepart tidak ditemukan.'); redirect('partmen/manage.php'); }
    $mv = $pdo->prepare('SELECT m.*, u.full_name FROM stock_movements m LEFT JOIN users u ON u.id = m.user_id WHERE m.sparepart_id = ? ORDER BY m.id DESC LIMIT 10');
    $mv->execute([$id]);
    $moves = $mv->fetchAll();
}
$f = $form ?? ($part ?? ['kode' => $_GET['kode'] ?? '', 'nama' => '', 'keterangan' => '', 'harga' => '', 'satuan' => 'pcs', 'stok_minimum' => 5, 'stok' => 0]);

$pageTitle = 'Kelola Sparepart';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <a class="text-decoration-none fw-semibold" href="<?= url('home.php') ?>"><i class="bi bi-arrow-left me-1"></i>Kembali ke beranda</a>
  <span class="text-secondary small">Partmen • <?= e(tanggal_id()) ?></span>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div><h1 class="page-title mb-1">Kelola Sparepart</h1><p class="text-secondary mb-0">Input kiriman baru sparepart &amp; scan barcode sparepart.</p></div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-primary fw-semibold" href="<?= url('partmen/receive.php') ?>"><i class="bi bi-file-earmark-arrow-up me-1"></i>Unggah dokumen</a>
    <a class="btn btn-primary fw-semibold" href="<?= url('partmen/manage.php?new=1') ?>"><i class="bi bi-plus-lg me-1"></i>Sparepart baru</a>
  </div>
</div>

<form method="get" class="card p-3 mb-3">
  <label class="form-label fw-semibold" for="scan"><i class="bi bi-upc-scan me-1"></i>Scan barcode atau cari sparepart</label>
  <div class="input-group">
    <input class="form-control form-control-lg" id="scan" name="q" value="<?= e($q) ?>" placeholder="Arahkan pemindai ke barcode, atau ketik kode / nama" autocomplete="off" autofocus>
    <button class="btn btn-primary px-4">Cari</button>
  </div>
  <div class="form-text">Pemindai barcode USB bekerja seperti keyboard: bidik barcode, kode terisi dan otomatis dicari.</div>
</form>

<?php if ($q !== '' && !$part && !$new): ?>
  <div class="card p-3 mb-3">
    <?php if (!$matches): ?>
      <div class="text-secondary">Tidak ada sparepart untuk “<?= e($q) ?>”. <a href="<?= url('partmen/manage.php?new=1&kode=' . rawurlencode($q)) ?>">Tambahkan sebagai sparepart baru</a>.</div>
    <?php else: foreach ($matches as $m): ?>
      <a class="d-flex flex-wrap align-items-center gap-2 border-top py-2 text-decoration-none text-body" href="<?= url('partmen/manage.php?id=' . (int)$m['id']) ?>">
        <span class="fw-semibold"><?= e($m['nama']) ?></span><span class="small text-secondary"><?= e($m['kode'] ?? '-') ?> · stok <?= (int)$m['stok'] ?> <?= e($m['satuan']) ?></span>
        <span class="ms-auto"><?= stock_pill((int)$m['stok'], (int)$m['stok_minimum']) ?></span>
      </a>
    <?php endforeach; endif; ?>
  </div>
<?php endif; ?>

<?php if ($new): ?>
  <form method="post" class="card p-3 p-md-4 mb-3" data-once novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <h2 class="h5 fw-bold">Sparepart baru</h2>
    <div class="row g-3">
      <?php fld('kode', 'Kode sparepart', $f, $errors, ['req' => 1]); fld('nama', 'Nama sparepart', $f, $errors, ['req' => 1]);
            fld('keterangan', 'Keterangan (mis. tipe motor)', $f, $errors, ['col' => 'col-12']);
            fld('harga', 'Harga satuan (Rp)', $f, $errors, ['req' => 1, 'col' => 'col-6 col-md-3', 'attrs' => 'inputmode="numeric"']);
            fld('satuan', 'Satuan', $f, $errors, ['col' => 'col-6 col-md-3']);
            fld('stok', 'Stok awal', $f, $errors, ['col' => 'col-6 col-md-3', 'attrs' => 'inputmode="numeric"']);
            fld('stok_minimum', 'Batas stok menipis', $f, $errors, ['col' => 'col-6 col-md-3', 'attrs' => 'inputmode="numeric"']); ?>
    </div>
    <div class="mt-3"><button class="btn btn-primary fw-semibold px-4">Simpan Sparepart</button> <a class="btn btn-outline-secondary" href="<?= url('partmen/manage.php') ?>">Batal</a></div>
  </form>
<?php endif; ?>

<?php if ($part): ?>
  <div class="card p-3 p-md-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
      <div><h2 class="h5 fw-bold mb-0"><?= e($part['nama']) ?></h2>
        <div class="small text-secondary"><?= e($part['kode'] ?? '-') ?> · <?= e(rupiah($part['harga'])) ?></div></div>
      <div class="text-end"><div><span class="display-6 fw-bold"><?= (int)$part['stok'] ?></span> <span class="text-secondary"><?= e($part['satuan']) ?></span></div><?= stock_pill((int)$part['stok'], (int)$part['stok_minimum']) ?></div>
    </div>
  </div>
  <div class="row g-3 mb-3">
    <div class="col-12 col-lg-6">
      <form method="post" class="card p-3 p-md-4 h-100" data-once><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="add_stock">
        <h3 class="h6 fw-bold"><i class="bi bi-box-arrow-in-down me-1"></i>Stok masuk (kiriman baru)</h3>
        <label class="form-label small fw-semibold" for="jumlah">Jumlah masuk (<?= e($part['satuan']) ?>)</label>
        <input class="form-control mb-2" id="jumlah" name="jumlah" type="number" min="1" max="100000" required>
        <input class="form-control mb-3" name="catatan" maxlength="200" placeholder="Catatan, mis. no. surat jalan (opsional)">
        <button class="btn btn-success fw-semibold">Tambah Stok</button>
      </form>
    </div>
    <div class="col-12 col-lg-6">
      <form method="post" class="card p-3 p-md-4 h-100" data-once><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="correct_stock">
        <h3 class="h6 fw-bold"><i class="bi bi-pencil-square me-1"></i>Koreksi stok (hasil hitung fisik)</h3>
        <label class="form-label small fw-semibold" for="stok_baru">Stok yang benar</label>
        <input class="form-control mb-2" id="stok_baru" name="stok_baru" type="number" min="0" max="1000000" required>
        <input class="form-control mb-3" name="alasan" maxlength="200" placeholder="Alasan koreksi (wajib)" required>
        <button class="btn btn-outline-primary fw-semibold">Koreksi Stok</button>
      </form>
    </div>
  </div>
  <form method="post" class="card p-3 p-md-4 mb-3" data-once novalidate><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="save_info">
    <h3 class="h6 fw-bold">Info sparepart</h3>
    <div class="row g-3">
      <?php fld('kode', 'Kode sparepart', $f, $errors, ['req' => 1]); fld('nama', 'Nama sparepart', $f, $errors, ['req' => 1]);
            fld('keterangan', 'Keterangan (mis. tipe motor)', $f, $errors, ['col' => 'col-12']);
            fld('harga', 'Harga satuan (Rp)', $f, $errors, ['req' => 1, 'col' => 'col-6 col-md-3', 'attrs' => 'inputmode="numeric"']);
            fld('satuan', 'Satuan', $f, $errors, ['col' => 'col-6 col-md-3']);
            fld('stok_minimum', 'Batas stok menipis', $f, $errors, ['col' => 'col-6 col-md-3', 'attrs' => 'inputmode="numeric"']); ?>
      <div class="col-6 col-md-3 d-flex align-items-end"><div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="aktif" name="aktif" value="1" <?= (isset($form) ? isset($_POST['aktif']) : (int)$part['aktif'] === 1) ? 'checked' : '' ?>><label class="form-check-label" for="aktif">Aktif</label></div></div>
    </div>
    <div class="mt-3"><button class="btn btn-primary fw-semibold px-4">Simpan Info</button></div>
  </form>
  <?php if ($moves): ?>
    <div class="card p-3 p-md-4 mb-3"><h3 class="h6 fw-bold">Riwayat stok terakhir</h3>
      <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Waktu</th><th>Jenis</th><th class="text-end">Jumlah</th><th class="text-end">Stok</th><th>Catatan</th><th>Oleh</th></tr></thead><tbody>
        <?php foreach ($moves as $mv): ?><tr><td><?= e(date('d/m H:i', strtotime($mv['created_at']))) ?></td>
          <td><?= e(['masuk' => 'Masuk', 'keluar' => 'Keluar', 'koreksi' => 'Koreksi'][$mv['type']]) ?></td>
          <td class="text-end fw-semibold <?= (int)$mv['qty'] < 0 ? 'text-danger' : 'text-success' ?>"><?= (int)$mv['qty'] > 0 ? '+' : '' ?><?= (int)$mv['qty'] ?></td>
          <td class="text-end"><?= (int)$mv['stok_after'] ?></td><td class="small"><?= e($mv['note'] ?? '') ?></td><td class="small"><?= e($mv['full_name'] ?? '-') ?></td></tr><?php endforeach; ?>
        </tbody></table></div></div>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
