<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/estimate.php';
require_role('sa');

$pdo = db();
$uid = (int)current_user()['id'];
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT * FROM service_queue WHERE id = ?'); $st->execute([$id]); $q = $st->fetch();
if (!$q || !in_array($q['status'], ['final_inspector_done', 'billing_done'], true)) {
    flash('warning', 'Billing hanya bisa dibuat untuk PKB yang sudah lulus inspeksi akhir.');
    redirect('sa/done.php');
}
$st = $pdo->prepare('SELECT * FROM customers WHERE plat_nomor = ?'); $st->execute([$q['plat_nomor']]); $c = $st->fetch() ?: [];
$billed = $q['status'] === 'billing_done';
$code = queue_code($q['queue_number']);
$errors = [];
$v = ['nama_pembayar' => $c['nama_konsumen'] ?? '', 'no_npwp' => $c['no_npwp'] ?? '', 'nama_npwp' => $c['nama_npwp'] ?? ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    foreach ($v as $k => $_) $v[$k] = trim((string)($_POST[$k] ?? ''));
    if (text_len($v['nama_pembayar']) > 100) $errors['nama_pembayar'] = 'Maksimal 100 karakter.';
    if (text_len($v['no_npwp']) > 30) $errors['no_npwp'] = 'Maksimal 30 karakter.';
    if (text_len($v['nama_npwp']) > 100) $errors['nama_npwp'] = 'Maksimal 100 karakter.';
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $lk = $pdo->prepare('SELECT status FROM service_queue WHERE id = ? FOR UPDATE'); $lk->execute([$id]);
            if ($lk->fetchColumn() !== 'final_inspector_done') throw new RuntimeException('Billing untuk PKB ini sudah dibuat atau statusnya berubah.');
            $nn = fn($x) => $x === '' ? null : $x;
            $pdo->prepare('UPDATE customers SET nama_konsumen = ?, no_npwp = ?, nama_npwp = ? WHERE plat_nomor = ?')
                ->execute([$nn($v['nama_pembayar']), $nn($v['no_npwp']), $nn($v['nama_npwp']), $q['plat_nomor']]);
            $est = pkb_estimate($pdo, $id);
            $pdo->prepare("UPDATE service_queue SET status = 'billing_done', billing_at = NOW(), billing_user_id = ?, biaya_jasa = ?, subtotal_sparepart = ?,
                                  diskon_persen = ?, diskon_amount = ?, grand_total = ? WHERE id = ?")
                ->execute([$uid, $est['jasa'], $est['parts'], $est['diskon_persen'], $est['diskon'], $est['total'], $id]);
            $pdo->commit();
            redirect('sa/billing.php?id=' . $id . '&done=1');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('danger', $ex->getMessage());
            redirect('sa/billing.php?id=' . $id);
        }
    }
}

$est = pkb_estimate($pdo, $id);
if ($billed) {   // angka yang tersimpan saat billing dibuat
    $est['jasa'] = (int)$q['biaya_jasa']; $est['parts'] = (int)$q['subtotal_sparepart']; $est['diskon_persen'] = (float)$q['diskon_persen'];
    $est['diskon'] = (int)$q['diskon_amount']; $est['total'] = (int)$q['grand_total']; $est['subtotal'] = $est['jasa'] + $est['parts'];
}
$st = $pdo->prepare("SELECT sp.nama, sp.keterangan, sp.satuan, q.qty FROM queue_spareparts q JOIN spareparts sp ON sp.id = q.sparepart_id WHERE q.queue_id = ? AND q.line_status = 'aktif' ORDER BY q.id");
$st->execute([$id]); $partLines = $st->fetchAll();
$st = $pdo->prepare('SELECT j.nama FROM queue_jenis_pekerjaan qj JOIN jenis_pekerjaan j ON j.id = qj.jenis_pekerjaan_id WHERE qj.queue_id = ? ORDER BY j.id'); $st->execute([$id]);
$jenis = implode(' • ', array_column($st->fetchAll(), 'nama'));
$bensin = (int)($q['bensin'] ?? 0);
$val = fn($x) => ($x === null || $x === '') ? 'Belum diisi' : e($x);
$ro = fn(string $label, $value) => '<div class="col-12 col-md-6"><div class="small text-secondary">' . e($label) . '</div><div class="fw-semibold">' . $value . '</div></div>';

$pageTitle = 'Billing ' . $code;
require __DIR__ . '/../includes/header.php';
page_top('Kembali ke Antrian Selesai', 'sa/done.php');
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
  <div><h1 class="page-title mb-1">Billing</h1><p class="page-sub mb-0">Tinjau data PKB dan rincian biaya sebelum membuat billing.</p></div>
  <span class="eyebrow-pill"><i class="bi bi-receipt"></i><?= $billed ? 'Billing dibuat • ' . e(date('H:i', strtotime($q['billing_at']))) : 'Draf billing • Belum dibuat' ?></span>
</div>
<div class="notice-box small my-3">Data dari Buat PKB • Hanya baca. Perubahan data dilakukan pada PKB.</div>

<form method="post" data-once novalidate><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
<div class="row g-3">
  <div class="col-12 col-xl-9">
    <section class="card p-3 p-md-4 mb-3">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">01</span><div><h2 class="h5 fw-bold mb-0">Data pelanggan</h2><div class="small text-secondary">Identitas dan kontak pelanggan dari PKB.</div></div></div>
      <div class="row g-3">
        <?= $ro('Nama lengkap', $val($c['nama'] ?? $q['nama'])) . $ro('Nomor WhatsApp/HP aktif', $val($c['no_hp'] ?? null)) ?>
        <?= $ro('Alamat tinggal', $val($c['alamat'] ?? null)) . $ro('Alamat email (opsional)', $val($c['email'] ?? null)) ?>
        <?= $ro('Agama (opsional)', ($c['agama'] ?? '') !== '' ? e($c['agama']) : 'Belum dipilih') . $ro('Status pembawa motor', e($q['pembawa_status'])) ?>
      </div>
    </section>
    <section class="card p-3 p-md-4 mb-3">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">02</span><div><h2 class="h5 fw-bold mb-0">Kendaraan &amp; operasional</h2><div class="small text-secondary">Identitas dan kondisi kendaraan saat diterima.</div></div></div>
      <div class="row g-3">
        <?= $ro('Tipe motor', $val($c['tipe_motor'] ?? null)) . $ro('Nomor Polisi', e(format_plat($q['plat_nomor']))) ?>
        <?= $ro('Nomor mesin', $val($c['nosin'] ?? null)) . $ro('Nomor rangka kendaraan', $val($c['no_rangka'] ?? null)) ?>
        <?= $ro('Kilometer pada odometer', e($q['km']) . ' km') ?>
        <div class="col-12 col-md-6"><div class="d-flex justify-content-between small"><span class="text-secondary">Kondisi bensin</span><b class="text-primary"><?= $bensin ?>% tangki</b></div>
          <div class="progress mt-1" style="height:8px"><div class="progress-bar" style="width:<?= $bensin ?>%"></div></div><div class="d-flex justify-content-between small text-secondary"><span>0%</span><span>50%</span><span>100%</span></div></div>
      </div>
    </section>
    <section class="card p-3 p-md-4 mb-3">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">03</span><div><h2 class="h5 fw-bold mb-0">Keluhan &amp; permintaan servis</h2><div class="small text-secondary">Catatan pelanggan, saran SA, dan suku cadang yang dipilih.</div></div></div>
      <div class="row g-3">
        <?= $ro('Keluhan customer', $val($q['keluhan'])) . $ro('Saran Service Advisor (SA)', $val($q['analisa_sa'])) ?>
        <?= $ro('Jenis servis', $val($jenis)) . $ro('Jenis promo', e($q['nama_promo'] ?: 'Non-Promo')) ?>
        <div class="col-12"><div class="small text-secondary mb-1">Sparepart yang diperlukan</div>
          <?php foreach ($partLines as $p): ?><div class="part-sum"><div class="flex-grow-1"><div class="fw-semibold"><?= e($p['nama']) ?></div><div class="small text-secondary"><?= e($p['keterangan'] ?? '') ?></div></div><span class="status-pill"><?= (int)$p['qty'] ?> <?= e($p['satuan']) ?></span></div><?php endforeach; ?>
          <?php if (!$partLines): ?><div class="small text-secondary">Tidak ada sparepart.</div><?php endif; ?></div>
      </div>
    </section>
    <section class="card p-3 p-md-4 mb-3">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">04</span><div><h2 class="h5 fw-bold mb-0">Data NPWP &amp; Pembayar</h2><div class="small text-secondary">Lengkapi identitas pembayar dan NPWP bila diperlukan untuk penagihan.</div></div></div>
      <div class="row g-3">
        <div class="col-12"><label class="form-label" for="f_nama_pembayar">Nama Pembayar</label>
          <div class="d-flex gap-2"><input class="form-control <?= isset($errors['nama_pembayar']) ? 'is-invalid' : '' ?>" id="f_nama_pembayar" name="nama_pembayar" value="<?= e($v['nama_pembayar']) ?>" placeholder="Masukkan nama orang / perusahaan pembayar" <?= $billed ? 'readonly' : '' ?>>
          <?php if (!$billed): ?><button type="button" class="btn btn-light fw-semibold text-primary text-nowrap" data-copy-to="#f_nama_pembayar" data-copy-text="<?= e($c['nama'] ?? $q['nama']) ?>">Samakan dengan pemilik</button><?php endif; ?></div></div>
        <?php $ro2 = $billed ? 'readonly' : ''; fld('no_npwp', 'Nomor NPWP (opsional)', $v, $errors, ['attrs' => "placeholder=\"Masukkan nomor NPWP\" $ro2"]); fld('nama_npwp', 'Nama NPWP (opsional)', $v, $errors, ['attrs' => "placeholder=\"Nama sesuai dokumen NPWP\" $ro2"]); ?>
      </div>
    </section>
    <section class="card p-3 p-md-4 mb-3">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">05</span><div><h2 class="h5 fw-bold mb-0">Rincian biaya &amp; promo</h2><div class="small text-secondary"><?= $billed ? 'Nilai yang tercatat saat billing dibuat.' : 'Nilai estimasi dari PKB, belum menjadi tagihan akhir.' ?></div></div></div>
      <div class="d-flex justify-content-between small mb-2"><span><?= e($q['nama_promo'] ?: 'Non Promo') ?> • <?= $est['diskon'] > 0 ? 'Potongan ' . e(rtrim(rtrim(number_format($est['diskon_persen'], 2, '.', ''), '0'), '.')) . '%' : 'Tidak ada potongan promo pada estimasi ini.' ?></span><b><?= e(rp($est['diskon'])) ?></b></div>
      <?php render_estimate_table($est); ?>
      <div class="notice-box small mt-3" style="background:#fff5e0"><b>Rincian estimasi biaya</b><br><?= e(rp($est['jasa'])) ?> (jasa) + <?= e(rp($est['parts'])) ?> (suku cadang)<?= $est['diskon'] > 0 ? ' − ' . e(rp($est['diskon'])) . ' (promo)' : '' ?> = <?= e(rp($est['total'])) ?>.</div>
      <p class="small text-secondary mt-3 mb-0">Ini bukan tagihan akhir. Biaya dapat berubah setelah pemeriksaan. Setiap tambahan pekerjaan atau suku cadang harus dikonfirmasi kepada pelanggan terlebih dahulu.</p>
    </section>
  </div>

  <div class="col-12 col-xl-3"><div class="pkb-side">
    <div class="unit-card mb-3">
      <div class="d-flex justify-content-between small fw-semibold mb-2"><span>Antrian dipilih</span><i class="bi bi-list-ul"></i></div>
      <div class="d-flex justify-content-between align-items-center border-bottom border-light border-opacity-25 pb-2 mb-2"><span class="display-6 fw-bold"><?= e($code) ?></span><span class="badge rounded-pill bg-light text-primary"><?= e(STATUS_LABELS[$q['status']][0]) ?></span></div>
      <div class="fw-bold fs-5"><?= e(format_plat($q['plat_nomor'])) ?></div><div class="small opacity-75"><?= e($c['tipe_motor'] ?? '-') ?></div>
      <div class="small opacity-75 mt-2">Pelanggan</div><div class="fw-semibold"><?= e($c['nama'] ?? $q['nama']) ?></div>
      <div class="small opacity-75">Terdaftar pukul <?= e(date('H:i', strtotime($q['created_at']))) ?></div>
    </div>
    <div class="card p-3">
      <div class="fw-bold mb-2"><i class="bi bi-receipt me-1"></i>Ringkasan billing</div>
      <?php if ($billed): ?>
        <div class="fw-semibold">Billing sudah dibuat</div><div class="small text-secondary mb-2"><?= e(pkb_no($q)) ?> • <?= e(date('d/m/Y H:i', strtotime($q['billing_at']))) ?></div>
      <?php else: ?>
        <div class="fw-semibold">Belum ada billing yang dibuat</div><div class="small text-secondary mb-2">Halaman ini adalah tinjauan data PKB, bukan struk atau bukti pembayaran.</div>
      <?php endif; ?>
      <hr class="my-2"><div class="small text-secondary"><?= $billed ? 'Total tagihan' : 'Total estimasi pada PKB' ?></div>
      <div class="display-6 fw-bold" style="color:var(--brand)"><?= e(rp($est['total'])) ?></div>
      <div class="small text-warning-emphasis mb-3">Jasa dan suku cadang: <?= e(rp($est['subtotal'])) ?>.</div>
      <?php if ($billed): ?>
        <a class="btn btn-primary w-100 fw-semibold" target="_blank" href="<?= url('sa/receipt.php?id=' . $id . '&print=1') ?>"><i class="bi bi-printer me-2"></i>Cetak Struk</a>
      <?php else: ?>
        <div class="fw-semibold small">Periksa sebelum melanjutkan</div><div class="small text-secondary mb-3">Lengkapi nomor mesin dan rangka, simpan PKB, lalu tinjau rincian biaya sebelum membuat billing.</div>
        <button type="submit" class="btn btn-primary w-100 fw-semibold"><i class="bi bi-calculator me-2"></i>Buat Billing</button>
        <div class="small text-secondary mt-2">Setelah billing dibuat, kasir dapat memilih cetak struk atau tanpa cetak.</div>
      <?php endif; ?>
    </div>
  </div></div>
</div>
</form>

<?php if ($billed && isset($_GET['done'])): ?>
<div class="modal fade" id="billingDoneModal" tabindex="-1" aria-labelledby="bdTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-body p-4">
    <div class="d-flex gap-3 align-items-center mb-3"><span class="menu-icon" style="width:72px;height:72px;font-size:2rem"><i class="bi bi-printer"></i></span>
      <div><div class="text-primary fw-bold">Billing berhasil dibuat</div><h2 class="fw-bold mb-0" id="bdTitle" style="font-size:1.8rem">Cetak struk sekarang?</h2></div></div>
    <p class="text-secondary">Kasir, apakah Anda ingin mencetak struk untuk pelanggan?</p>
    <div class="notice-box d-flex gap-2 small mb-3"><i class="bi bi-info-circle"></i><span>Pilih Tanpa Cetak jika tidak diperlukan. Billing tetap tersimpan meskipun struk tidak dicetak.</span></div>
    <hr>
    <div class="row g-2">
      <div class="col-6"><a class="btn btn-outline-secondary w-100 py-2 fw-bold" href="<?= url('sa/done.php') ?>">Tanpa Cetak</a></div>
      <div class="col-6"><a class="btn btn-primary w-100 py-2 fw-bold" id="printBtn" target="_blank" data-next="<?= e(url('sa/done.php')) ?>" href="<?= url('sa/receipt.php?id=' . $id . '&print=1') ?>"><i class="bi bi-printer me-2"></i>Cetak Struk</a></div>
    </div>
  </div></div></div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
