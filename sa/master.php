<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/form.php';
require_role('sa');

$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $kind = $_POST['kind'] ?? ''; $rid = (int)($_POST['id'] ?? 0);
    $nama = trim((string)($_POST['nama'] ?? ''));
    $aktif = isset($_POST['aktif']) ? 1 : 0;
    try {
        if ($nama === '' || text_len($nama) > 100) throw new RuntimeException('Nama wajib diisi (maks. 100 karakter).');
        if ($kind === 'promo') {
            $pct = str_replace(',', '.', trim((string)($_POST['diskon_persen'] ?? '')));
            if (!is_numeric($pct) || (float)$pct < 0 || (float)$pct > 100) throw new RuntimeException('Diskon harus angka 0–100.');
            if ($rid) $pdo->prepare('UPDATE promos SET nama = ?, diskon_persen = ?, aktif = ? WHERE id = ?')->execute([$nama, round((float)$pct, 2), $aktif, $rid]);
            else $pdo->prepare('INSERT INTO promos (nama, diskon_persen, aktif) VALUES (?, ?, 1)')->execute([$nama, round((float)$pct, 2)]);
        } elseif ($kind === 'jenis') {
            $fee = trim((string)($_POST['biaya_jasa'] ?? ''));
            if (!ctype_digit($fee) || (int)$fee > 99999999) throw new RuntimeException('Biaya jasa harus angka rupiah (0–99.999.999).');
            if ($rid) $pdo->prepare('UPDATE jenis_pekerjaan SET nama = ?, biaya_jasa = ?, aktif = ? WHERE id = ?')->execute([$nama, (int)$fee, $aktif, $rid]);
            else $pdo->prepare('INSERT INTO jenis_pekerjaan (nama, biaya_jasa, aktif) VALUES (?, ?, 1)')->execute([$nama, (int)$fee]);
        } else throw new RuntimeException('Aksi tidak dikenal.');
        flash('success', 'Tersimpan. Perubahan harga berlaku untuk PKB baru; PKB yang sudah dibuat tetap memakai harga saat PKB dibuat.');
    } catch (RuntimeException $ex) { flash('danger', $ex->getMessage());
    } catch (PDOException $ex) { flash('danger', $ex->getCode() === '23000' ? 'Nama tersebut sudah dipakai.' : 'Gagal menyimpan.'); }
    redirect('sa/master.php');
}
$promos = $pdo->query('SELECT * FROM promos ORDER BY aktif DESC, nama')->fetchAll();
$jenis  = $pdo->query('SELECT * FROM jenis_pekerjaan ORDER BY aktif DESC, id')->fetchAll();

$pageTitle = 'Promo & Biaya Jasa';
require __DIR__ . '/../includes/header.php';
page_top('Kembali ke beranda', 'home.php');
?>
<h1 class="page-title mb-1">Promo &amp; Biaya Jasa</h1>
<p class="page-sub">Atur biaya jasa per jenis servis dan promo yang bisa dipilih di PKB. Perubahan berlaku untuk PKB baru.</p>
<div class="row g-3">
  <div class="col-12 col-xl-6"><div class="card p-3 p-md-4">
    <h2 class="h5 fw-bold mb-3">Biaya jasa per jenis servis</h2>
    <?php foreach ($jenis as $j): ?>
      <form method="post" class="row g-2 align-items-center mb-2" data-once><?= csrf_field() ?><input type="hidden" name="kind" value="jenis"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
        <div class="col-12 col-sm-5"><input class="form-control form-control-sm" name="nama" value="<?= e($j['nama']) ?>" maxlength="100" aria-label="Nama jenis servis"></div>
        <div class="col-6 col-sm-3"><div class="input-group input-group-sm"><span class="input-group-text">Rp</span><input class="form-control" name="biaya_jasa" value="<?= (int)$j['biaya_jasa'] ?>" inputmode="numeric" aria-label="Biaya jasa"></div></div>
        <div class="col-3 col-sm-2"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="aktif" <?= $j['aktif'] ? 'checked' : '' ?> aria-label="Aktif"></div></div>
        <div class="col-3 col-sm-2"><button class="btn btn-sm btn-outline-primary w-100">Simpan</button></div>
      </form>
    <?php endforeach; ?>
    <hr><div class="small fw-bold mb-2">Tambah jenis servis</div>
    <form method="post" class="row g-2" data-once><?= csrf_field() ?><input type="hidden" name="kind" value="jenis">
      <div class="col-7"><input class="form-control form-control-sm" name="nama" placeholder="Nama jenis servis" maxlength="100"></div>
      <div class="col-5"><div class="input-group input-group-sm"><span class="input-group-text">Rp</span><input class="form-control" name="biaya_jasa" value="0" inputmode="numeric"></div></div>
      <div class="col-12"><button class="btn btn-sm btn-primary">Tambah</button></div></form>
  </div></div>
  <div class="col-12 col-xl-6"><div class="card p-3 p-md-4">
    <h2 class="h5 fw-bold mb-3">Promo</h2>
    <?php foreach ($promos as $p): ?>
      <form method="post" class="row g-2 align-items-center mb-2" data-once><?= csrf_field() ?><input type="hidden" name="kind" value="promo"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <div class="col-12 col-sm-5"><input class="form-control form-control-sm" name="nama" value="<?= e($p['nama']) ?>" maxlength="100" aria-label="Nama promo"></div>
        <div class="col-6 col-sm-3"><div class="input-group input-group-sm"><input class="form-control" name="diskon_persen" value="<?= e(rtrim(rtrim(number_format((float)$p['diskon_persen'], 2, '.', ''), '0'), '.')) ?>" inputmode="decimal" aria-label="Diskon persen"><span class="input-group-text">%</span></div></div>
        <div class="col-3 col-sm-2"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="aktif" <?= $p['aktif'] ? 'checked' : '' ?> aria-label="Aktif"></div></div>
        <div class="col-3 col-sm-2"><button class="btn btn-sm btn-outline-primary w-100">Simpan</button></div>
      </form>
    <?php endforeach; ?>
    <hr><div class="small fw-bold mb-2">Tambah promo</div>
    <form method="post" class="row g-2" data-once><?= csrf_field() ?><input type="hidden" name="kind" value="promo">
      <div class="col-7"><input class="form-control form-control-sm" name="nama" placeholder="Nama promo" maxlength="100"></div>
      <div class="col-5"><div class="input-group input-group-sm"><input class="form-control" name="diskon_persen" value="0" inputmode="decimal"><span class="input-group-text">%</span></div></div>
      <div class="col-12"><button class="btn btn-sm btn-primary">Tambah</button></div></form>
  </div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
