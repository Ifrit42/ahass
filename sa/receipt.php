<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/estimate.php';
require_once __DIR__ . '/../includes/partmen.php';
require_role('sa');

$pdo = db();
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT s.*, u.full_name AS kasir, c.nama AS pemilik, c.nama_konsumen, c.tipe_motor FROM service_queue s
                      LEFT JOIN users u ON u.id = s.billing_user_id LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
                     WHERE s.id = ? AND s.status = 'billing_done'");
$st->execute([$id]);
$q = $st->fetch();
if (!$q) { flash('warning', 'Struk hanya tersedia setelah billing dibuat.'); redirect('sa/done.php'); }

$est = pkb_estimate($pdo, $id);
$est['diskon'] = (int)$q['diskon_amount']; $est['diskon_persen'] = (float)$q['diskon_persen']; $est['total'] = (int)$q['grand_total'];
$est['subtotal'] = (int)$q['biaya_jasa'] + (int)$q['subtotal_sparepart'];
$print = isset($_GET['print']);
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Struk <?= e(pkb_no($q)) ?></title>
<style>
  @font-face { font-family: 'Manrope'; font-weight: 400 800; src: url('<?= url('assets/vendor/manrope/manrope-latin-600-normal.woff2') ?>') format('woff2'); }
  body { font-family: 'Manrope', Arial, sans-serif; background: #eef2f7; margin: 0; padding: 1rem; color: #111; font-size: 13px; }
  .slip { width: 80mm; max-width: 100%; margin: 0 auto; background: #fff; padding: 6mm 5mm; box-shadow: 0 2px 10px rgba(0,0,0,.12); }
  h1 { font-size: 16px; text-align: center; margin: 0; } .c { text-align: center; } .muted { color: #555; font-size: 11px; }
  table { width: 100%; border-collapse: collapse; } td { padding: 2px 0; vertical-align: top; } td.r { text-align: right; white-space: nowrap; }
  hr { border: 0; border-top: 1px dashed #777; margin: 6px 0; } .tot td { font-weight: 800; font-size: 15px; }
  .bar { text-align: center; margin: 0 0 .8rem; } .bar button, .bar a { font: inherit; padding: .45rem 1rem; margin: 0 .2rem; border: 1px solid #005b9f; background: #005b9f; color: #fff; border-radius: 6px; cursor: pointer; text-decoration: none; }
  .bar a { background: #fff; color: #005b9f; }
  @media print { body { background: #fff; padding: 0; } .slip { box-shadow: none; width: 100%; padding: 0; } .bar { display: none; } @page { margin: 4mm; } }
</style></head>
<body<?= $print ? ' onload="setTimeout(function(){window.print()},300)"' : '' ?>>
<div class="bar"><button type="button" onclick="window.print()">Cetak</button><a href="<?= url('sa/done.php') ?>">Tutup</a></div>
<div class="slip">
  <h1><?= e(brand_name()) ?></h1>
  <div class="c muted"><?= e(workshop_name()) ?></div>
  <hr>
  <table><tr><td>No. PKB</td><td class="r"><?= e(pkb_no($q)) ?></td></tr>
    <tr><td>Antrian</td><td class="r"><?= e(queue_code($q['queue_number'])) ?></td></tr>
    <tr><td>Tanggal</td><td class="r"><?= e(date('d/m/Y H:i', strtotime($q['billing_at']))) ?></td></tr>
    <tr><td>Kasir</td><td class="r"><?= e($q['kasir'] ?? '-') ?></td></tr>
    <tr><td>Pelanggan</td><td class="r"><?= e($q['nama_konsumen'] ?: ($q['pemilik'] ?? $q['nama'])) ?></td></tr>
    <tr><td>Kendaraan</td><td class="r"><?= e(format_plat($q['plat_nomor'])) ?><br><?= e($q['tipe_motor'] ?? '') ?></td></tr>
    <tr><td>Odometer</td><td class="r"><?= number_format((int)$q['km'], 0, ',', '.') ?> km</td></tr></table>
  <hr>
  <table>
  <?php foreach ($est['lines'] as [$kat, $uraian, $qty, $total]): ?>
    <tr><td colspan="2"><?= e($uraian) ?></td></tr>
    <tr><td class="muted"><?= $kat === 'Suku cadang' ? (int)$qty . ' x ' . e(rp($total / max(1, $qty))) : e($kat) ?></td><td class="r"><?= e(rp($total)) ?></td></tr>
  <?php endforeach; ?>
  </table>
  <hr>
  <table><tr><td>Subtotal</td><td class="r"><?= e(rp($est['subtotal'])) ?></td></tr>
    <?php if ($est['diskon'] > 0): ?><tr><td>Promo<?= $q['nama_promo'] ? ' (' . e($q['nama_promo']) . ')' : '' ?></td><td class="r">-<?= e(rp($est['diskon'])) ?></td></tr><?php endif; ?>
    <tr class="tot"><td>TOTAL</td><td class="r"><?= e(rp($est['total'])) ?></td></tr></table>
  <hr>
  <div class="c muted">Terima kasih telah mempercayakan motor Anda kepada kami.<br>Simpan struk ini sebagai catatan servis.</div>
</div>
</body></html>
