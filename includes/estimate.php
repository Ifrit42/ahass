<?php
/** Estimasi / rincian biaya: jasa + suku cadang - promo. Dipakai form PKB, Billing, dan struk. */

/** $jasa: [[uraian, biaya]]  $parts: [[uraian, qty, harga]] */
function build_estimate(array $jasa, array $parts, float $diskonPct = 0.0): array
{
    $lines = []; $sJasa = 0; $sParts = 0;
    foreach ($jasa as [$u, $b]) { $lines[] = ['Jasa', $u, 1, (int)$b]; $sJasa += (int)$b; }
    foreach ($parts as [$u, $q, $h]) { $t = (int)$q * (int)$h; $lines[] = ['Suku cadang', $u, (int)$q, $t]; $sParts += $t; }
    $sub  = $sJasa + $sParts;
    $disc = (int)round($sub * $diskonPct / 100);
    return ['lines' => $lines, 'jasa' => $sJasa, 'parts' => $sParts, 'subtotal' => $sub, 'diskon_persen' => $diskonPct, 'diskon' => $disc, 'total' => $sub - $disc];
}

/** Dari data PKB yang sudah tersimpan. */
function pkb_estimate(PDO $pdo, int $queueId): array
{
    $st = $pdo->prepare('SELECT j.nama, qj.biaya_jasa FROM queue_jenis_pekerjaan qj JOIN jenis_pekerjaan j ON j.id = qj.jenis_pekerjaan_id WHERE qj.queue_id = ? ORDER BY j.id');
    $st->execute([$queueId]);
    $jasa = array_map(fn($r) => ['Biaya jasa — ' . $r['nama'], (int)$r['biaya_jasa']], $st->fetchAll());

    $st = $pdo->prepare("SELECT title, biaya_jasa FROM job_additions WHERE queue_id = ? AND type = 'pekerjaan' AND status = 'disetujui' ORDER BY id");
    $st->execute([$queueId]);
    foreach ($st->fetchAll() as $r) $jasa[] = ['Jasa tambahan — ' . $r['title'], (int)$r['biaya_jasa']];

    $st = $pdo->prepare("SELECT nama, qty, harga FROM queue_spareparts WHERE queue_id = ? AND line_status = 'aktif' ORDER BY id");
    $st->execute([$queueId]);
    $parts = array_map(fn($r) => [$r['nama'], (int)$r['qty'], (int)$r['harga']], $st->fetchAll());

    $st = $pdo->prepare('SELECT p.nama, p.diskon_persen FROM service_queue s LEFT JOIN promos p ON p.id = s.promo_id WHERE s.id = ?');
    $st->execute([$queueId]);
    $promo = $st->fetch() ?: [];
    $est = build_estimate($jasa, $parts, (float)($promo['diskon_persen'] ?? 0));
    $est['promo_nama'] = $promo['nama'] ?? null;
    return $est;
}

function render_estimate_table(array $est, string $id = 'estTable'): void
{
    ?>
    <div class="table-responsive">
      <table class="table est-table align-middle mb-0" id="<?= e($id) ?>">
        <thead><tr><th>KATEGORI</th><th>URAIAN</th><th class="text-end">JUMLAH</th><th class="text-end">ESTIMASI BIAYA</th></tr></thead>
        <tbody>
        <?php foreach ($est['lines'] as [$kat, $uraian, $qty, $biaya]): ?>
          <tr><td class="fw-semibold"><?= e($kat) ?></td><td><?= e($uraian) ?></td><td class="text-end"><?= (int)$qty ?></td><td class="text-end fw-semibold"><?= e(rp($biaya)) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$est['lines']): ?><tr><td colspan="4" class="text-center text-secondary py-3">Belum ada rincian biaya.</td></tr><?php endif; ?>
        </tbody>
        <tfoot>
          <?php if ($est['diskon'] > 0): ?><tr><td colspan="3" class="text-end">Potongan promo (<?= e(rtrim(rtrim(number_format($est['diskon_persen'], 2, '.', ''), '0'), '.')) ?>%)</td><td class="text-end text-success fw-semibold">-<?= e(rp($est['diskon'])) ?></td></tr><?php endif; ?>
          <tr class="est-total"><td colspan="3"><span class="fw-bold">Total estimasi sementara</span></td><td class="text-end"><span class="est-grand"><?= e(rp($est['total'])) ?></span></td></tr>
        </tfoot>
      </table>
    </div>
    <?php
}

/** Rp18.000 (tanpa spasi, seperti desain) */
function rp($n): string
{
    return 'Rp' . number_format((float)$n, 0, ',', '.');
}
