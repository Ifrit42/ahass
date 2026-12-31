<?php
// Menu per role. 'ready' => false menampilkan kartu "segera hadir".
return [
    'sa' => [
        ['Daftar Antrian & PKB', 'Antrian menunggu & proses PKB',  'bi-card-checklist', 'sa/queue.php',  true],
        ['Daftar Service Baru',  'Ambil nomor antrian pelanggan',  'bi-plus-circle',    'register.php',  true],
        ['Pengajuan Mekanik',    'Tambahan pekerjaan dari mekanik', 'bi-inbox',         'sa/additions.php', true],
        ['Kelola Promo',         'Atur promo & diskon aktif',      'bi-tag',            '#',             false],
        ['Billing',              'Cetak billing KPB selesai',      'bi-receipt',        '#',             false],
    ],
    'mechanic' => [
        ['Tugas Service', 'Antrian & pekerjaan selesai',  'bi-tools',         'mechanic/jobs.php',    true],
        ['Check In',      'Absensi masuk / pulang',       'bi-clock-history', 'mechanic/checkin.php', true],
        ['Suku Cadang',   'Minta & terima sparepart',     'bi-box-seam',      '#', false],
    ],
    'final_inspector' => [
        ['Antrian Inspeksi', 'Motor selesai dikerjakan mekanik', 'bi-clipboard-check', 'fi/jobs.php', true],
    ],
    'partmen' => [
        ['Kelola Sparepart',       'Input kiriman baru & scan barcode', 'bi-list-ul', 'partmen/manage.php', true],
        ['Serah Terima Sparepart', 'Antrian serah terima ke mekanik',     'bi-tag',     'partmen/queue.php',  true],
        ['Suku Cadang',            'Cek stok sparepart',                'bi-boxes',   'partmen/stock.php',  true],
    ],
];