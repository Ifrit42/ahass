<?php
/**
 * Cek LCR: apakah nomor rangka ada di daftar LCR (kampanye recall)?
 *   tidak_ada_list  -> tidak ada di daftar                      (biru)
 *   sudah_dilakukan -> pernah ada, LCR sudah dilakukan          (hijau)
 *   belum_dilakukan -> ada di daftar & belum dilakukan          (kuning, perlu tindakan)
 */
const LCR_STATUS_LABELS = [
    'belum_dicek'     => ['Belum dicek',                      'secondary'],
    'tidak_ada_list'  => ['Tidak ada dalam list LCR',         'info'],
    'sudah_dilakukan' => ['LCR sudah dilakukan',              'success'],
    'belum_dilakukan' => ['Ada dalam list LCR — belum dilakukan', 'warning'],
];

function normalize_rangka(string $s): string
{
    return strtoupper(preg_replace('/\s+/', '', $s));
}

function valid_rangka(string $s): bool
{
    return (bool)preg_match('/^[A-Z0-9\-]{5,30}$/', $s);
}

function lcr_badge(string $status): string
{
    [$label, $color] = LCR_STATUS_LABELS[$status] ?? [$status, 'secondary'];
    return '<span class="badge text-bg-' . e($color) . '">' . e($label) . '</span>';
}

function lcr_check(PDO $pdo, string $noRangka): array
{
    $noRangka = normalize_rangka($noRangka);
    $st = $pdo->prepare('SELECT kampanye, status, done_at FROM lcr_list WHERE no_rangka = ? ORDER BY id');
    $st->execute([$noRangka]);
    $rows = $st->fetchAll();

    $pending = array_values(array_filter($rows, fn($r) => $r['status'] === 'pending'));
    $done    = array_values(array_filter($rows, fn($r) => $r['status'] === 'done'));

    if ($pending) {
        return [
            'status'   => 'belum_dilakukan',
            'tone'     => 'warning',
            'headline' => 'Kendaraan ADA dalam list LCR — LCR belum dilakukan',
            'detail'   => null,
            'items'    => array_map(fn($r) => ['kampanye' => $r['kampanye']], $pending),
        ];
    }
    if ($done) {
        $last = end($done);
        $when = $last['done_at'] ? date('d/m/Y', strtotime($last['done_at'])) : null;
        return [
            'status'   => 'sudah_dilakukan',
            'tone'     => 'success',
            'headline' => 'Kendaraan tidak ada dalam list LCR',
            'detail'   => 'LCR sudah dilakukan: ' . $last['kampanye'] . ($when ? " ($when)" : ''),
            'items'    => [],
        ];
    }
    return [
        'status'   => 'tidak_ada_list',
        'tone'     => 'info',
        'headline' => 'Kendaraan tidak ada dalam list LCR',
        'detail'   => null,
        'items'    => [],
    ];
}