<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Sesi berakhir, silakan login ulang.'], 401);
}

$plat = normalize_plat((string)($_GET['plat'] ?? ''));
if (!valid_plat($plat)) {
    json_response(['ok' => false, 'error' => 'Format nomor polisi tidak valid (contoh: DK 1945 AG).'], 422);
}

$st = db()->prepare('SELECT nama, no_hp, alamat, email, agama, tipe_motor, nosin, no_rangka FROM customers WHERE plat_nomor = ? LIMIT 1');
$st->execute([$plat]);
$c = $st->fetch();

$st = db()->prepare("SELECT queue_number FROM service_queue WHERE plat_nomor = ? AND status NOT IN ('billing_done','cancelled') LIMIT 1");
$st->execute([$plat]);
$active = $st->fetchColumn();

json_response([
    'ok'     => true,
    'plat'   => $plat,
    'label'  => format_plat($plat),
    'found'  => (bool)$c,
    'nama'   => $c['nama'] ?? null,            // dipertahankan untuk kompatibilitas
    'customer' => $c ?: null,
    'active_queue' => $active ? queue_code($active) : null,
]);
