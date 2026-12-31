<?php
/** Logika modul Partmen: antrian serah terima, stok, dokumen serah terima (CSV / .xlsx). */

const RECEIPT_MAX_BYTES = 5 * 1024 * 1024;   // 5 MB, sesuai desain
const RECEIPT_MAX_ROWS  = 2000;

function handover_code(int $n): string
{
    return 'S' . str_pad((string)$n, 2, '0', STR_PAD_LEFT);
}

/** Nama bengkel di beranda Partmen. Isi WORKSHOP_NAME di config.php bila ingin menampilkan nama AHASS. */
function workshop_name(): string
{
    return (defined('WORKSHOP_NAME') && WORKSHOP_NAME !== '') ? 'AHASS ' . WORKSHOP_NAME : 'AHASS';
}

/** [label, kelas css] : Habis / Stok menipis / Tersedia */
function stock_status(int $stok, int $min): array
{
    if ($stok <= 0)    return ['Habis', 'st-out'];
    if ($stok <= $min) return ['Stok menipis', 'st-low'];
    return ['Tersedia', 'st-ok'];
}

function stock_pill(int $stok, int $min): string
{
    [$label, $cls] = stock_status($stok, $min);
    return '<span class="st-pill ' . e($cls) . '"><i class="dot"></i>' . e($label) . '</span>';
}

// ------------------------------------------------------------------ antrian serah terima

/** Nomor S01, S02, ... per hari, atomik (dua permintaan bersamaan tidak akan kembar). */
function next_handover_no(PDO $pdo): int
{
    $pdo->prepare('INSERT INTO handover_counters (queue_date, last_number) VALUES (?, LAST_INSERT_ID(1))
                   ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)')->execute([date('Y-m-d')]);
    return (int)$pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
}

function create_handover(PDO $pdo, int $queueId, string $kind, ?int $requestedBy, ?string $note = null): int
{
    $no = next_handover_no($pdo);
    $pdo->prepare('INSERT INTO parts_handover (queue_date, handover_no, queue_id, kind, requested_by, note) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([date('Y-m-d'), $no, $queueId, $kind, $requestedBy, $note]);
    return (int)$pdo->lastInsertId();
}

/**
 * Pastikan setiap sparepart PKB yang BELUM diserahkan (qty_issued < qty) ada di satu antrian serah terima.
 * Dipakai saat SA menyimpan PKB, jadi jika SA menaikkan jumlah, selisihnya masuk antrian baru.
 * Panggil di dalam transaksi.
 */
function sync_pkb_handover(PDO $pdo, int $queueId, ?int $userId = null): void
{
    $st = $pdo->prepare("SELECT id FROM queue_spareparts WHERE queue_id = ? AND source = 'pkb' AND line_status = 'aktif' AND qty_issued < qty");
    $st->execute([$queueId]);
    $need = $st->fetchAll(PDO::FETCH_COLUMN);

    $op = $pdo->prepare("SELECT id FROM parts_handover WHERE queue_id = ? AND kind = 'pkb' AND status = 'menunggu' ORDER BY id LIMIT 1 FOR UPDATE");
    $op->execute([$queueId]);
    $open = $op->fetchColumn();

    if ($need) {
        if (!$open) $open = create_handover($pdo, $queueId, 'pkb', $userId);
        $in = implode(',', array_fill(0, count($need), '?'));
        $pdo->prepare("UPDATE queue_spareparts SET handover_id = ? WHERE id IN ($in)")->execute(array_merge([(int)$open], $need));
    } elseif ($open) {
        $pdo->prepare("UPDATE parts_handover SET status = 'dibatalkan', done_at = NOW() WHERE id = ?")->execute([$open]);
    }
}

/** Untuk PKB lama (sebelum modul Partmen): buat antrian sekali, aman terhadap dua permintaan bersamaan. */
function ensure_pkb_handover(PDO $pdo, int $queueId): void
{
    $c = $pdo->prepare("SELECT COUNT(*) FROM queue_spareparts q
                         WHERE q.queue_id = ? AND q.source = 'pkb' AND q.line_status = 'aktif' AND q.qty_issued < q.qty
                           AND (q.handover_id IS NULL OR NOT EXISTS (SELECT 1 FROM parts_handover h WHERE h.id = q.handover_id AND h.status = 'menunggu'))");
    $c->execute([$queueId]);
    if ((int)$c->fetchColumn() === 0) return;

    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM service_queue WHERE id = ? FOR UPDATE')->execute([$queueId]);
        sync_pkb_handover($pdo, $queueId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function ensure_all_pkb_handovers(PDO $pdo): void
{
    $ids = $pdo->query("SELECT DISTINCT q.queue_id FROM queue_spareparts q JOIN service_queue s ON s.id = q.queue_id
                         WHERE s.status = 'mechanic_in_progress' AND q.source = 'pkb' AND q.line_status = 'aktif' AND q.qty_issued < q.qty
                           AND (q.handover_id IS NULL OR NOT EXISTS (SELECT 1 FROM parts_handover h WHERE h.id = q.handover_id AND h.status = 'menunggu'))")
        ->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $qid) ensure_pkb_handover($pdo, (int)$qid);
}

// ------------------------------------------------------------------ stok

/** Ubah stok + catat riwayat. Menolak bila stok jadi negatif. Panggil di dalam transaksi. Mengembalikan stok baru. */
function stock_move(PDO $pdo, int $partId, string $type, int $delta, ?string $refType, ?int $refId, ?string $note, ?int $userId): int
{
    $st = $pdo->prepare('SELECT nama, stok FROM spareparts WHERE id = ? FOR UPDATE');
    $st->execute([$partId]);
    $row = $st->fetch();
    if (!$row) throw new RuntimeException('Sparepart tidak ditemukan.');
    $new = (int)$row['stok'] + $delta;
    if ($new < 0) throw new RuntimeException('Stok ' . $row['nama'] . ' tidak cukup (tersisa ' . (int)$row['stok'] . ').');
    $pdo->prepare('UPDATE spareparts SET stok = ? WHERE id = ?')->execute([$new, $partId]);
    $pdo->prepare('INSERT INTO stock_movements (sparepart_id, type, qty, stok_after, ref_type, ref_id, note, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$partId, $type, $delta, $new, $refType, $refId, $note, $userId]);
    return $new;
}

// ------------------------------------------------------------------ dokumen serah terima

const RECEIPT_COLUMNS = [
    'kode'     => ['kodesparepart', 'kode', 'kodebarang', 'partnumber', 'partno'],
    'nama'     => ['namasparepart', 'nama', 'namabarang'],
    'jumlah'   => ['jumlah', 'qty', 'kuantitas'],
    'satuan'   => ['satuan', 'unit'],
    'harga'    => ['hargasatuan', 'harga'],
];
const RECEIPT_HEADERS = ['Kode Sparepart', 'Nama Sparepart', 'Jumlah', 'Satuan', 'Harga Satuan'];

function receipt_read_csv(string $path): array
{
    $raw = (string)file_get_contents($path);
    if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
    if (!preg_match('//u', $raw)) throw new RuntimeException('Dokumen CSV bukan UTF-8. Simpan ulang sebagai "CSV UTF-8".');
    $first = strtok($raw, "\n") ?: '';
    $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    $fh = fopen('php://memory', 'r+');
    fwrite($fh, $raw);
    rewind($fh);
    $rows = [];
    while (($r = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
        if ($r === [null]) continue;
        $rows[] = array_map(fn($v) => (string)$v, $r);
        if (count($rows) > RECEIPT_MAX_ROWS + 5) throw new RuntimeException('Dokumen terlalu besar (maksimal ' . RECEIPT_MAX_ROWS . ' baris).');
    }
    fclose($fh);
    return $rows;
}

function receipt_read_xlsx(string $path): array
{
    if (!class_exists('ZipArchive')) throw new RuntimeException('Ekstensi PHP "zip" belum aktif, jadi file Excel belum bisa dibaca. Gunakan CSV.');
    if (!function_exists('simplexml_load_string')) throw new RuntimeException('Ekstensi PHP "simplexml" belum aktif, jadi file Excel belum bisa dibaca. Gunakan CSV.');
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new RuntimeException('File Excel tidak bisa dibuka (rusak atau bukan .xlsx).');
    $get = function (string $name, int $max = 30000000) use ($zip) {
        $stat = $zip->statName($name);
        if ($stat === false || $stat['size'] > $max) return false;
        return $zip->getFromName($name);
    };

    // sheet pertama sesuai urutan di workbook
    $sheetFile = 'xl/worksheets/sheet1.xml';
    $wbXml = $get('xl/workbook.xml', 2000000); $relXml = $get('xl/_rels/workbook.xml.rels', 2000000);
    if ($wbXml !== false && $relXml !== false) {
        $wb = @simplexml_load_string($wbXml, 'SimpleXMLElement', LIBXML_NONET);
        $rel = @simplexml_load_string($relXml, 'SimpleXMLElement', LIBXML_NONET);
        if ($wb && $rel) {
            $wb->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheets = $wb->xpath('//m:sheets/m:sheet');
            if ($sheets) {
                $rid = (string)($sheets[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
                foreach ($rel->Relationship as $r) {
                    if ((string)$r['Id'] === $rid) {
                        $t = ltrim((string)$r['Target'], '/');
                        $sheetFile = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
                    }
                }
            }
        }
    }

    $shared = [];
    $ssXml = $get('xl/sharedStrings.xml');
    if ($ssXml !== false) {
        $ss = @simplexml_load_string($ssXml, 'SimpleXMLElement', LIBXML_NONET);
        if ($ss) foreach ($ss->si as $si) {
            $txt = '';
            if (isset($si->t)) $txt = (string)$si->t;
            else foreach ($si->r as $run) $txt .= (string)$run->t;
            $shared[] = $txt;
        }
    }

    $sheetXml = $get($sheetFile);
    $zip->close();
    if ($sheetXml === false) throw new RuntimeException('Lembar kerja Excel tidak ditemukan atau terlalu besar.');
    $sheet = @simplexml_load_string($sheetXml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
    if (!$sheet || !isset($sheet->sheetData)) throw new RuntimeException('Isi file Excel tidak dapat dibaca.');

    $rows = [];
    foreach ($sheet->sheetData->row as $row) {
        $cells = []; $max = -1;
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            if (!preg_match('/^([A-Z]+)/', $ref, $m)) continue;
            $col = 0;
            foreach (str_split($m[1]) as $ch) $col = $col * 26 + (ord($ch) - 64);
            $col--;
            $type = (string)$c['t'];
            if ($type === 's')              $val = $shared[(int)$c->v] ?? '';
            elseif ($type === 'inlineStr')  { $val = isset($c->is->t) ? (string)$c->is->t : ''; if ($val === '') foreach ($c->is->r as $run) $val .= (string)$run->t; }
            else {
                $val = (string)$c->v;
                if ($type === '' && is_numeric($val) && abs((float)$val - round((float)$val)) < 1e-6) $val = (string)(int)round((float)$val);
            }
            $cells[$col] = $val; $max = max($max, $col);
        }
        if ($max < 0) continue;
        $line = [];
        for ($i = 0; $i <= $max; $i++) $line[] = $cells[$i] ?? '';
        $rows[] = $line;
        if (count($rows) > RECEIPT_MAX_ROWS + 5) throw new RuntimeException('Dokumen terlalu besar (maksimal ' . RECEIPT_MAX_ROWS . ' baris).');
    }
    return $rows;
}

/** "56000", "56.000", "Rp 56.000" -> 56000. null bila bukan angka rupiah yang jelas. */
function parse_rupiah(string $s): ?int
{
    $s = trim(preg_replace('/^rp\.?\s*/i', '', trim($s)));
    if (preg_match('/^\d+$/', $s)) return (int)$s;
    if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $s)) return (int)preg_replace('/[.,]/', '', $s);
    if (preg_match('/^\d+([.,]0+)?$/', $s)) return (int)preg_replace('/[.,].*$/', '', $s);
    return null;
}

/**
 * Periksa dokumen unggahan TANPA mengubah stok.
 * @return array{fatal:?string, file:string, rows:array}  tiap baris: line, kode, nama, jumlah, satuan, harga, action(baru|tambah), stok_now, error
 */
function receipt_check(PDO $pdo, string $tmpPath, string $origName): array
{
    $out = ['fatal' => null, 'file' => $origName, 'rows' => []];
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    try {
        if ($ext === 'xls') throw new RuntimeException('Format .xls lama belum didukung. Buka di Excel lalu "Simpan sebagai" .xlsx atau CSV.');
        if (!in_array($ext, ['csv', 'xlsx'], true)) throw new RuntimeException('Format dokumen harus Excel (.xlsx) atau CSV (.csv).');
        if ($ext === 'xlsx' && file_get_contents($tmpPath, false, null, 0, 2) !== 'PK') throw new RuntimeException('File ini bukan Excel .xlsx yang valid.');
        $raw = $ext === 'csv' ? receipt_read_csv($tmpPath) : receipt_read_xlsx($tmpPath);
    } catch (RuntimeException $e) {
        $out['fatal'] = $e->getMessage();
        return $out;
    }

    // cari baris judul kolom
    $map = null; $headerAt = null;
    foreach ($raw as $i => $line) {
        if (!array_filter($line, fn($v) => trim($v) !== '')) continue;
        $found = [];
        foreach ($line as $idx => $h) {
            $norm = strtolower(preg_replace('/[^a-z0-9]/i', '', $h));
            foreach (RECEIPT_COLUMNS as $key => $aliases) if (in_array($norm, $aliases, true) && !isset($found[$key])) $found[$key] = $idx;
        }
        $map = $found; $headerAt = $i;
        break;
    }
    if ($map === null) { $out['fatal'] = 'Dokumen kosong.'; return $out; }
    $missing = array_diff(['kode', 'nama', 'jumlah', 'harga'], array_keys($map));
    if ($missing) {
        $names = ['kode' => 'Kode Sparepart', 'nama' => 'Nama Sparepart', 'jumlah' => 'Jumlah', 'harga' => 'Harga Satuan'];
        $out['fatal'] = 'Kolom wajib tidak ditemukan: ' . implode(', ', array_map(fn($k) => $names[$k], $missing)) . '. Gunakan susunan kolom pada template.';
        return $out;
    }

    $cell = fn(array $line, string $k): string => isset($map[$k]) ? trim((string)($line[$map[$k]] ?? '')) : '';
    $seen = []; $rows = [];
    foreach ($raw as $i => $line) {
        if ($i <= $headerAt) continue;
        if (!array_filter($line, fn($v) => trim($v) !== '')) continue;
        $r = ['line' => $i + 1, 'kode' => $cell($line, 'kode'), 'nama' => $cell($line, 'nama'), 'jumlah' => 0, 'satuan' => $cell($line, 'satuan'), 'harga' => 0,
              'action' => 'baru', 'stok_now' => null, 'error' => null];
        $err = null;
        if ($r['kode'] === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9\-._\/]{0,29}$/', $r['kode'])) $err = 'Kode sparepart kosong atau tidak valid.';
        elseif ($r['nama'] === '' || text_len($r['nama']) > 150) $err = 'Nama sparepart kosong atau lebih dari 150 karakter.';
        elseif (text_len($r['satuan']) > 20) $err = 'Satuan maksimal 20 karakter.';
        else {
            $j = trim($cell($line, 'jumlah'));
            if (!preg_match('/^\d+(\.0+)?$/', $j) || (int)$j < 1 || (int)$j > 100000) $err = 'Jumlah harus angka bulat 1–100.000.';
            else $r['jumlah'] = (int)$j;
            if (!$err) {
                $h = parse_rupiah($cell($line, 'harga'));
                if ($h === null || $h > 100000000) $err = 'Harga satuan harus berupa angka.';
                else $r['harga'] = $h;
            }
        }
        if (!$err) {
            $key = strtolower($r['kode']);
            if (isset($seen[$key])) $err = 'Kode sama dengan baris ' . $seen[$key] . '. Satu baris untuk setiap sparepart.';
            else $seen[$key] = $r['line'];
        }
        $r['error'] = $err;
        $rows[] = $r;
    }
    if (!$rows) { $out['fatal'] = 'Tidak ada baris data di bawah judul kolom.'; return $out; }
    if (count($rows) > RECEIPT_MAX_ROWS) { $out['fatal'] = 'Dokumen terlalu besar (maksimal ' . RECEIPT_MAX_ROWS . ' baris).'; return $out; }

    // cocokkan dengan inventaris
    $codes = array_values(array_unique(array_map(fn($r) => $r['kode'], array_filter($rows, fn($r) => !$r['error']))));
    $exist = [];
    foreach (array_chunk($codes, 500) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        $st = $pdo->prepare("SELECT kode, stok FROM spareparts WHERE kode IN ($in)");
        $st->execute($chunk);
        foreach ($st->fetchAll() as $e) $exist[strtolower($e['kode'])] = (int)$e['stok'];
    }
    foreach ($rows as &$r) {
        if ($r['error']) continue;
        if (isset($exist[strtolower($r['kode'])])) { $r['action'] = 'tambah'; $r['stok_now'] = $exist[strtolower($r['kode'])]; }
    }
    unset($r);
    $out['rows'] = $rows;
    return $out;
}

/** Simpan hasil pemeriksaan yang bebas galat: stok bertambah, riwayat tercatat. @return array{new:int, updated:int, id:int} */
function receipt_apply(PDO $pdo, array $rows, string $filename, int $userId): array
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO stock_receipts (filename, created_by) VALUES (?, ?)')->execute([mb_safe_cut($filename, 255), $userId]);
        $rid = (int)$pdo->lastInsertId();
        $new = 0; $upd = 0;
        $find = $pdo->prepare('SELECT id FROM spareparts WHERE kode = ? FOR UPDATE');
        foreach ($rows as $r) {
            $find->execute([$r['kode']]);
            $pid = $find->fetchColumn();
            if ($pid) {
                $pdo->prepare('UPDATE spareparts SET nama = ?, harga = ?, satuan = COALESCE(NULLIF(?, ""), satuan), aktif = 1 WHERE id = ?')
                    ->execute([$r['nama'], $r['harga'], $r['satuan'], $pid]);
                $upd++;
            } else {
                $pdo->prepare('INSERT INTO spareparts (kode, nama, harga, satuan, stok) VALUES (?, ?, ?, ?, 0)')
                    ->execute([$r['kode'], $r['nama'], $r['harga'], $r['satuan'] ?: 'pcs']);
                $pid = (int)$pdo->lastInsertId();
                $new++;
            }
            stock_move($pdo, (int)$pid, 'masuk', (int)$r['jumlah'], 'receipt', $rid, 'Dokumen: ' . mb_safe_cut($filename, 100), $userId);
        }
        $pdo->prepare('UPDATE stock_receipts SET rows_new = ?, rows_updated = ? WHERE id = ?')->execute([$new, $upd, $rid]);
        $pdo->commit();
        return ['new' => $new, 'updated' => $upd, 'id' => $rid];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function mb_safe_cut(string $s, int $max): string
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}
