<?php
const ROLE_LABELS = [
    'sa'              => 'Service Advisor',
    'mechanic'        => 'Mekanik',
    'final_inspector' => 'Final Inspector',
    'partmen'         => 'Partmen',
];

const STATUS_LABELS = [
    'waiting'                     => ['Menunggu',          'secondary'],
    'mechanic_in_progress'        => ['Released',          'primary'],
    'mechanic_done'               => ['Menunggu FI',       'info'],
    'final_inspector_in_progress' => ['Final Inspection',  'warning'],
    'final_inspector_done'        => ['Selesai Dikerjakan','success'],
    'billing_done'                => ['Billing Selesai',   'dark'],
    'cancelled'                   => ['Dibatalkan',        'danger'],
];

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/** Huruf besar yang aman walau ekstensi mbstring tidak aktif. */
function upper(string $s): string
{
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
}

function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;
    if (BASE_URL_OVERRIDE !== '') return $base = rtrim(BASE_URL_OVERRIDE, '/');

    $doc = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $app = realpath(APP_ROOT);
    if ($doc && $app) {
        $doc = str_replace('\\', '/', $doc);
        $app = str_replace('\\', '/', $app);
        if (stripos($app, $doc) === 0) {
            return $base = rtrim(substr($app, strlen($doc)), '/');
        }
    }
    return $base = '';
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent     = $_POST['csrf'] ?? '';
    $expected = $_SESSION['csrf'] ?? '';
    if ($expected === '' || !is_string($sent) || !hash_equals($expected, $sent)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Silakan kembali dan muat ulang halaman.');
    }
}

function rupiah($n): string
{
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}

/** "dk 1234 ab" -> "DK1234AB" */
function normalize_plat(string $s): string
{
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
}

function valid_plat(string $plat): bool
{
    return (bool)preg_match('/^[A-Z]{1,2}[0-9]{1,4}[A-Z]{0,3}$/', $plat);
}

/** "DK1234AB" -> "DK 1234 AB" */
function format_plat(string $plat): string
{
    if (preg_match('/^([A-Z]{1,2})([0-9]{1,4})([A-Z]{0,3})$/', $plat, $m)) {
        return trim($m[1] . ' ' . $m[2] . ' ' . $m[3]);
    }
    return $plat;
}

function queue_code($n): string
{
    return 'R' . str_pad((string)$n, 2, '0', STR_PAD_LEFT);   // R01, R02, ... (R100 bila lebih dari 99)
}

/** Nomor PKB, mis. PKB-261023-004 (tanggal antrian + nomor antrian). */
function pkb_no(array $q): string
{
    return 'PKB-' . date('ymd', strtotime($q['queue_date'])) . '-' . str_pad((string)$q['queue_number'], 3, '0', STR_PAD_LEFT);
}

/** Nama merek di header. Ubah dengan define('BRAND_NAME', '...') di config.php. */
function brand_name(): string
{
    return defined('BRAND_NAME') && BRAND_NAME !== '' ? BRAND_NAME : 'AHASS Assist';
}

/** 23 Okt 2026 */
function tanggal_id(?int $ts = null): string
{
    $bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $ts  = $ts ?? time();
    return date('j', $ts) . ' ' . $bln[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

/** Baris atas halaman: tautan kembali (kiri) dan "Peran • tanggal" (kanan). */
function page_top(string $backText, string $backHref): void
{
    echo '<div class="page-top"><a class="back-link" href="' . e(url($backHref)) . '"><i class="bi bi-arrow-left"></i>' . e($backText)
       . '</a><span class="page-meta">' . e(role_label(active_role())) . ' • ' . e(tanggal_id()) . '</span></div>';
}

function role_label(?string $role): string
{
    return ROLE_LABELS[$role] ?? '-';
}

function status_badge(string $status): string
{
    [$label, $color] = STATUS_LABELS[$status] ?? [$status, 'secondary'];
    return '<span class="badge text-bg-' . e($color) . '">' . e($label) . '</span>';
}

function json_response(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
