<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/partmen.php';
require_role('partmen');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="template-serah-terima-sparepart.csv"');
echo "\xEF\xBB\xBF";   // BOM agar Excel membaca UTF-8 dengan benar
$out = fopen('php://output', 'w');
fwrite($out, implode(',', RECEIPT_HEADERS) . "\r\n");
fputcsv($out, ['08232-M99-K1JN1', 'Oli Mesin AHM MPX2 0,8L', 10, 'botol', 56000], ',', '"', '\\');
fputcsv($out, ['06455-K59-A70', 'Kampas Rem Depan', 5, 'set', 68000], ',', '"', '\\');
fclose($out);
