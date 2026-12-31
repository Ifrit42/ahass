<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/form.php';
require_once __DIR__ . '/../includes/lcr.php';
require_once __DIR__ . '/../includes/mechanic.php';
require_once __DIR__ . '/../includes/partmen.php';
require_once __DIR__ . '/../includes/estimate.php';
require_role('sa');

const PKB_EDITABLE   = ['waiting', 'mechanic_in_progress', 'mechanic_done', 'final_inspector_in_progress', 'final_inspector_done'];
const PKB_CANCELABLE = ['waiting', 'mechanic_in_progress', 'mechanic_done', 'final_inspector_in_progress'];
const PEMBAWA_STATUS = ['Pemilik', 'Pemakai', 'Lainnya'];
const AGAMA_LIST     = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu'];
const TIPE_MOTOR     = ['Honda Vario 125', 'Honda Vario 150', 'Honda Vario 160', 'Honda BeAT', 'Honda Scoopy', 'Honda Genio', 'Honda PCX 160',
                        'Honda ADV 160', 'Honda Supra X 125', 'Honda Revo', 'Honda Blade', 'Honda CB150R', 'Honda CBR150R', 'Honda CRF150L', 'Honda Stylo 160'];

$pdo = db();
$uid = (int)current_user()['id'];
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT * FROM service_queue WHERE id = ?');
$st->execute([$id]);
$q = $st->fetch();
if (!$q) { flash('danger', 'Data antrian tidak ditemukan.'); redirect('sa/queue.php'); }
if (!in_array($q['status'], PKB_EDITABLE, true)) {
    flash('warning', 'PKB ini berstatus "' . (STATUS_LABELS[$q['status']][0] ?? $q['status']) . '" dan tidak bisa diubah lagi.');
    redirect('sa/done.php');
}
$isEdit = $q['status'] !== 'waiting';
$code   = queue_code($q['queue_number']);
$backTo = $isEdit ? 'sa/done.php' : 'sa/queue.php';

// ================= Batalkan / Hapus PKB (wajib alasan) =================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['cancel', 'delete'], true)) {
    csrf_verify();
    $reason = trim((string)($_POST['alasan'] ?? ''));
    try {
        if (text_len($reason) < 5 || text_len($reason) > 255) throw new RuntimeException('Tulis alasan pembatalan / penghapusan (5–255 karakter) terlebih dahulu.');
        $pdo->beginTransaction();
        $lk = $pdo->prepare('SELECT status, mechanic_started_at FROM service_queue WHERE id = ? FOR UPDATE');
        $lk->execute([$id]);
        $cur = $lk->fetch();
        if ($_POST['action'] === 'cancel') {
            if (!$cur || !in_array($cur['status'], PKB_CANCELABLE, true)) throw new RuntimeException('Status berubah, PKB tidak bisa dibatalkan lagi.');
            $pdo->prepare("UPDATE service_queue SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?")->execute([$reason, $id]);
            $pdo->prepare("UPDATE parts_handover SET status = 'dibatalkan', done_at = NOW() WHERE queue_id = ? AND status = 'menunggu'")->execute([$id]);
            $pdo->prepare("INSERT INTO audit_log (user_id, action, ref, detail) VALUES (?, 'batal_pkb', ?, ?)")->execute([$uid, pkb_no($q) . ' ' . $q['plat_nomor'], mb_safe_cut($reason, 400)]);
            $msg = "PKB $code (" . format_plat($q['plat_nomor']) . ') dibatalkan. Catatan tetap tersimpan.';
        } else {
            $issued = $pdo->prepare('SELECT COUNT(*) FROM queue_spareparts WHERE queue_id = ? AND qty_issued > 0'); $issued->execute([$id]);
            if (!$cur || !in_array($cur['status'], ['waiting', 'mechanic_in_progress'], true) || $cur['mechanic_started_at'] !== null || (int)$issued->fetchColumn() > 0) {
                throw new RuntimeException('PKB ini sudah dikerjakan atau sparepartnya sudah diserahkan, jadi tidak bisa dihapus. Gunakan Batalkan PKB.');
            }
            $pdo->prepare("INSERT INTO audit_log (user_id, action, ref, detail) VALUES (?, 'hapus_pkb', ?, ?)")->execute([$uid, pkb_no($q) . ' ' . $q['plat_nomor'], mb_safe_cut($reason, 400)]);
            $pdo->prepare('DELETE FROM service_queue WHERE id = ?')->execute([$id]);
            $msg = "PKB $code (" . format_plat($q['plat_nomor']) . ') dihapus permanen.';
        }
        $pdo->commit();
        flash('success', $msg);
        redirect($backTo);
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $ex->getMessage());
        redirect('sa/process.php?id=' . $id);
    }
}

// ================= Data master & nilai awal =================
$st = $pdo->prepare('SELECT id, nama, diskon_persen FROM promos WHERE aktif = 1 OR id = ? ORDER BY nama');
$st->execute([(int)($q['promo_id'] ?? 0)]);
$promos = array_column($st->fetchAll(), null, 'id');

$st = $pdo->prepare('SELECT j.id, j.nama, j.biaya_jasa FROM jenis_pekerjaan j
                      WHERE j.aktif = 1 OR j.id IN (SELECT jenis_pekerjaan_id FROM queue_jenis_pekerjaan WHERE queue_id = ?) ORDER BY j.id');
$st->execute([$id]);
$jenisList = array_column($st->fetchAll(), null, 'id');

$st = $pdo->prepare('SELECT id, kode, nama, keterangan, harga, satuan, stok FROM spareparts
                      WHERE aktif = 1 OR id IN (SELECT sparepart_id FROM queue_spareparts WHERE queue_id = ? AND sparepart_id IS NOT NULL) ORDER BY nama');
$st->execute([$id]);
$parts = array_column($st->fetchAll(), null, 'id');

$st = $pdo->prepare('SELECT * FROM customers WHERE plat_nomor = ?'); $st->execute([$q['plat_nomor']]);
$c = $st->fetch() ?: [];

$st = $pdo->prepare('SELECT jenis_pekerjaan_id, biaya_jasa FROM queue_jenis_pekerjaan WHERE queue_id = ?'); $st->execute([$id]);
$savedJenis = []; foreach ($st->fetchAll() as $r) $savedJenis[(int)$r['jenis_pekerjaan_id']] = (int)$r['biaya_jasa'];

$st = $pdo->prepare("SELECT sparepart_id, qty FROM queue_spareparts WHERE queue_id = ? AND sparepart_id IS NOT NULL AND source = 'pkb' AND line_status = 'aktif'");
$st->execute([$id]);
$savedQty = []; foreach ($st->fetchAll() as $r) $savedQty[(int)$r['sparepart_id']] = (int)$r['qty'];

$v = [
  'tipe_motor' => $c['tipe_motor'] ?? '', 'tahun_motor' => $c['tahun_motor'] ?? '', 'nosin' => $c['nosin'] ?? '', 'no_rangka' => $c['no_rangka'] ?? '',
  'km' => (string)$q['km'], 'bensin' => (string)($q['bensin'] ?? 50),
  'pemilik_nama' => $c['nama'] ?? $q['nama'], 'pembawa_nama' => $q['nama'], 'no_hp' => $c['no_hp'] ?? '', 'pembawa_hubungan' => $q['pembawa_hubungan'] ?? '',
  'alamat' => $c['alamat'] ?? '', 'kecamatan' => $c['kecamatan'] ?? '', 'kota' => $c['kota'] ?? '', 'email' => $c['email'] ?? '', 'agama' => $c['agama'] ?? '',
  'pembawa_status' => $q['pembawa_status'] ?? 'Pemilik',
  'nama_pembayar' => $c['nama_konsumen'] ?? '', 'no_npwp' => $c['no_npwp'] ?? '', 'nama_npwp' => $c['nama_npwp'] ?? '',
  'keluhan' => $q['keluhan'] ?? '', 'analisa_sa' => $q['analisa_sa'] ?? '', 'promo_id' => (string)($q['promo_id'] ?? ''),
  'jenis' => array_keys($savedJenis), 'qty' => $savedQty,
];
$errors = [];

// ================= Simpan =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $s = fn(string $k): string => trim((string)($_POST[$k] ?? ''));
    foreach (['tipe_motor','tahun_motor','nosin','no_rangka','km','bensin','pemilik_nama','pembawa_nama','no_hp','pembawa_hubungan','alamat','kecamatan','kota',
              'email','agama','pembawa_status','nama_pembayar','no_npwp','nama_npwp','keluhan','analisa_sa','promo_id'] as $k) $v[$k] = $s($k);
    $v['nosin']     = preg_replace('/\s/', '', strtoupper($v['nosin']));
    $v['no_rangka'] = preg_replace('/\s/', '', strtoupper($v['no_rangka']));
    $v['no_hp']     = preg_replace('/[\s\-().]/', '', $v['no_hp']);
    $v['jenis'] = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['jenis'] ?? [])), fn($j) => isset($jenisList[$j]))));
    $v['qty'] = [];
    foreach ((array)($_POST['qty'] ?? []) as $pid => $qty) {
        $pid = (int)$pid; if (!isset($parts[$pid])) continue;
        $n = filter_var($qty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 99]]);
        if ($n === false) { $errors['qty'] = 'Jumlah sparepart harus angka 0–99.'; continue; }
        if ($n > 0) $v['qty'][$pid] = $n;
    }

    foreach (['tipe_motor' => 100, 'pemilik_nama' => 100, 'pembawa_nama' => 100, 'alamat' => 255, 'kecamatan' => 100, 'kota' => 100] as $k => $max) {
        if ($v[$k] === '') $errors[$k] = 'Wajib diisi';
        elseif (text_len($v[$k]) > $max) $errors[$k] = "Maksimal $max karakter.";
    }
    if ($v['tahun_motor'] === '' || !ctype_digit($v['tahun_motor']) || (int)$v['tahun_motor'] < 1980 || (int)$v['tahun_motor'] > (int)date('Y') + 1) $errors['tahun_motor'] = 'Tahun tidak valid.';
    foreach (['nosin' => 'Nomor mesin', 'no_rangka' => 'Nomor rangka'] as $k => $lbl) {
        if (!preg_match('/^[A-Z0-9\-]{5,30}$/', $v[$k])) $errors[$k] = "$lbl wajib diisi (5–30 huruf/angka).";
    }
    if (!ctype_digit($v['km']) || (int)$v['km'] < 1000 || (int)$v['km'] > 999999) $errors['km'] = 'Minimum 1.000 km, maksimum 999.999 km.';
    $bensin = filter_var($v['bensin'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    if ($bensin === false) { $errors['bensin'] = 'Kondisi bensin 0–100%.'; $bensin = 50; }
    if (!preg_match('/^\+?[0-9]{8,15}$/', $v['no_hp'])) $errors['no_hp'] = 'Nomor telepon/WhatsApp tidak valid.';
    if ($v['email'] !== '' && (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || text_len($v['email']) > 150)) $errors['email'] = 'Format email tidak valid.';
    if ($v['agama'] !== '' && !in_array($v['agama'], AGAMA_LIST, true)) $errors['agama'] = 'Pilihan tidak valid.';
    if (!in_array($v['pembawa_status'], PEMBAWA_STATUS, true)) $errors['pembawa_status'] = 'Pilih status pembawa motor.';
    if (text_len($v['pembawa_hubungan']) > 100) $errors['pembawa_hubungan'] = 'Maksimal 100 karakter.';
    if (text_len($v['nama_pembayar']) > 100) $errors['nama_pembayar'] = 'Maksimal 100 karakter.';
    if (text_len($v['no_npwp']) > 30) $errors['no_npwp'] = 'Maksimal 30 karakter.';
    if (text_len($v['nama_npwp']) > 100) $errors['nama_npwp'] = 'Maksimal 100 karakter.';
    if ($v['keluhan'] === '') $errors['keluhan'] = 'Keluhan customer wajib diisi.';
    elseif (text_len($v['keluhan']) > 1000) $errors['keluhan'] = 'Maksimal 1000 karakter.';
    if (text_len($v['analisa_sa']) > 2000) $errors['analisa_sa'] = 'Maksimal 2000 karakter.';
    if (!$v['jenis']) $errors['jenis'] = 'Pilih minimal 1 jenis servis.';
    $promoId = null; $namaPromo = null;
    if ($v['promo_id'] !== '') {
        if (ctype_digit($v['promo_id']) && isset($promos[(int)$v['promo_id']])) { $promoId = (int)$v['promo_id']; $namaPromo = $promos[$promoId]['nama']; }
        else $errors['promo_id'] = 'Promo tidak valid.';
    }

    if (!$errors) {
        $nn = fn(string $x) => $x === '' ? null : $x;
        $cust = ['plat_nomor' => $q['plat_nomor'], 'nama' => $v['pemilik_nama'], 'no_hp' => $v['no_hp'], 'alamat' => $v['alamat'], 'kecamatan' => $v['kecamatan'],
                 'kota' => $v['kota'], 'email' => $nn($v['email']), 'agama' => $nn($v['agama']), 'tipe_motor' => $v['tipe_motor'], 'tahun_motor' => (int)$v['tahun_motor'],
                 'nosin' => $v['nosin'], 'no_rangka' => $v['no_rangka'], 'nama_konsumen' => $nn($v['nama_pembayar']), 'no_npwp' => $nn($v['no_npwp']), 'nama_npwp' => $nn($v['nama_npwp'])];
        $cols = array_keys($cust);
        $custSql = 'INSERT INTO customers (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ') ON DUPLICATE KEY UPDATE '
                 . implode(',', array_map(fn($k) => "$k = VALUES($k)", array_values(array_diff($cols, ['plat_nomor']))));
        try {
            $pdo->beginTransaction();
            $lk = $pdo->prepare('SELECT status FROM service_queue WHERE id = ? FOR UPDATE');
            $lk->execute([$id]);
            $cur = $lk->fetchColumn();
            if ($cur === false || !in_array($cur, PKB_EDITABLE, true)) throw new RuntimeException('Status antrian ini sudah berubah dan tidak bisa diubah lagi.');
            if (!$isEdit && $cur !== 'waiting') throw new RuntimeException('Antrian ini sudah diproses oleh Service Advisor lain.');
            if ($isEdit && $cur === 'waiting') throw new RuntimeException('Status antrian berubah, silakan muat ulang halaman.');

            $pdo->prepare($custSql)->execute(array_values($cust));
            $lcr = lcr_check($pdo, $v['no_rangka']);

            $sets = 'km = ?, bensin = ?, keluhan = ?, analisa_sa = ?, promo_id = ?, nama_promo = ?, nama = ?, pembawa_hubungan = ?, pembawa_status = ?, lcr_status = ?, lcr_checked_at = NOW()';
            $params = [(int)$v['km'], $bensin, $v['keluhan'], $nn($v['analisa_sa']), $promoId, $namaPromo, $v['pembawa_nama'], $nn($v['pembawa_hubungan']), $v['pembawa_status'], $lcr['status']];
            if (!$isEdit) { $sets .= ", status = 'mechanic_in_progress', processed_at = NOW(), sa_user_id = ?"; $params[] = $uid; }
            $params[] = $id;
            $pdo->prepare("UPDATE service_queue SET $sets WHERE id = ?")->execute($params);

            // jenis servis: harga jasa lama dipertahankan, yang baru memakai harga master saat ini
            $pdo->prepare('DELETE FROM queue_jenis_pekerjaan WHERE queue_id = ?')->execute([$id]);
            $ij = $pdo->prepare('INSERT INTO queue_jenis_pekerjaan (queue_id, jenis_pekerjaan_id, biaya_jasa) VALUES (?, ?, ?)');
            foreach ($v['jenis'] as $jid) $ij->execute([$id, $jid, $savedJenis[$jid] ?? (int)$jenisList[$jid]['biaya_jasa']]);

            // sparepart dari SA: status "diserahkan/diterima" milik Partmen & mekanik tidak ikut terhapus
            $ex = $pdo->prepare("SELECT id, sparepart_id FROM queue_spareparts WHERE queue_id = ? AND source = 'pkb'");
            $ex->execute([$id]);
            $existing = []; foreach ($ex->fetchAll() as $r) $existing[(int)$r['sparepart_id']] = (int)$r['id'];
            $updP = $pdo->prepare('UPDATE queue_spareparts SET nama = ?, harga = ?, qty = ?, qty_received = LEAST(qty_received, ?), qty_issued = LEAST(qty_issued, ?) WHERE id = ?');
            $insP = $pdo->prepare('INSERT INTO queue_spareparts (queue_id, sparepart_id, nama, harga, qty) VALUES (?, ?, ?, ?, ?)');
            foreach ($v['qty'] as $pid => $n) {
                if (isset($existing[$pid])) { $updP->execute([$parts[$pid]['nama'], (int)$parts[$pid]['harga'], $n, $n, $n, $existing[$pid]]); unset($existing[$pid]); }
                else $insP->execute([$id, $pid, $parts[$pid]['nama'], (int)$parts[$pid]['harga'], $n]);
            }
            foreach ($existing as $lineId) $pdo->prepare('DELETE FROM queue_spareparts WHERE id = ?')->execute([$lineId]);

            if (!$isEdit || $cur === 'mechanic_in_progress') { sync_job_tasks($pdo, $id); sync_pkb_handover($pdo, $id, $uid); }
            $pdo->commit();
            flash('success', "PKB $code (" . format_plat($q['plat_nomor']) . ') ' . ($isEdit ? 'berhasil diperbarui.' : 'berhasil disimpan dan dikirim ke mekanik.'));
            redirect($isEdit ? 'sa/done.php' : 'sa/queue.php');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors['_'] = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors['_'] = 'Gagal menyimpan data.' . (APP_DEBUG ? ' ' . $ex->getMessage() : '');
        }
    }
}

// ================= Tampilan =================
$jasaNow = []; foreach ($v['jenis'] as $jid) $jasaNow[] = ['Biaya jasa — ' . $jenisList[$jid]['nama'], $savedJenis[$jid] ?? (int)$jenisList[$jid]['biaya_jasa']];
$partsNow = []; foreach ($v['qty'] as $pid => $n) $partsNow[] = [$parts[$pid]['nama'], $n, (int)$parts[$pid]['harga']];
$pctNow = isset($promos[(int)$v['promo_id']]) ? (float)$promos[(int)$v['promo_id']]['diskon_persen'] : 0.0;
$est = build_estimate($jasaNow, $partsNow, $pctNow);
$jsData = ['jasa' => [], 'parts' => [], 'promos' => []];
foreach ($jenisList as $jid => $j) $jsData['jasa'][$jid] = ['nama' => $j['nama'], 'biaya' => $savedJenis[$jid] ?? (int)$j['biaya_jasa']];
foreach ($parts as $pid => $p) $jsData['parts'][$pid] = ['nama' => $p['nama'], 'harga' => (int)$p['harga'], 'satuan' => $p['satuan'], 'ket' => (string)$p['keterangan']];
foreach ($promos as $pid => $p) $jsData['promos'][$pid] = (float)$p['diskon_persen'];

$promoOpts = [];
foreach ($promos as $p) $promoOpts[$p['id']] = $p['nama'] . ((float)$p['diskon_persen'] > 0 ? ' (' . rtrim(rtrim(number_format((float)$p['diskon_persen'], 2, '.', ''), '0'), '.') . '%)' : '');
$hasErrors = count(array_diff_key($errors, ['_' => 1])) > 0;
$st = $pdo->prepare('SELECT tipe_motor FROM customers WHERE plat_nomor = ?'); $st->execute([$q['plat_nomor']]);

$pageTitle = ($isEdit ? 'Edit PKB ' : 'Buat PKB ') . $code;
require __DIR__ . '/../includes/header.php';
page_top('Kembali ke Daftar Antrian', $backTo);
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
  <div><h1 class="page-title mb-1"><?= $isEdit ? 'Edit PKB' : 'Buat PKB' ?></h1>
    <p class="page-sub mb-1"><?= $isEdit ? 'Perbarui data PKB yang sudah disimpan. Tinjau perubahan sebelum menyimpan.' : 'Lengkapi data PKB, lalu simpan agar pekerjaan diteruskan ke mekanik.' ?></p>
    <div class="small text-secondary"><b class="text-primary">*</b> Wajib diisi. <?= $isEdit ? 'Perubahan hanya diterapkan setelah Anda memilih Simpan Perubahan.' : 'PKB baru dikirim ke mekanik setelah Anda memilih Simpan PKB.' ?></div></div>
  <span class="eyebrow-pill"><i class="bi bi-file-earmark-text"></i><?= $isEdit ? 'PKB tersimpan • Mode edit' : 'PKB baru • Belum disimpan' ?></span>
</div>

<?php if (!empty($errors['_'])): ?><div class="alert alert-danger mt-3"><i class="bi bi-exclamation-octagon me-1"></i><?= e($errors['_']) ?></div><?php endif; ?>
<?php if ($hasErrors): ?><div class="alert alert-warning mt-3"><i class="bi bi-exclamation-triangle-fill me-1"></i><strong>Data belum lengkap.</strong> Beberapa kolom wajib belum diisi atau tidak valid — lihat kolom bertanda merah.</div><?php endif; ?>

<form method="post" id="pkbForm" data-once novalidate class="mt-3">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
<div class="row g-3">
  <div class="col-12 col-xl-9">

    <section class="card p-3 p-md-4 mb-3" id="s1">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">01</span><div><h2 class="h5 fw-bold mb-0">Identitas Kendaraan</h2><div class="small text-secondary">Cocokkan identitas motor dengan STNK dan nomor pada kendaraan.</div></div></div>
      <div class="row g-3">
        <?php fld('tipe_motor', 'Tipe motor', $v, $errors, ['req' => 1, 'col' => 'col-12 col-md-4', 'attrs' => 'list="tipeMotorList" autocomplete="off"']); ?>
        <datalist id="tipeMotorList"><?php foreach (TIPE_MOTOR as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
        <div class="col-12 col-md-4"><label class="form-label">Nomor Polisi <span class="text-danger">*</span></label><input class="form-control" value="<?= e(format_plat($q['plat_nomor'])) ?>" readonly></div>
        <?php fld('tahun_motor', 'Tahun motor', $v, $errors, ['req' => 1, 'col' => 'col-12 col-md-4', 'attrs' => 'inputmode="numeric" maxlength="4"']);
              fld('nosin', 'Nomor mesin', $v, $errors, ['req' => 1, 'attrs' => 'style="text-transform:uppercase" autocomplete="off"', 'help' => 'Lihat nomor yang tertera pada blok mesin.']);
              fld('no_rangka', 'Nomor rangka kendaraan', $v, $errors, ['req' => 1, 'attrs' => 'style="text-transform:uppercase" autocomplete="off"', 'help' => 'Cocokkan dengan nomor rangka pada STNK.']); ?>
        <div class="col-12"><button type="button" class="btn btn-outline-primary btn-sm" id="lcrCheckBtn"><i class="bi bi-shield-check me-1"></i>Cek Nomor Rangka (LCR)</button><div id="lcrResult" class="mt-2" aria-live="polite"></div></div>
      </div>
    </section>

    <section class="card p-3 p-md-4 mb-3" id="s2">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">02</span><div><h2 class="h5 fw-bold mb-0">Kondisi fisik &amp; operasional</h2><div class="small text-secondary">Catat pembacaan indikator kendaraan saat diterima.</div></div></div>
      <div class="row g-3">
        <div class="col-12 col-md-6"><label class="form-label" for="f_km">Kilometer pada odometer <span class="text-danger">*</span></label>
          <div class="input-group"><input class="form-control <?= isset($errors['km']) ? 'is-invalid' : '' ?>" id="f_km" name="km" value="<?= e($v['km']) ?>" inputmode="numeric"><span class="input-group-text bg-white">km</span></div>
          <div class="form-text"><?= isset($errors['km']) ? '<span class="text-danger">' . e($errors['km']) . '</span>' : 'Minimum 1.000 km. Masukkan angka sesuai odometer motor.' ?></div></div>
        <div class="col-12 col-md-6"><label class="form-label" for="f_bensin">Kondisi bensin <span class="text-danger">*</span></label>
          <input type="range" class="form-range" id="f_bensin" name="bensin" min="0" max="100" step="5" value="<?= (int)$v['bensin'] ?>">
          <div class="d-flex justify-content-between small text-secondary"><span>0%</span><span>50%</span><span>100%</span></div>
          <div class="small fw-bold text-primary mt-1">Terpilih: <span id="bensinOut"><?= (int)$v['bensin'] ?>%</span> tangki</div><?php if (isset($errors['bensin'])): ?><div class="text-danger small"><?= e($errors['bensin']) ?></div><?php endif; ?></div>
      </div>
    </section>

    <section class="card p-3 p-md-4 mb-3" id="s3">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">03</span><div><h2 class="h5 fw-bold mb-0">Data Konsumen (Pemilik &amp; Pembawa)</h2><div class="small text-secondary">Bedakan pemilik sesuai STNK dan pembawa. Kontak aktif untuk konfirmasi tambahan parts dan motor selesai.</div></div></div>
      <div class="row g-3">
        <?php fld('pemilik_nama', 'Nama Pemilik (sesuai STNK)', $v, $errors, ['req' => 1]);
              fld('pembawa_nama', 'Nama Pembawa Motor', $v, $errors, ['req' => 1]);
              fld('no_hp', 'Nomor Telepon / WhatsApp Aktif', $v, $errors, ['req' => 1, 'type' => 'tel', 'attrs' => 'inputmode="tel"']);
              fld('pembawa_hubungan', 'Hubungan dengan Pemilik', $v, $errors, ['attrs' => 'placeholder="Isi jika pembawa bukan pemilik"', 'help' => 'Jika bukan pemilik: keluarga, kurir, rekan kerja, atau lainnya.']);
              fld('alamat', 'Alamat Domisili', $v, $errors, ['req' => 1, 'col' => 'col-12']);
              fld('kecamatan', 'Kecamatan', $v, $errors, ['req' => 1]);
              fld('kota', 'Kota / Kabupaten', $v, $errors, ['req' => 1]);
              fld('email', 'Alamat email (opsional)', $v, $errors, ['type' => 'email', 'col' => 'col-12', 'attrs' => 'placeholder="Masukkan alamat email"']);
              sel('agama', 'Agama (opsional)', array_combine(AGAMA_LIST, AGAMA_LIST), $v, $errors, ['placeholder' => 'Pilih agama (boleh dikosongkan)', 'help' => 'Diisi hanya jika pelanggan bersedia memberikan informasi.']); ?>
        <div class="col-12 col-md-6"><div class="form-label">Status pembawa motor <span class="text-danger">*</span></div>
          <div class="row g-2"><?php foreach (PEMBAWA_STATUS as $ps): ?><div class="col-4"><label class="radio-card"><input type="radio" name="pembawa_status" value="<?= e($ps) ?>" <?= $v['pembawa_status'] === $ps ? 'checked' : '' ?>><span><?= e($ps) ?></span></label></div><?php endforeach; ?></div>
          <?php if (isset($errors['pembawa_status'])): ?><div class="text-danger small"><?= e($errors['pembawa_status']) ?></div><?php endif; ?></div>
      </div>
    </section>

    <section class="card p-3 p-md-4 mb-3" id="s4">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">04</span><div><h2 class="h5 fw-bold mb-0">Data NPWP &amp; Pembayar</h2><div class="small text-secondary">Lengkapi identitas pembayar dan NPWP bila diperlukan untuk penagihan.</div></div></div>
      <div class="row g-3">
        <div class="col-12"><label class="form-label" for="f_nama_pembayar">Nama Pembayar</label>
          <div class="d-flex gap-2"><input class="form-control <?= isset($errors['nama_pembayar']) ? 'is-invalid' : '' ?>" id="f_nama_pembayar" name="nama_pembayar" value="<?= e($v['nama_pembayar']) ?>" placeholder="Masukkan nama orang / perusahaan pembayar">
          <button type="button" class="btn btn-light fw-semibold text-primary text-nowrap" data-copy-from="#f_pemilik_nama" data-copy-to="#f_nama_pembayar">Samakan dengan pemilik</button></div></div>
        <?php fld('no_npwp', 'Nomor NPWP (opsional)', $v, $errors, ['attrs' => 'placeholder="Masukkan nomor NPWP"']);
              fld('nama_npwp', 'Nama NPWP (opsional)', $v, $errors, ['attrs' => 'placeholder="Nama sesuai dokumen NPWP"']); ?>
      </div>
    </section>

    <section class="card p-3 p-md-4 mb-3" id="s5">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">05</span><div><h2 class="h5 fw-bold mb-0">Keluhan &amp; Permintaan servis</h2><div class="small text-secondary">Catat kebutuhan pelanggan dan saran SA sebagai dasar pekerjaan mekanik.</div></div></div>
      <div class="row g-3">
        <?php fld('keluhan', 'Keluhan customer', $v, $errors, ['req' => 1, 'type' => 'textarea', 'rows' => 3]);
              fld('analisa_sa', 'Saran Service Advisor (SA)', $v, $errors, ['type' => 'textarea', 'rows' => 3]); ?>
        <div class="col-12 col-md-6"><div class="form-label">Jenis servis <span class="text-danger">*</span></div>
          <div class="d-flex flex-wrap gap-2"><?php foreach ($jenisList as $j): ?>
            <input class="btn-check" type="checkbox" name="jenis[]" id="j<?= (int)$j['id'] ?>" value="<?= (int)$j['id'] ?>" <?= in_array((int)$j['id'], $v['jenis'], true) ? 'checked' : '' ?>>
            <label class="btn btn-outline-primary btn-sm rounded-pill" for="j<?= (int)$j['id'] ?>"><?= e($j['nama']) ?></label>
          <?php endforeach; ?></div>
          <?php if (isset($errors['jenis'])): ?><div class="text-danger small mt-1"><?= e($errors['jenis']) ?></div><?php endif; ?></div>
        <?php sel('promo_id', 'Jenis promo', $promoOpts, $v, $errors, ['placeholder' => 'Non Promo', 'help' => 'Pilihan default. Tidak ada potongan promo pada estimasi ini.']); ?>
        <div class="col-12"><div class="form-label">Sparepart yang diperlukan</div>
          <div id="partSummary" class="mb-2"></div>
          <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#partsModal" id="addPartsBtn">Tambahkan suku cadang</button>
          <?php if (isset($errors['qty'])): ?><div class="text-danger small mt-1"><?= e($errors['qty']) ?></div><?php endif; ?></div>
      </div>
    </section>

    <section class="card p-3 p-md-4 mb-3" id="s6">
      <div class="d-flex align-items-start gap-2 mb-3"><span class="sec-no">06</span><div><h2 class="h5 fw-bold mb-0">Estimasi biaya sementara</h2><div class="small text-secondary">Rincian awal berdasarkan permintaan servis<?= $pctNow > 0 ? ' dan promo terpilih' : ', tanpa promo' ?>.</div></div></div>
      <?php render_estimate_table($est); ?>
      <p class="small text-secondary mt-3 mb-0">Ini bukan tagihan akhir. Biaya dapat berubah setelah pemeriksaan. Setiap tambahan pekerjaan atau suku cadang harus dikonfirmasi kepada pelanggan terlebih dahulu.</p>
    </section>

    <div class="action-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div><div class="fw-semibold"><?= $isEdit ? 'Tinjau perubahan PKB' : 'Tinjau PKB sebelum disimpan' ?></div><div class="small text-secondary"><?= $isEdit ? "Perubahan akan memperbarui PKB untuk antrian $code." : "PKB akan dibuat untuk antrian $code dan dikirim ke mekanik." ?></div></div>
      <div class="d-flex gap-2"><a class="btn btn-outline-secondary fw-semibold" href="<?= url($backTo) ?>"><?= $isEdit ? 'Batal Edit' : 'Batal' ?></a>
        <button type="submit" class="btn btn-primary fw-semibold px-4"><i class="bi bi-check2 me-1"></i><?= $isEdit ? 'Simpan Perubahan' : 'Simpan PKB' ?></button></div>
    </div>
  </div>

  <div class="col-12 col-xl-3">
    <div class="pkb-side">
      <div class="unit-card mb-3">
        <div class="d-flex justify-content-between align-items-center small fw-semibold mb-2"><span>PKB dipilih</span><i class="bi bi-list-ul"></i></div>
        <div class="d-flex justify-content-between align-items-center border-bottom border-light border-opacity-25 pb-2 mb-2"><span class="display-6 fw-bold"><?= e($code) ?></span><span class="badge rounded-pill bg-light text-primary"><?= $isEdit ? 'Tersimpan' : 'Baru' ?></span></div>
        <div class="fw-bold fs-5"><?= e(format_plat($q['plat_nomor'])) ?></div><div class="small opacity-75"><?= e($v['tipe_motor'] ?: '-') ?></div>
        <div class="small opacity-75 mt-2">Pelanggan</div><div class="fw-semibold"><?= e($v['pemilik_nama']) ?></div>
        <div class="small opacity-75">Terdaftar pukul <?= e(date('H:i', strtotime($q['created_at']))) ?></div>
        <div class="small opacity-75 mt-2"><?= e(pkb_no($q)) ?> • <?= $isEdit ? 'Data tersimpan' : 'Belum disimpan' ?></div>
      </div>
      <div class="card p-3">
        <div class="fw-bold mb-2">Isi formulir PKB</div>
        <?php foreach (['s1' => 'Identitas kendaraan', 's2' => 'Kondisi kendaraan', 's3' => 'Data konsumen', 's4' => 'NPWP & pembayar', 's5' => 'Permintaan servis', 's6' => 'Estimasi biaya'] as $anchor => $lbl): ?>
          <a class="side-step" href="#<?= $anchor ?>"><span class="sec-no"><?= e(sprintf('%02d', (int)substr($anchor, 1))) ?></span><?= e($lbl) ?></a>
        <?php endforeach; ?>
        <hr class="my-2"><div class="small text-secondary">Pastikan perubahan pekerjaan, parts, dan biaya dikonfirmasi kepada pelanggan.</div>
      </div>
    </div>
  </div>
</div>

<!-- Pilih sparepart -->
<div class="modal fade" id="partsModal" tabindex="-1" aria-labelledby="partsTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title fs-6 fw-bold" id="partsTitle">Pilih suku cadang</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
    <div class="modal-body">
      <?php if (!$parts): ?><p class="text-secondary mb-0">Belum ada data sparepart. Partmen dapat menambahkannya di Kelola Sparepart.</p><?php else: ?>
      <div class="input-group mb-2"><span class="input-group-text bg-white"><i class="bi bi-search"></i></span><input type="search" class="form-control" id="partSearch" placeholder="Cari sparepart..." autocomplete="off"></div>
      <div class="list-group">
      <?php foreach ($parts as $p): $qty = $v['qty'][(int)$p['id']] ?? 0; ?>
        <div class="list-group-item d-flex align-items-center gap-2 part-row" data-name="<?= e(strtolower($p['nama'] . ' ' . $p['kode'])) ?>" data-id="<?= (int)$p['id'] ?>" data-stok="<?= (int)$p['stok'] ?>">
          <div class="flex-grow-1"><div class="fw-semibold"><?= e($p['nama']) ?></div>
            <div class="small text-secondary"><?= e(rp($p['harga'])) ?> · <?= (int)$p['stok'] > 0 ? 'Stok ' . (int)$p['stok'] . ' ' . e($p['satuan']) : '<span class="text-danger">Stok habis</span>' ?></div></div>
          <div class="input-group input-group-sm part-qty">
            <button type="button" class="btn btn-outline-secondary" data-step="-1" aria-label="Kurangi"><i class="bi bi-dash"></i></button>
            <input type="number" class="form-control text-center" name="qty[<?= (int)$p['id'] ?>]" value="<?= (int)$qty ?>" min="0" max="99" inputmode="numeric" aria-label="Jumlah <?= e($p['nama']) ?>">
            <button type="button" class="btn btn-outline-secondary" data-step="1" aria-label="Tambah"><i class="bi bi-plus"></i></button>
          </div>
        </div>
      <?php endforeach; ?></div><?php endif; ?>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-primary fw-semibold" data-bs-dismiss="modal">Selesai</button></div>
  </div></div>
</div>
</form>

<form method="post" class="danger-zone mt-4" data-once>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <h2 class="h5 fw-bold text-danger">Batalkan atau hapus PKB</h2>
  <p class="mb-3">Gunakan tindakan ini hanya jika PKB tidak dilanjutkan atau dibuat secara keliru.</p>
  <label class="form-label fw-semibold small" for="alasan">Alasan pembatalan / penghapusan</label>
  <input class="form-control mb-3" id="alasan" name="alasan" maxlength="255" placeholder="Jelaskan alasan sebelum membatalkan atau menghapus PKB">
  <div class="d-flex flex-wrap gap-2 mb-3">
    <?php if (in_array($q['status'], PKB_CANCELABLE, true)): ?>
      <button name="action" value="cancel" class="btn btn-outline-danger btn-sm fw-semibold" data-confirm-click="Batalkan PKB <?= e($code) ?> (<?= e(format_plat($q['plat_nomor'])) ?>)? Catatan tetap tersimpan.">Batalkan PKB</button>
    <?php endif; ?>
    <button name="action" value="delete" class="btn btn-outline-danger btn-sm fw-semibold" data-confirm-click="HAPUS PERMANEN PKB <?= e($code) ?> (<?= e(format_plat($q['plat_nomor'])) ?>)? Tindakan ini tidak bisa dibatalkan.">Hapus PKB</button>
  </div>
  <div class="small text-secondary">Batalkan PKB: hentikan proses dan pertahankan catatan. Hapus PKB: hapus catatan yang dibuat keliru secara permanen (hanya bila belum dikerjakan dan sparepart belum diserahkan). Kedua tindakan memerlukan konfirmasi; perubahan belum diterapkan.</div>
</form>
<script>window.PKB = <?= json_encode($jsData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
