<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mechanic.php';   // tanggal_id()
require_once __DIR__ . '/../includes/form.php';       // text_len()
require_once __DIR__ . '/../includes/partmen.php';
require_role('partmen');

$pdo = db();
$uid = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // dokumen lebih besar dari batas post_max_size PHP: seluruh $_POST kosong
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('danger', 'Dokumen terlalu besar. Maksimal 5 MB.');
        redirect('partmen/receive.php');
    }
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'check') {
        $f = $_FILES['dokumen'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            flash('danger', 'Pilih satu dokumen terlebih dahulu.');
        } elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            flash('danger', $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE ? 'Dokumen terlalu besar. Maksimal 5 MB.' : 'Dokumen gagal diunggah. Coba lagi.');
        } elseif ($f['size'] > RECEIPT_MAX_BYTES) {
            flash('danger', 'Dokumen terlalu besar. Maksimal 5 MB.');
        } else {
            $name = basename((string)$f['name']);
            $res  = receipt_check($pdo, $f['tmp_name'], $name);
            $_SESSION['receipt_preview'] = $res + ['token' => bin2hex(random_bytes(16))];
        }
        redirect('partmen/receive.php');
    }

    if ($action === 'cancel') {
        unset($_SESSION['receipt_preview']);
        redirect('partmen/receive.php');
    }

    if ($action === 'save') {
        $pv = $_SESSION['receipt_preview'] ?? null;
        if (!$pv || !hash_equals($pv['token'], (string)($_POST['token'] ?? ''))) {
            flash('danger', 'Hasil pemeriksaan sudah tidak berlaku. Periksa dokumen lagi.');
            redirect('partmen/receive.php');
        }
        $bad = array_filter($pv['rows'], fn($r) => $r['error']);
        if ($pv['fatal'] || $bad || !$pv['rows']) {
            flash('danger', 'Masih ada baris yang perlu diperbaiki. Perbaiki dokumen lalu periksa ulang.');
            redirect('partmen/receive.php');
        }
        unset($_SESSION['receipt_preview']);   // sekali pakai: klik ganda tidak menambah stok dua kali
        try {
            $r = receipt_apply($pdo, $pv['rows'], $pv['file'], $uid);
            flash('success', 'Stok diperbarui: ' . $r['new'] . ' sparepart baru, ' . $r['updated'] . ' stok bertambah.');
            redirect('partmen/stock.php');
        } catch (Throwable $ex) {
            flash('danger', 'Gagal menyimpan: ' . (APP_DEBUG ? $ex->getMessage() : 'terjadi kesalahan. Periksa dokumen lalu coba lagi.'));
            redirect('partmen/receive.php');
        }
    }
    redirect('partmen/receive.php');
}

$pv   = $_SESSION['receipt_preview'] ?? null;
$rows = $pdo->query('SELECT kode, nama, keterangan, harga, satuan, stok, stok_minimum FROM spareparts WHERE aktif = 1 ORDER BY nama')->fetchAll();
$cnt  = ['st-ok' => 0, 'st-low' => 0, 'st-out' => 0];
foreach ($rows as $r) $cnt[stock_status((int)$r['stok'], (int)$r['stok_minimum'])[1]]++;
$nErr = $pv ? count(array_filter($pv['rows'], fn($r) => $r['error'])) : 0;
$nNew = $pv ? count(array_filter($pv['rows'], fn($r) => !$r['error'] && $r['action'] === 'baru')) : 0;
$nAdd = $pv ? count(array_filter($pv['rows'], fn($r) => !$r['error'] && $r['action'] === 'tambah')) : 0;

$pageTitle = 'Update Stok Sparepart';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <a class="text-decoration-none fw-semibold" href="<?= url('partmen/stock.php') ?>"><i class="bi bi-arrow-left me-1"></i>Kembali ke suku cadang</a>
  <span class="text-secondary small">Partmen • <?= e(tanggal_id()) ?></span>
</div>
<h1 class="page-title mb-1">Update Stok Sparepart</h1>
<p class="text-secondary">Unggah dokumen Excel atau CSV untuk memperbarui stok sparepart, lalu periksa data sebelum disimpan.</p>

<div class="card p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="h5 fw-bold mb-0">Unggah dokumen stok sparepart</h2>
    <a class="btn btn-outline-primary btn-sm fw-semibold" href="<?= url('partmen/template.php') ?>"><i class="bi bi-download me-1"></i>Unduh template</a>
  </div>
  <form method="post" enctype="multipart/form-data" id="receiveForm" data-once>
    <?= csrf_field() ?><input type="hidden" name="action" value="check">
    <div class="row g-3">
      <div class="col-12 col-lg-7">
        <div class="dropzone" id="dropzone">
          <div class="dz-icon"><i class="bi bi-file-earmark-text"></i></div>
          <div class="flex-grow-1">
            <div class="fw-bold">Tarik dan letakkan dokumen di sini</div>
            <div class="small text-secondary">Excel (.xlsx, .xls) atau CSV (.csv) • Maks. 5 MB</div>
            <div class="small text-secondary mt-1" id="dzName">Belum ada dokumen dipilih</div>
          </div>
          <input type="file" name="dokumen" id="dokumen" accept=".xlsx,.xls,.csv" hidden>
          <button type="button" class="btn btn-primary fw-semibold" id="pickFile"><i class="bi bi-upload me-1"></i>Pilih dokumen</button>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
          <span class="small text-secondary">Pilih satu dokumen untuk melanjutkan ke pemeriksaan data.</span>
          <button type="submit" class="btn btn-primary fw-semibold" id="checkBtn" disabled>Periksa dokumen <i class="bi bi-arrow-right ms-1"></i></button>
        </div>
      </div>
      <div class="col-12 col-lg-5">
        <div class="notice-box h-100">
          <div class="fw-bold mb-2"><i class="bi bi-info-circle me-1"></i>Panduan format dokumen</div>
          <div class="fw-semibold small">Gunakan susunan kolom pada template</div>
          <div class="small mb-2">Kode sparepart, nama sparepart, jumlah, satuan, dan harga satuan.</div>
          <div class="fw-semibold small">Satu baris untuk setiap sparepart</div>
          <div class="small mb-2">Isi jumlah dan harga dengan angka; untuk CSV, gunakan pemisah koma dan format UTF-8.</div>
          <hr class="my-2">
          <div class="small">Stok belum berubah. Data dokumen akan diperiksa terlebih dahulu sebelum stok diperbarui.</div>
        </div>
      </div>
    </div>
  </form>
</div>

<?php if ($pv): ?>
  <div class="card p-3 p-md-4 mb-4 <?= ($pv['fatal'] || $nErr) ? 'border-danger' : 'border-success' ?>" style="border:1px solid">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
      <div><h2 class="h5 fw-bold mb-0">Hasil pemeriksaan dokumen</h2><div class="small text-secondary"><?= e($pv['file']) ?></div></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-sm btn-outline-secondary">Batal</button></form>
    </div>
    <?php if ($pv['fatal']): ?>
      <div class="alert alert-danger mb-0"><i class="bi bi-x-octagon-fill me-1"></i><?= e($pv['fatal']) ?></div>
    <?php else: ?>
      <p class="mb-2"><strong><?= count($pv['rows']) ?></strong> baris diperiksa:
        <span class="text-primary"><?= $nNew ?> sparepart baru</span>, <span class="text-primary"><?= $nAdd ?> tambah stok</span>,
        <span class="<?= $nErr ? 'text-danger fw-bold' : 'text-secondary' ?>"><?= $nErr ?> perlu diperbaiki</span>.
        <span class="text-secondary">Stok belum berubah sampai Anda menyimpan.</span></p>
      <div class="table-responsive" style="max-height:24rem">
        <table class="table table-sm align-middle mb-3">
          <thead class="table-light"><tr><th>Baris</th><th>Kode</th><th>Nama</th><th class="text-end">Jumlah</th><th class="text-end">Harga</th><th>Hasil</th></tr></thead>
          <tbody>
          <?php foreach ($pv['rows'] as $r): ?>
            <tr class="<?= $r['error'] ? 'table-danger' : '' ?>">
              <td><?= (int)$r['line'] ?></td><td><?= e($r['kode']) ?></td><td><?= e($r['nama']) ?></td>
              <td class="text-end"><?= $r['error'] ? '' : (int)$r['jumlah'] . ' ' . e($r['satuan'] ?: '') ?></td>
              <td class="text-end"><?= $r['error'] ? '' : e(rupiah($r['harga'])) ?></td>
              <td><?php if ($r['error']): ?><span class="text-danger small"><i class="bi bi-x-circle me-1"></i><?= e($r['error']) ?></span>
                  <?php elseif ($r['action'] === 'baru'): ?><span class="st-pill st-ok"><i class="dot"></i>Baru</span>
                  <?php else: ?><span class="st-pill st-ok"><i class="dot"></i>Stok <?= (int)$r['stok_now'] ?> → <?= (int)$r['stok_now'] + (int)$r['jumlah'] ?></span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($nErr): ?><div class="alert alert-danger py-2 small">Perbaiki baris yang bertanda merah pada dokumen, lalu unggah dan periksa lagi. Dokumen hanya bisa disimpan bila semua baris benar.</div><?php endif; ?>
      <form method="post" data-once><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="token" value="<?= e($pv['token']) ?>">
        <button class="btn btn-success fw-semibold px-4" <?= $nErr ? 'disabled' : '' ?>><i class="bi bi-check2-circle me-1"></i>Simpan Pembaruan Stok</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
  <div><h2 class="h5 fw-bold mb-0">Pratinjau daftar sparepart <span class="status-pill ms-1"><?= count($rows) ?></span></h2>
    <div class="small text-secondary">Data stok saat ini di bengkel, bukan hasil unggahan dokumen.</div></div>
  <span class="status-pill">Inventaris saat ini</span>
</div>
<div class="card stock-card">
  <div class="table-responsive">
    <table class="table stock-table align-middle mb-0">
      <thead><tr><th>Kode sparepart</th><th>Nama sparepart</th><th>Stok tersedia</th><th>Harga satuan</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="fw-semibold"><?= e($r['kode'] ?? '-') ?></td>
          <td><div class="fw-semibold"><?= e($r['nama']) ?></div><?php if ($r['keterangan']): ?><div class="small text-secondary"><?= e($r['keterangan']) ?></div><?php endif; ?></td>
          <td><span class="stock-num"><?= (int)$r['stok'] ?></span> <span class="small text-secondary"><?= e($r['satuan']) ?></span></td>
          <td class="fw-semibold"><?= e(rupiah($r['harga'])) ?></td>
          <td><?= stock_pill((int)$r['stok'], (int)$r['stok_minimum']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="d-flex flex-wrap justify-content-between small text-secondary px-3 py-2 border-top">
    <span>Menampilkan <?= count($rows) ?> dari <?= count($rows) ?> sparepart</span>
    <span><?= $cnt['st-ok'] ?> tersedia • <?= $cnt['st-low'] ?> stok menipis • <?= $cnt['st-out'] ?> habis</span>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
