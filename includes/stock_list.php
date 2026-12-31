<?php
/** Halaman "Suku Cadang" (daftar stok). Dipakai Partmen (dengan tombol Upload Dokumen) dan Mekanik (hanya lihat). */
require_once __DIR__ . '/partmen.php';

function render_stock_list(bool $canUpload): void
{
    $rows = db()->query('SELECT id, kode, nama, keterangan, harga, satuan, stok, stok_minimum FROM spareparts WHERE aktif = 1 ORDER BY nama')->fetchAll();
    $cnt = ['st-ok' => 0, 'st-low' => 0, 'st-out' => 0];
    foreach ($rows as $r) $cnt[stock_status((int)$r['stok'], (int)$r['stok_minimum'])[1]]++;

    $pageTitle = 'Suku Cadang';
    require __DIR__ . '/header.php';
    page_top('Kembali ke beranda', 'home.php');
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
      <div><h1 class="page-title mb-1">Suku Cadang</h1><p class="text-secondary mb-0">Cek ketersediaan stok dan informasi sparepart bengkel.</p></div>
      <?php if ($canUpload): ?>
        <a class="btn btn-primary fw-semibold px-4 py-2" href="<?= url('partmen/receive.php') ?>"><i class="bi bi-tag me-2"></i>Upload Dokumen <i class="bi bi-arrow-right ms-2"></i></a>
      <?php endif; ?>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h2 class="h5 fw-bold mb-0">Daftar sparepart <span class="status-pill ms-1"><?= count($rows) ?></span></h2>
      <div class="input-group search-box">
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" id="stockSearch" placeholder="Cari nama atau kode sparepart" autocomplete="off">
      </div>
    </div>

    <div class="card stock-card">
      <div class="table-responsive">
        <table class="table stock-table align-middle mb-0" id="stockTable">
          <thead><tr><th>Kode sparepart</th><th>Nama sparepart</th><th>Stok tersedia</th><th>Harga satuan</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr data-search="<?= e(strtolower($r['nama'] . ' ' . $r['kode'] . ' ' . $r['keterangan'])) ?>">
              <td class="fw-semibold"><?= e($r['kode'] ?? '-') ?></td>
              <td><div class="fw-semibold"><?= e($r['nama']) ?></div><?php if ($r['keterangan']): ?><div class="small text-secondary"><?= e($r['keterangan']) ?></div><?php endif; ?></td>
              <td><span class="stock-num"><?= (int)$r['stok'] ?></span> <span class="small text-secondary"><?= e($r['satuan']) ?></span></td>
              <td class="fw-semibold"><?= e(rupiah($r['harga'])) ?></td>
              <td><?= stock_pill((int)$r['stok'], (int)$r['stok_minimum']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-secondary py-5">Belum ada data sparepart.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="d-flex flex-wrap justify-content-between small text-secondary px-3 py-2 border-top">
        <span id="stockFooter">Menampilkan <?= count($rows) ?> dari <?= count($rows) ?> sparepart</span>
        <span><?= $cnt['st-ok'] ?> tersedia • <?= $cnt['st-low'] ?> stok menipis • <?= $cnt['st-out'] ?> habis</span>
      </div>
    </div>
    <?php
    require __DIR__ . '/footer.php';
}
