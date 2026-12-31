<?php
/** Status progres PKB untuk halaman pemantauan (SA: Antrian Selesai, Final Inspector: Tugas Selesai). */
require_once __DIR__ . '/mechanic.php';

/** $mode: 'sa' | 'fi' → baris siap tampil untuk render_monitor() */
function progress_rows(PDO $pdo, string $mode): array
{
    $where = $mode === 'sa'
        ? "(s.status IN ('mechanic_in_progress','mechanic_done','final_inspector_in_progress','final_inspector_done')
            OR (s.status = 'billing_done' AND DATE(s.billing_at) = CURDATE()))"
        : "(s.status IN ('mechanic_in_progress','mechanic_done','final_inspector_in_progress')
            OR (s.status IN ('final_inspector_done','billing_done') AND DATE(s.fi_done_at) = CURDATE()))";
    $rows = $pdo->query("SELECT s.*, c.tipe_motor, COALESCE(c.nama, s.nama) AS cust, um.full_name AS mech_name, uf.full_name AS fi_name,
            (SELECT GROUP_CONCAT(j.nama ORDER BY j.id SEPARATOR ' • ') FROM queue_jenis_pekerjaan qj JOIN jenis_pekerjaan j ON j.id = qj.jenis_pekerjaan_id WHERE qj.queue_id = s.id) AS jenis,
            (SELECT COUNT(*) FROM job_tasks t WHERE t.queue_id = s.id) AS t_total,
            (SELECT COUNT(*) FROM job_tasks t WHERE t.queue_id = s.id AND t.done = 1) AS t_done
          FROM service_queue s
          LEFT JOIN customers c ON c.plat_nomor = s.plat_nomor
          LEFT JOIN users um ON um.id = s.mechanic_user_id
          LEFT JOIN users uf ON uf.id = s.fi_user_id
         WHERE $where ORDER BY s.queue_date, s.queue_number")->fetchAll();

    $target = JOB_TARGET_MINUTES * 60;
    $out = [];
    foreach ($rows as $r) {
        $st = $r['status'];
        $elapsed = null; $timer = null;
        if ($st === 'mechanic_in_progress') { $timer = job_timer($pdo, (int)$r['id']); $elapsed = $timer['state'] === 'idle' ? null : $timer['elapsed']; }
        $mnt = fn(int $sec) => (int)floor($sec / 60);
        $finMin = $r['waktu_pengerjaan'] !== null ? $mnt((int)$r['waktu_pengerjaan']) : null;
        $durDone = $finMin !== null ? ["Servis $finMin mnt • Target " . JOB_TARGET_MINUTES . ' mnt', 'text-secondary'] : ['Waktu servis tercatat', 'text-secondary'];
        $tasks = $r['t_total'] ? "{$r['t_done']} dari {$r['t_total']} pekerjaan selesai" : 'Daftar pekerjaan belum dibuat';
        $fiAt = $r['fi_done_at'] ? date('H:i', strtotime($r['fi_done_at'])) : '-';
        $isLate = $elapsed !== null && $elapsed >= $target;

        // --- dua cara pandang atas data yang sama ---
        if ($mode === 'sa') {
            if ($st === 'mechanic_in_progress') {
                if ($isLate) { $g = 'delayed'; $status = ['Delayed', 'st-late', 'Waktu servis habis', 'text-danger fw-semibold']; $ring = ['Sisa 00:00 • ' . $tasks]; $dur = [$mnt($elapsed) . ' / ' . JOB_TARGET_MINUTES . ' mnt • Lebih ' . $mnt($elapsed - $target) . ' mnt', 'text-danger'];
                } else {
                    $g = 'dikerjakan'; $paused = $timer && $timer['state'] === 'paused';
                    $status = ['Dikerjakan', 'st-work', $elapsed === null ? 'Belum dimulai mekanik' : ($paused ? 'Ditunda: ' . ($timer['pause']['alasan'] ?? '-') : 'Sedang dikerjakan')];
                    $ring = [$tasks];
                    $dur = $elapsed === null ? ['Timer belum dimulai', 'text-secondary'] : [$mnt($elapsed) . ' / ' . JOB_TARGET_MINUTES . ' mnt • Sisa ' . $mnt($target - $elapsed) . ' mnt', 'text-secondary'];
                }
            } elseif (in_array($st, ['mechanic_done', 'final_inspector_in_progress'], true)) {
                $g = 'final'; $status = ['Final Inspection', 'st-final', $st === 'mechanic_done' ? 'Menunggu inspeksi akhir' : 'Sedang diinspeksi']; $ring = ['Pengerjaan mekanik tuntas']; $dur = $durDone;
            } else {
                $g = 'selesai'; $status = ['Selesai', 'st-done', 'Lulus inspeksi • ' . $fiAt . ($st === 'billing_done' ? ' • Billing dibuat' : ' • Menunggu billing')]; $ring = ['Pekerjaan & inspeksi tuntas']; $dur = $durDone;
            }
            $action = $st === 'final_inspector_done' ? ['Billing', 'sa/billing.php?id=' . $r['id']] : ($st === 'billing_done' ? ['Detail', 'sa/billing.php?id=' . $r['id']] : ['Detail', 'sa/process.php?id=' . $r['id']]);
        } else {
            if (in_array($st, ['mechanic_in_progress', 'mechanic_done'], true)) {
                $g = 'belum'; $status = ['Belum Inspeksi', 'st-final', $st === 'mechanic_done' ? 'Menunggu inspeksi akhir' : 'Masih dikerjakan mekanik']; $ring = ['Inspeksi akhir belum dimulai'];
                $dur = $st === 'mechanic_done' ? $durDone : ($elapsed === null ? ['Timer belum dimulai', 'text-secondary'] : [$mnt($elapsed) . ' / ' . JOB_TARGET_MINUTES . ' mnt • ' . ($isLate ? 'Lebih ' . $mnt($elapsed - $target) : 'Sisa ' . $mnt($target - $elapsed)) . ' mnt', $isLate ? 'text-danger' : 'text-secondary']);
            } elseif ($st === 'final_inspector_in_progress') {
                $g = 'sedang'; $status = ['Sedang Inspeksi', 'st-work', 'Pemeriksaan sedang berjalan']; $ring = ['Pemeriksaan hasil servis berlangsung']; $dur = $durDone;
            } else {
                $g = 'selesai'; $status = ['Selesai Inspeksi', 'st-done', 'Lulus inspeksi • ' . $fiAt]; $ring = ['Pekerjaan & inspeksi tuntas']; $dur = $durDone;
            }
            $action = $st === 'mechanic_in_progress' ? ['Menunggu mekanik', null] : ['Detail', 'fi/inspect.php?id=' . $r['id']];
        }
        $out[] = [
            'group' => $g, 'code' => queue_code($r['queue_number']), 'pkb' => pkb_no($r), 'dur' => $dur, 'plat' => format_plat($r['plat_nomor']),
            'tipe' => $r['tipe_motor'] ?? '-', 'cust' => $r['cust'],
            'ringkas' => [$r['jenis'] ?: 'Belum ada jenis servis', $ring[0]],
            'mech' => [$r['mech_name'] ?? '-', $r['fi_name'] ? 'Inspektor: ' . $r['fi_name'] : ''],
            'status' => $status, 'action' => $action, 'css' => $g === 'delayed' ? 'delayed' : '',
            'search' => $r['plat_nomor'] . ' ' . format_plat($r['plat_nomor']) . ' ' . pkb_no($r) . ' ' . $r['cust'] . ' ' . ($r['mech_name'] ?? ''),
            'n' => (int)$r['queue_number'], 'status_raw' => $st,
        ];
    }
    $order = $mode === 'sa' ? ['delayed' => 0, 'dikerjakan' => 1, 'final' => 2, 'selesai' => 3] : ['belum' => 0, 'sedang' => 1, 'selesai' => 2];
    usort($out, fn($a, $b) => [$order[$a['group']], $a['n']] <=> [$order[$b['group']], $b['n']]);
    return $out;
}

function progress_tabs(array $rows, array $labels): array
{
    $tabs = ['all' => ['Semua', count($rows)]];
    foreach ($labels as $k => $l) $tabs[$k] = [$l, count(array_filter($rows, fn($r) => $r['group'] === $k))];
    return $tabs;
}
