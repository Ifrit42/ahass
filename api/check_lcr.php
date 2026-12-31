<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/lcr.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Sesi berakhir, silakan login ulang.'], 401);
}

$rangka = normalize_rangka((string)($_GET['no_rangka'] ?? ''));
if (!valid_rangka($rangka)) {
    json_response(['ok' => false, 'error' => 'Nomor rangka tidak valid (5–30 huruf/angka).'], 422);
}

json_response(['ok' => true, 'no_rangka' => $rangka] + lcr_check(db(), $rangka));