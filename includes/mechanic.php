<?php
/** Logika bersama modul Mekanik: absensi, timer pekerjaan, alasan jeda. */

if (!defined('JOB_TARGET_MINUTES')) define('JOB_TARGET_MINUTES', 45);

const PAUSE_REASONS = ['Ke kamar mandi', 'Istirahat makan', 'Pulang', 'Lainnya'];

/** 0:30:00 — jam tidak diberi nol di depan, sesuai desain. */
function format_hms(int $sec): string
{
    $sec = max(0, $sec);
    return sprintf('%d:%02d:%02d', intdiv($sec, 3600), intdiv($sec % 3600, 60), $sec % 60);
}

/** Status absen mekanik. Clock in hanya berlaku untuk HARI INI. */
function attendance_state(PDO $pdo, int $userId): array
{
    $st = $pdo->prepare(
        'SELECT action, logged_at, DATE(logged_at) = CURDATE() AS is_today,
                UNIX_TIMESTAMP(logged_at) AS ts, UNIX_TIMESTAMP() AS now_ts
           FROM attendance_log WHERE user_id = ? ORDER BY id DESC LIMIT 1'
    );
    $st->execute([$userId]);
    $r = $st->fetch();

    $in = $r && $r['action'] === 'in' && (int)$r['is_today'] === 1;
    return [
        'clocked_in' => $in,
        'since'      => $in ? $r['logged_at'] : null,
        'elapsed'    => $in ? max(0, (int)$r['now_ts'] - (int)$r['ts']) : 0,
        // clock in kemarin yang tidak pernah di-clock out
        'forgot_out' => $r && $r['action'] === 'in' && !$in,
    ];
}

/** Pekerjaan yang sedang BERJALAN (sudah dimulai, tidak sedang ditunda) milik mekanik ini. */
function running_job(PDO $pdo, int $userId, int $excludeId = 0): ?array
{
    $st = $pdo->prepare(
        "SELECT s.id, s.queue_number, s.plat_nomor FROM service_queue s
          WHERE s.mechanic_user_id = ? AND s.status = 'mechanic_in_progress'
            AND s.mechanic_started_at IS NOT NULL AND s.id <> ?
            AND NOT EXISTS (SELECT 1 FROM job_pauses p WHERE p.queue_id = s.id AND p.resumed_at IS NULL)
          LIMIT 1"
    );
    $st->execute([$userId, $excludeId]);
    return $st->fetch() ?: null;
}

/**
 * Timer pekerjaan, dihitung dari database (bukan dari browser):
 *   waktu kerja = (sekarang - mulai) - total durasi jeda
 * Jadi tetap akurat walau halaman ditutup / pindah perangkat.
 * @return array{state:string, elapsed:int, pause:?array}  state: idle | running | paused
 */
function job_timer(PDO $pdo, int $queueId): array
{
    $st = $pdo->prepare('SELECT UNIX_TIMESTAMP() AS now_ts, UNIX_TIMESTAMP(mechanic_started_at) AS started_ts FROM service_queue WHERE id = ?');
    $st->execute([$queueId]);
    $r = $st->fetch();
    if (!$r || $r['started_ts'] === null) {
        return ['state' => 'idle', 'elapsed' => 0, 'pause' => null];
    }
    $now = (int)$r['now_ts'];

    // hanya jeda pada sesi kerja ini (setelah dikembalikan Final Inspector, sesi baru dimulai dari nol)
    $st = $pdo->prepare('SELECT alasan, keterangan, UNIX_TIMESTAMP(paused_at) AS p, UNIX_TIMESTAMP(resumed_at) AS r
                           FROM job_pauses WHERE queue_id = ? AND paused_at >= (SELECT mechanic_started_at FROM service_queue WHERE id = ?) ORDER BY id');
    $st->execute([$queueId, $queueId]);
    $paused = 0; $open = null;
    foreach ($st->fetchAll() as $p) {
        if ($p['r'] === null) { $open = $p; $paused += max(0, $now - (int)$p['p']); }
        else                  { $paused += max(0, (int)$p['r'] - (int)$p['p']); }
    }
    return [
        'state'   => $open ? 'paused' : 'running',
        'elapsed' => max(0, $now - (int)$r['started_ts'] - $paused),
        'pause'   => $open,
    ];
}

const JOB_STATE_LABELS = [
    'idle'    => ['Belum dimulai',      'secondary'],
    'running' => ['Sedang dikerjakan',  'primary'],
    'paused'  => ['Ditunda',            'warning'],
];

function job_state_badge(string $state): string
{
    [$label, $color] = JOB_STATE_LABELS[$state] ?? [$state, 'secondary'];
    return '<span class="badge text-bg-' . e($color) . '">' . e($label) . '</span>';
}


/** Jumlah baris sparepart yang BELUM diterima mekanik (diterima < kebutuhan). */
function parts_missing(PDO $pdo, int $queueId): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM queue_spareparts WHERE queue_id = ? AND line_status = 'aktif' AND qty_received < qty");
    $st->execute([$queueId]);
    return (int)$st->fetchColumn();
}

/**
 * Susun checklist pekerjaan mekanik dari data PKB:
 *   Pemeriksaan awal -> 1 tugas per jenis pekerjaan -> (tambahan yang disetujui SA) -> Pemeriksaan akhir
 * Aman dipanggil berulang: hanya menambah yang kurang dan menghapus tugas jenis
 * yang sudah tidak dipilih SA (kalau belum dicentang). Tugas yang sudah dicentang tidak disentuh.
 * Panggil di dalam transaksi.
 */
function sync_job_tasks(PDO $pdo, int $queueId): void
{
    $st = $pdo->prepare('SELECT id, kind, jenis_pekerjaan_id, done FROM job_tasks WHERE queue_id = ?');
    $st->execute([$queueId]);
    $tasks = $st->fetchAll();
    $hasKind = fn(string $k): bool => (bool)array_filter($tasks, fn($t) => $t['kind'] === $k);
    $byJenis = [];
    foreach ($tasks as $t) {
        if ($t['kind'] === 'pkb') $byJenis[(int)$t['jenis_pekerjaan_id']] = $t;
    }

    $st = $pdo->prepare('SELECT j.id, j.nama FROM queue_jenis_pekerjaan qj
                           JOIN jenis_pekerjaan j ON j.id = qj.jenis_pekerjaan_id WHERE qj.queue_id = ? ORDER BY j.id');
    $st->execute([$queueId]);
    $jenis = $st->fetchAll();

    $st = $pdo->prepare("SELECT q.nama, q.qty, COALESCE(sp.satuan, 'pcs') AS satuan
                           FROM queue_spareparts q LEFT JOIN spareparts sp ON sp.id = q.sparepart_id
                          WHERE q.queue_id = ? AND q.source = 'pkb' AND q.line_status = 'aktif' ORDER BY q.id");
    $st->execute([$queueId]);
    $partText = array_map(fn($p) => $p['nama'] . ' • ' . $p['qty'] . ' ' . $p['satuan'], $st->fetchAll());

    $ins = $pdo->prepare('INSERT INTO job_tasks (queue_id, kind, jenis_pekerjaan_id, title, description, sort_order) VALUES (?, ?, ?, ?, ?, ?)');

    if (!$hasKind('awal')) {
        $ins->execute([$queueId, 'awal', null, 'Pemeriksaan awal kendaraan', 'Cocokkan kendaraan dan permintaan pekerjaan pada PKB.', 10]);
    }
    $i = 0;
    foreach ($jenis as $j) {
        $i++;
        if (isset($byJenis[(int)$j['id']])) continue;
        // Sparepart hanya disebut bila pekerjaannya satu (kalau banyak, tidak diketahui part milik pekerjaan yang mana)
        $desc = (count($jenis) === 1 && $partText)
            ? 'Gunakan ' . implode(', ', $partText) . ' sesuai PKB.'
            : 'Kerjakan sesuai PKB.';
        $ins->execute([$queueId, 'pkb', (int)$j['id'], $j['nama'], $desc, 20 + $i]);
    }
    $selected = array_map(fn($j) => (int)$j['id'], $jenis);
    foreach ($byJenis as $jid => $t) {
        if (!in_array($jid, $selected, true) && !(int)$t['done']) {
            $pdo->prepare('DELETE FROM job_tasks WHERE id = ?')->execute([$t['id']]);
        }
    }
    if (!$hasKind('akhir')) {
        $ins->execute([$queueId, 'akhir', null, 'Pemeriksaan akhir', 'Pastikan seluruh pekerjaan sesuai PKB dan hasilnya baik.', 900]);
    }
}

/** Untuk PKB lama yang belum punya checklist: buat sekali, aman terhadap dua permintaan bersamaan. */
function ensure_job_tasks(PDO $pdo, int $queueId): void
{
    $count = $pdo->prepare('SELECT COUNT(*) FROM job_tasks WHERE queue_id = ?');
    $count->execute([$queueId]);
    if ((int)$count->fetchColumn() > 0) return;

    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM service_queue WHERE id = ? FOR UPDATE')->execute([$queueId]);
        $count->execute([$queueId]);
        if ((int)$count->fetchColumn() === 0) sync_job_tasks($pdo, $queueId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
