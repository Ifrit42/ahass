<?php
// Konfigurasi aplikasi — sesuaikan dengan lingkungan lokal Anda.
define('APP_NAME', 'AHASS Assist');
define('APP_DEBUG', true);            // false saat dipakai sungguhan

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'ahass_app');
define('DB_USER', 'root');
define('DB_PASS', '');                // XAMPP default: kosong
define('BRAND_NAME', 'AHASS Assist');

// Kosongkan untuk deteksi otomatis. Isi manual jika perlu, mis. '/ahass'
define('BASE_URL_OVERRIDE', '');

define('APP_TIMEZONE', 'Asia/Makassar');   // WITA (Bali)
define('APP_ROOT', dirname(__DIR__));
